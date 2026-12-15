<?php
/**
 * Whitelist rules.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Whitelist;

use Level\LoginSecurity\Lockout\AttemptRepository;
use Level\LoginSecurity\Lockout\LockoutRepository;
use Level\LoginSecurity\Network\IpMatcher;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\Support\ValidationException;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Whitelisted IPs are never tracked or locked out.
 */
class WhitelistService {

	/**
	 * Constructor.
	 *
	 * @param WhitelistRepository $whitelist Whitelist storage.
	 * @param LockoutRepository   $lockouts  Lockout storage.
	 * @param AttemptRepository   $attempts  Failed attempt storage.
	 * @param IpMatcher           $matcher   IP helper.
	 * @param Clock               $clock     Time source.
	 */
	public function __construct(
		private readonly WhitelistRepository $whitelist,
		private readonly LockoutRepository $lockouts,
		private readonly AttemptRepository $attempts,
		private readonly IpMatcher $matcher,
		private readonly Clock $clock
	) {}

	/**
	 * Whether an IP is covered by any whitelist entry.
	 *
	 * @param string $ip Client IP.
	 */
	public function contains( string $ip ): bool {
		return $this->matcher->matches_any( $ip, $this->whitelist->ranges() );
	}

	/**
	 * All entries.
	 *
	 * @return WhitelistEntry[]
	 */
	public function all(): array {
		return $this->whitelist->all();
	}

	/**
	 * Whitelist an IP or range and lift any active lockouts it covers.
	 *
	 * @param string $value IP or CIDR range as entered.
	 * @param string $note  Admin note.
	 * @throws ValidationException When the value is invalid or already whitelisted.
	 */
	public function add( string $value, string $note ): WhitelistEntry {
		$range = $this->matcher->normalize_range( $value );

		if ( null === $range ) {
			throw new ValidationException( 'invalid_ip', __( 'Enter a valid IP address or CIDR range, e.g. 203.0.113.10 or 203.0.113.0/24.', 'lvl-login-security' ) );
		}

		if ( $this->whitelist->exists( $range ) ) {
			throw new ValidationException( 'duplicate', __( 'That IP address or range is already whitelisted.', 'lvl-login-security' ), 409 );
		}

		$now = $this->clock->now();
		$id  = $this->whitelist->insert( $range, $note, $now );

		foreach ( $this->lockouts->active( $now ) as $lockout ) {
			$covered = $lockout->ip === $range
				|| ( ! $this->matcher->is_range( $lockout->ip ) && $this->matcher->matches( $lockout->ip, $range ) );

			if ( $covered ) {
				$this->lockouts->delete( $lockout->id );
				$this->attempts->clear( $lockout->ip );
			}
		}

		$entry = $this->whitelist->find( $id ) ?? new WhitelistEntry( $id, $range, $note, $now );

		/**
		 * Fires after an IP or range is added to the whitelist.
		 *
		 * @param WhitelistEntry $entry New entry.
		 */
		do_action( 'lvl_login_security_whitelist_added', $entry );

		return $entry;
	}

	/**
	 * Change the note on a whitelist entry. The IP or range itself can't be
	 * edited; remove the entry and add a new one instead.
	 *
	 * @param int    $id   Entry ID.
	 * @param string $note Admin note (empty to clear it).
	 * @throws ValidationException When the entry does not exist.
	 */
	public function update_note( int $id, string $note ): WhitelistEntry {
		$entry = $this->whitelist->find( $id );

		if ( null === $entry ) {
			throw new ValidationException( 'not_found', __( 'Whitelist entry not found.', 'lvl-login-security' ), 404 );
		}

		$this->whitelist->update_note( $id, $note );

		$updated = $this->whitelist->find( $id ) ?? new WhitelistEntry( $entry->id, $entry->ip_range, $note, $entry->created_at );

		if ( $entry->note !== $updated->note ) {
			/**
			 * Fires after a whitelist entry's note changes.
			 *
			 * @param WhitelistEntry $updated  Entry with the new note.
			 * @param string         $old_note Previous note.
			 */
			do_action( 'lvl_login_security_whitelist_note_updated', $updated, $entry->note );
		}

		return $updated;
	}

	/**
	 * Remove a whitelist entry.
	 *
	 * @param int $id Entry ID.
	 * @throws ValidationException When the entry does not exist.
	 */
	public function remove( int $id ): void {
		$entry = $this->whitelist->find( $id );

		if ( null === $entry ) {
			throw new ValidationException( 'not_found', __( 'Whitelist entry not found.', 'lvl-login-security' ), 404 );
		}

		$this->whitelist->delete( $id );

		/**
		 * Fires after an IP or range is removed from the whitelist.
		 *
		 * @param WhitelistEntry $entry Removed entry.
		 */
		do_action( 'lvl_login_security_whitelist_removed', $entry );
	}

	/**
	 * Number of entries.
	 */
	public function count(): int {
		return $this->whitelist->count();
	}
}
