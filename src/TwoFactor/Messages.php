<?php
/**
 * Two-factor messages shown in more than one place.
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
 * Shared message text and the notices shown on wp-login.php after a redirect.
 */
class Messages {

	/**
	 * Error code for users blocked by the policy.
	 */
	public const BLOCKED_CODE = 'lvl_login_security_2fa_blocked';

	/**
	 * Query argument carrying a notice to wp-login.php.
	 */
	public const NOTICE_ARG = 'lvl_ls_2fa';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'wp_login_errors', array( $this, 'login_notices' ) );
	}

	/**
	 * Shown to users who missed the grace period when login is blocked.
	 */
	public function blocked(): string {
		return __( 'Your account requires two-factor authentication, and it wasn\'t set up in time. Ask a site administrator to unblock your account.', 'lvl-login-security' );
	}

	/**
	 * Shown when a request is refused until two-factor is set up.
	 */
	public function setup_required(): string {
		return __( 'Set up two-factor authentication to continue.', 'lvl-login-security' );
	}

	/**
	 * The wp-login.php URL that shows a notice.
	 *
	 * @param string $notice  One of "expired", "too_many", "blocked".
	 * @param bool   $interim Whether this is the in-dashboard re-login modal.
	 */
	public function login_url( string $notice, bool $interim = false ): string {
		$args = array( self::NOTICE_ARG => $notice );

		if ( $interim ) {
			$args['interim-login'] = '1';
		}

		return add_query_arg( $args, wp_login_url() );
	}

	/**
	 * Add the notice named in the URL to the login form.
	 *
	 * @param \WP_Error $errors Login errors and messages.
	 */
	public function login_notices( $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a fixed message.
		$notice = isset( $_GET[ self::NOTICE_ARG ] ) && is_string( $_GET[ self::NOTICE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_ARG ] ) ) : '';

		$text = match ( $notice ) {
			'expired'  => __( 'Your login timed out. Please log in again.', 'lvl-login-security' ),
			'too_many' => __( 'Too many incorrect codes. Please log in again.', 'lvl-login-security' ),
			'blocked'  => $this->blocked(),
			default    => '',
		};

		if ( '' !== $text && $errors instanceof \WP_Error ) {
			$errors->add( 'lvl_login_security_2fa_' . $notice, $text );
		}

		return $errors;
	}
}
