<?php
/**
 * Detects WP Engine user portal sign-on.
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
 * Whether the current login came from WP Engine's sign-on plugin (the
 * wpe-wp-sign-on-plugin mu-plugin), following WP 2FA 4.4.0.
 *
 * The plugin's `nonce` and `install_name` request parameters only narrow the
 * check down; anyone can add them to a wp-login.php request. The login counts
 * as WP Engine sign-on only when WP Engine confirms the request ID, or when
 * wp_login was fired from inside its SignOnUserProvider::login_user(), which
 * it calls only after validating its one-time nonce. A password login can't
 * produce either. Every failure falls through to the two-factor prompt.
 */
class WpEngineSignOn {

	private const PLUGIN_CLASS     = 'wpengine\sign_on_plugin\WPESignOnPlugin';
	private const REQUEST_ID_CLASS = 'wpengine\sign_on_plugin\UserRequestIdHelper';
	private const PROVIDER_CLASS   = 'wpengine\sign_on_plugin\SignOnUserProvider';
	private const PROVIDER_METHOD  = 'login_user';

	/**
	 * Whether this login is a WP Engine sign-on.
	 *
	 * @param \WP_User $user User logging in.
	 */
	public function is_sign_on( \WP_User $user ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check only; WP Engine verifies its own nonce.
		if ( ! class_exists( self::PLUGIN_CLASS ) || ! isset( $_REQUEST['nonce'], $_REQUEST['install_name'] ) ) {
			return false;
		}

		return $this->request_id_matches( $user ) || $this->called_from_sign_on();
	}

	/**
	 * Newer versions of WP Engine's plugin log each sign-on request ID against the user.
	 *
	 * @param \WP_User $user User logging in.
	 */
	private function request_id_matches( \WP_User $user ): bool {
		if ( ! class_exists( self::REQUEST_ID_CLASS ) ) {
			return false;
		}

		try {
			$class  = self::REQUEST_ID_CLASS;
			$helper = new $class();

			if ( ! method_exists( $helper, 'request_id_matches_logged_request_id_for_user' ) ) {
				return false;
			}

			$logged = get_user_meta( $user->ID, $class::WPE_LOGGED_REQUEST_IDS, false );

			return true === $helper->request_id_matches_logged_request_id_for_user( (string) $user->user_email, $logged );
		} catch ( \Throwable $e ) {
			unset( $e );

			return false;
		}
	}

	/**
	 * Whether wp_login is running inside WP Engine's SignOnUserProvider::login_user().
	 */
	private function called_from_sign_on(): bool {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Reads the caller, as WP 2FA does.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
			if (
				self::PROVIDER_METHOD === ( $frame['function'] ?? '' )
				&& self::PROVIDER_CLASS === ltrim( $frame['class'] ?? '', '\\' )
			) {
				return true;
			}
		}

		return false;
	}
}
