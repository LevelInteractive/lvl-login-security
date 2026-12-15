<?php
/**
 * Lockout rules.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Lockout;

use Level\LoginSecurity\Network\IpMatcher;
use Level\LoginSecurity\Network\IpResolver;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\Support\ValidationException;
use Level\LoginSecurity\Whitelist\WhitelistService;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Decides when an IP is locked out and manages lockouts from the admin screen.
 */
class LockoutService {

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings  Plugin settings.
	 * @param LockoutRepository $lockouts  Lockout storage.
	 * @param AttemptRepository $attempts  Failed attempt storage.
	 * @param WhitelistService  $whitelist Whitelist rules.
	 * @param IpMatcher         $matcher   IP helper.
	 * @param Clock             $clock     Time source.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly LockoutRepository $lockouts,
		private readonly AttemptRepository $attempts,
		private readonly WhitelistService $whitelist,
		private readonly IpMatcher $matcher,
		private readonly Clock $clock
	) {}

	/**
	 * The lockout currently blocking an IP, if any. Whitelisted IPs are never blocked.
	 *
	 * @param string $ip Client IP.
	 */
	public function active_lockout_for( string $ip ): ?Lockout {
		if ( $this->whitelist->contains( $ip ) ) {
			return null;
		}

		$now   = $this->clock->now();
		$exact = $this->lockouts->find_active_exact( $ip, $now );

		if ( null !== $exact ) {
			return $exact;
		}

		foreach ( $this->lockouts->active_ranges( $now ) as $lockout ) {
			if ( $this->matcher->matches( $ip, $lockout->ip ) ) {
				return $lockout;
			}
		}

		return null;
	}

	/**
	 * Record a failed login and lock the IP out when a rule is triggered.
	 *
	 * @param string $ip           Client IP.
	 * @param string $username     Username that was tried.
	 * @param bool   $unknown_user Whether the username/email does not exist.
	 * @return Lockout|null The new lockout, or null if the IP was not locked out.
	 */
	public function register_failure( string $ip, string $username, bool $unknown_user ): ?Lockout {
		// Never track whitelisted IPs, and never lock out an unresolvable IP (it would be shared).
		if ( IpResolver::UNKNOWN === $ip || $this->whitelist->contains( $ip ) ) {
			return null;
		}

		if ( null !== $this->active_lockout_for( $ip ) ) {
			return null;
		}

		$now = $this->clock->now();
		$this->attempts->record( $ip, $username, $now );

		$window_start = $now - ( $this->settings->attempt_window() * MINUTE_IN_SECONDS );
		$count        = $this->attempts->count_since( $ip, $window_start );

		if ( $unknown_user && $this->settings->block_unknown_users() ) {
			return $this->lock( $ip, $username, LockoutReason::UnknownUsername, $count, $now );
		}

		if ( $count >= $this->settings->max_attempts() ) {
			return $this->lock( $ip, $username, LockoutReason::FailedAttempts, $count, $now );
		}

		return null;
	}

	/**
	 * Restart a temporary lockout's timer because the IP tried to log in again.
	 *
	 * Every attempt counts, including one with the correct password. Otherwise an
	 * attacker could learn which password was right by watching when the lockout ends.
	 *
	 * @param Lockout $lockout  The lockout blocking the IP.
	 * @param string  $username Username that was tried.
	 */
	public function restart_lockout( Lockout $lockout, string $username ): void {
		if ( $lockout->is_permanent ) {
			return;
		}

		$expires = $this->clock->now() + ( $this->settings->lockout_duration() * MINUTE_IN_SECONDS );

		$this->lockouts->restart( $lockout->id, $username, $expires );
	}

	/**
	 * Permanently block an IP or range from the admin screen.
	 *
	 * An existing temporary lockout for the same value is upgraded rather than duplicated.
	 *
	 * @param string $value      IP or CIDR range as entered.
	 * @param string $note       Admin note.
	 * @param string $current_ip The admin's own IP, which must never be blocked.
	 * @throws ValidationException When the value is invalid, whitelisted, already blocked, or the admin's own IP.
	 */
	public function block_permanently( string $value, string $note, string $current_ip ): Lockout {
		$range = $this->matcher->normalize_range( $value );

		if ( null === $range ) {
			throw new ValidationException( 'invalid_ip', __( 'Enter a valid IP address or CIDR range, e.g. 203.0.113.10 or 203.0.113.0/24.', 'lvl-login-security' ) );
		}

		if ( $this->matcher->matches( $current_ip, $range ) ) {
			throw new ValidationException(
				'own_ip',
				/* translators: %s: the administrator's IP address. */
				sprintf( __( 'That would lock you out: your current IP address is %s.', 'lvl-login-security' ), $current_ip )
			);
		}

		if ( ! $this->matcher->is_range( $range ) && $this->whitelist->contains( $range ) ) {
			throw new ValidationException( 'whitelisted', __( 'That IP address is whitelisted. Remove it from the whitelist first.', 'lvl-login-security' ), 409 );
		}

		$now      = $this->clock->now();
		$existing = $this->lockouts->find_active_exact( $range, $now );

		if ( null !== $existing ) {
			if ( $existing->is_permanent ) {
				throw new ValidationException( 'duplicate', __( 'That IP address or range is already permanently blocked.', 'lvl-login-security' ), 409 );
			}

			return $this->make_permanent( $existing->id, '' === $note ? null : $note );
		}

		$id      = $this->lockouts->insert( $range, '', LockoutReason::Manual, 0, true, $note, $now, null );
		$lockout = $this->lockouts->find( $id ) ?? new Lockout( $id, $range, '', LockoutReason::Manual, 0, true, $note, $now, null );

		$this->blocked_permanently( $lockout );

		return $lockout;
	}

	/**
	 * Flag an existing lockout as permanent.
	 *
	 * @param int         $id   Lockout ID.
	 * @param string|null $note New note, or null to keep the current one.
	 * @throws ValidationException When the lockout does not exist.
	 */
	public function make_permanent( int $id, ?string $note = null ): Lockout {
		$lockout = $this->find_or_fail( $id );

		$this->lockouts->make_permanent( $lockout->id, $note );

		$lockout = $this->find_or_fail( $id );
		$this->blocked_permanently( $lockout );

		return $lockout;
	}

	/**
	 * Announce a permanent block.
	 *
	 * @param Lockout $lockout The permanent lockout.
	 */
	private function blocked_permanently( Lockout $lockout ): void {
		/**
		 * Fires after an IP or range is permanently blocked, by hand or by flagging a lockout.
		 *
		 * @param Lockout $lockout The permanent lockout.
		 */
		do_action( 'lvl_login_security_blocked_permanently', $lockout );
	}

	/**
	 * Remove a lockout and reset the IP's failed attempt count.
	 *
	 * @param int $id Lockout ID.
	 * @throws ValidationException When the lockout does not exist.
	 */
	public function unlock( int $id ): void {
		$lockout = $this->find_or_fail( $id );

		$this->lockouts->delete( $lockout->id );
		$this->attempts->clear( $lockout->ip );

		/**
		 * Fires after an administrator lifts a lockout.
		 *
		 * @param Lockout $lockout The lockout that was removed.
		 */
		do_action( 'lvl_login_security_unlocked', $lockout );
	}

	/**
	 * Create a temporary lockout.
	 *
	 * @param string        $ip       Client IP.
	 * @param string        $username Username tried.
	 * @param LockoutReason $reason   Reason.
	 * @param int           $attempts Failed attempts in the window.
	 * @param int           $now      Unix timestamp.
	 */
	private function lock( string $ip, string $username, LockoutReason $reason, int $attempts, int $now ): Lockout {
		$expires = $now + ( $this->settings->lockout_duration() * MINUTE_IN_SECONDS );
		$id      = $this->lockouts->insert( $ip, $username, $reason, $attempts, false, '', $now, $expires );

		// Start the count fresh once the lockout ends.
		$this->attempts->clear( $ip );

		$lockout = new Lockout( $id, $ip, $username, $reason, $attempts, false, '', $now, $expires );

		/**
		 * Fires after an IP is automatically locked out.
		 *
		 * @param Lockout $lockout The new lockout.
		 */
		do_action( 'lvl_login_security_locked_out', $lockout );

		return $lockout;
	}

	/**
	 * Find a lockout or throw a 404.
	 *
	 * @param int $id Lockout ID.
	 * @throws ValidationException When the lockout does not exist.
	 */
	private function find_or_fail( int $id ): Lockout {
		$lockout = $this->lockouts->find( $id );

		if ( null === $lockout ) {
			throw new ValidationException( 'not_found', __( 'Lockout not found.', 'lvl-login-security' ), 404 );
		}

		return $lockout;
	}
}
