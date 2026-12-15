<?php
/**
 * Remembers the login session created during this request.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Captures new session tokens.
 *
 * WordPress creates a session token in wp_set_auth_cookie() and reports it via the
 * set_logged_in_cookie action. Keeping it lets us end that session when a
 * second factor is still needed, or mark it as a single sign-on session.
 */
class SessionTracker {

	/**
	 * Latest session per user in this request: [token, expiration].
	 *
	 * @var array<int, array{0: string, 1: int}>
	 */
	private array $latest = array();

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'set_logged_in_cookie', array( $this, 'capture' ), 10, 6 );
	}

	/**
	 * Record the session token from a new login cookie.
	 *
	 * @param string $cookie     Cookie value.
	 * @param int    $expire     Cookie expiry.
	 * @param int    $expiration Session expiration.
	 * @param int    $user_id    User ID.
	 * @param string $scheme     Cookie scheme.
	 * @param string $token      Session token.
	 */
	public function capture( $cookie, $expire, $expiration, $user_id, $scheme, $token = '' ): void {
		if ( '' !== (string) $token ) {
			$this->latest[ (int) $user_id ] = array( (string) $token, (int) $expiration );
		}
	}

	/**
	 * The session created for a user in this request.
	 *
	 * @param int $user_id User ID.
	 * @return array{0: string, 1: int}|null [token, expiration].
	 */
	public function latest( int $user_id ): ?array {
		return $this->latest[ $user_id ] ?? null;
	}

	/**
	 * End the session created in this request and expire the login cookies.
	 *
	 * @param int $user_id User ID.
	 */
	public function end_latest( int $user_id ): void {
		$latest = $this->latest( $user_id );

		if ( null !== $latest ) {
			\WP_Session_Tokens::get_instance( $user_id )->destroy( $latest[0] );
			unset( $this->latest[ $user_id ] );
		}

		wp_clear_auth_cookie();
		wp_set_current_user( 0 );
	}
}
