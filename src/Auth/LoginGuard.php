<?php
/**
 * Hooks into WordPress authentication.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Auth;

use Level\LoginSecurity\Lockout\LockoutService;
use Level\LoginSecurity\Network\ClientIp;
use Level\LoginSecurity\TwoFactor\Messages;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Blocks locked-out IPs and records failed logins.
 *
 * Works for every path that goes through wp_authenticate(): wp-login.php,
 * XML-RPC, and REST application passwords.
 */
class LoginGuard {

	/**
	 * Error codes WordPress core uses when the username or email does not exist.
	 */
	private const UNKNOWN_USER_CODES = array( 'invalid_username', 'invalid_email' );

	/**
	 * Constructor.
	 *
	 * @param LockoutService $lockouts  Lockout rules.
	 * @param ClientIp       $client_ip Current client IP.
	 * @param LockoutMessage $message   Lockout message.
	 */
	public function __construct(
		private readonly LockoutService $lockouts,
		private readonly ClientIp $client_ip,
		private readonly LockoutMessage $message
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		// Run after core's username/password (20) and cookie (30) handlers so a
		// correct password cannot bypass a lockout.
		add_filter( 'authenticate', array( $this, 'block_locked_out' ), 99, 3 );
		add_action( 'wp_login_failed', array( $this, 'record_failure' ), 10, 2 );
	}

	/**
	 * Replace the authentication result with an error while the IP is locked out.
	 *
	 * Covers XML-RPC, application passwords and any custom wp_signon() call;
	 * wp-login.php itself is handled earlier by LockoutScreen. Each attempt made
	 * during a temporary lockout restarts its timer. Calls without credentials
	 * (such as WordPress checking an existing login cookie) don't count.
	 *
	 * @param \WP_User|\WP_Error|null $user     Result from earlier handlers.
	 * @param string|null             $username Username or email submitted.
	 * @param string|null             $password Password submitted.
	 * @return \WP_User|\WP_Error|null
	 */
	public function block_locked_out( $user, $username = '', $password = '' ) {
		$lockout = $this->lockouts->active_lockout_for( $this->client_ip->get() );

		if ( null === $lockout ) {
			return $user;
		}

		if ( '' !== (string) $username || '' !== (string) $password ) {
			$this->lockouts->restart_lockout( $lockout, sanitize_user( (string) $username ) );
		}

		return $this->message->error( $lockout );
	}

	/**
	 * Count a failed login and lock the IP out when a rule is triggered.
	 *
	 * When a lockout starts, the error being shown for this request is replaced
	 * so the visitor sees the lockout message straight away.
	 *
	 * @param string         $username Username or email that was tried.
	 * @param \WP_Error|null $error    The authentication error (WordPress 5.4+).
	 */
	public function record_failure( $username, $error = null ): void {
		// Our own lockout and two-factor block errors also trigger wp_login_failed; they aren't failed guesses.
		if ( $error instanceof \WP_Error && array_intersect( array( LockoutMessage::ERROR_CODE, Messages::BLOCKED_CODE ), $error->get_error_codes() ) ) {
			return;
		}

		$username = sanitize_user( (string) $username );
		$lockout  = $this->lockouts->register_failure(
			$this->client_ip->get(),
			$username,
			$this->is_unknown_user( $username, $error )
		);

		if ( null !== $lockout && $error instanceof \WP_Error ) {
			foreach ( $error->get_error_codes() as $code ) {
				$error->remove( $code );
			}

			$error->add( LockoutMessage::ERROR_CODE, $this->message->text( $lockout ) );
		}
	}

	/**
	 * Whether the attempted login names a user that does not exist.
	 *
	 * @param string         $username Username or email.
	 * @param \WP_Error|null $error    The authentication error, if available.
	 */
	private function is_unknown_user( string $username, $error ): bool {
		if ( $error instanceof \WP_Error ) {
			return (bool) array_intersect( self::UNKNOWN_USER_CODES, $error->get_error_codes() );
		}

		if ( '' === $username ) {
			return false;
		}

		$field = is_email( $username ) ? 'email' : 'login';

		return false === get_user_by( $field, $username );
	}
}
