<?php
/**
 * Single sign-on logins that skip two-factor.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

use Level\LoginSecurity\Support\Clock;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Trusted single sign-on providers already verified the person, so their
 * sessions skip the two-factor prompt and the setup enforcement:
 *
 * - WP Engine's user portal sign-on (same detection as WP 2FA).
 * - Level DevOps SSO (devops-dashboard's level-devops plugin). It doesn't fire
 *   wp_login, so the prompt never appears; its session is marked here so the
 *   dashboard enforcement leaves it alone too.
 * - Anything else via the lvl_login_security_2fa_bypass filter.
 *
 * Marked sessions are stored as hashes of their session tokens.
 */
class SessionBypass {

	/**
	 * Constructor.
	 *
	 * @param UserState      $state   User meta.
	 * @param SessionTracker $tracker New sessions in this request.
	 * @param Clock          $clock   Time source.
	 */
	public function __construct(
		private readonly UserState $state,
		private readonly SessionTracker $tracker,
		private readonly Clock $clock
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		// level-devops fires this right after it verifies the SSO token and sets the login cookie.
		add_action( 'level_devops_event', array( $this, 'on_level_devops_event' ), 10, 2 );
	}

	/**
	 * Mark the session created by a Level DevOps SSO login.
	 *
	 * @param string $event  Event name.
	 * @param string $detail Event detail (the email address for logins).
	 */
	public function on_level_devops_event( $event, $detail = '' ): void {
		if ( 'login' !== $event ) {
			return;
		}

		$user = get_user_by( 'email', sanitize_email( (string) $detail ) );

		if ( $user instanceof \WP_User ) {
			$this->mark_latest_session( $user, __( 'Level DevOps SSO', 'lvl-login-security' ) );
		}
	}

	/**
	 * Whether this login should skip the two-factor prompt.
	 *
	 * @param \WP_User $user User logging in.
	 */
	public function should_bypass_challenge( \WP_User $user ): bool {
		return null !== $this->bypass_source( $user );
	}

	/**
	 * Which single sign-on lets this login skip two-factor, or null for none.
	 *
	 * @param \WP_User $user User logging in.
	 */
	public function bypass_source( \WP_User $user ): ?string {
		$wpengine = $this->is_wpengine_sign_on( $user );

		/**
		 * Filters whether a login skips two-factor authentication.
		 *
		 * Use for single sign-on integrations that verify the person themselves.
		 *
		 * @param bool     $bypass Default false (true for WP Engine sign-on).
		 * @param \WP_User $user   User logging in.
		 */
		$bypass = (bool) apply_filters( 'lvl_login_security_2fa_bypass', $wpengine, $user );

		if ( ! $bypass ) {
			return null;
		}

		return $wpengine ? __( 'WP Engine sign-on', 'lvl-login-security' ) : __( 'a custom single sign-on', 'lvl-login-security' );
	}

	/**
	 * Mark the session created in this request as a bypass session.
	 *
	 * @param \WP_User $user   User.
	 * @param string   $source Which single sign-on it was, for the activity log.
	 */
	public function mark_latest_session( \WP_User $user, string $source ): void {
		/**
		 * Fires when a single sign-on login skips two-factor.
		 *
		 * @param \WP_User $user   User.
		 * @param string   $source Single sign-on name, e.g. "WP Engine sign-on".
		 */
		do_action( 'lvl_login_security_2fa_bypassed', $user, $source );

		$latest = $this->tracker->latest( $user->ID );

		if ( null === $latest ) {
			return;
		}

		$sessions                              = $this->active_sessions( $user->ID );
		$sessions[ $this->hash( $latest[0] ) ] = $latest[1];

		$this->state->set( $user->ID, UserState::BYPASS_SESSIONS, $sessions );
	}

	/**
	 * Whether the current request's session was started by single sign-on.
	 *
	 * @param int $user_id User ID.
	 */
	public function is_current_session_bypassed( int $user_id ): bool {
		$token = wp_get_session_token();

		return '' !== $token && isset( $this->active_sessions( $user_id )[ $this->hash( $token ) ] );
	}

	/**
	 * WP Engine user portal sign-on. Mirrors WP 2FA's detection: the sign-on plugin
	 * is present, the request carries its nonce and install name, and the user's
	 * one-time nonce has already been used up by the sign-on plugin.
	 *
	 * @param \WP_User $user User logging in.
	 */
	private function is_wpengine_sign_on( \WP_User $user ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- WP Engine's own nonce, verified by its plugin.
		if (
			! class_exists( '\wpengine\sign_on_plugin\WPESignOnPlugin' )
			|| ! class_exists( '\wpengine\sign_on_plugin\UserNonceHelper' )
			|| ! isset( $_REQUEST['nonce'], $_REQUEST['install_name'] )
		) {
			return false;
		}
		// phpcs:enable

		$helper = new \wpengine\sign_on_plugin\UserNonceHelper();

		return method_exists( $helper, 'get_nonce_data' ) && empty( $helper->get_nonce_data( $user->ID ) );
	}

	/**
	 * Unexpired marked sessions.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, int> Token hash => expiration.
	 */
	private function active_sessions( int $user_id ): array {
		$sessions = $this->state->get( $user_id, UserState::BYPASS_SESSIONS, array() );
		$now      = $this->clock->now();

		return is_array( $sessions )
			? array_filter( $sessions, static fn ( $expiration ): bool => (int) $expiration > $now )
			: array();
	}

	/**
	 * Hash a session token (WordPress stores sessions keyed the same way).
	 *
	 * @param string $token Session token.
	 */
	private function hash( string $token ): string {
		return hash( 'sha256', $token );
	}
}
