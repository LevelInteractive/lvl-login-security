<?php
/**
 * Applies the two-factor policy after login.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

use Level\LoginSecurity\Rest\RestController;
use Level\LoginSecurity\Rest\TwoFactorController;
use Level\LoginSecurity\Support\Clock;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * What happens to users who need two-factor but haven't set it up:
 *
 * - During the grace period: a reminder on every dashboard page.
 * - "Block dashboard": every dashboard page redirects to setup, and REST and
 *   admin-ajax requests are refused (except the setup page's own API).
 * - "Block login": the password step fails with a message, and anyone still
 *   logged in is logged out.
 *
 * Single sign-on sessions (see SessionBypass) and application passwords are left alone.
 */
class Enforcer {

	/**
	 * Constructor.
	 *
	 * @param Policy        $policy   Two-factor policy.
	 * @param SessionBypass $bypass   Single sign-on bypass.
	 * @param SetupLink     $setup    Setup page.
	 * @param Messages      $messages Shared messages.
	 * @param Clock         $clock    Time source.
	 */
	public function __construct(
		private readonly Policy $policy,
		private readonly SessionBypass $bypass,
		private readonly SetupLink $setup,
		private readonly Messages $messages,
		private readonly Clock $clock
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		// After LoginGuard (99), so a locked-out IP never learns the password was right.
		add_filter( 'authenticate', array( $this, 'block_login' ), 100 );
		add_action( 'admin_init', array( $this, 'enforce_dashboard' ), 1 );
		add_action( 'admin_notices', array( $this, 'grace_notice' ) );
		add_filter( 'rest_pre_dispatch', array( $this, 'enforce_rest' ), 10, 3 );
	}

	/**
	 * Refuse the password step for users blocked by the policy.
	 *
	 * @param \WP_User|\WP_Error|null $user Result from earlier handlers.
	 * @return \WP_User|\WP_Error|null
	 */
	public function block_login( $user ) {
		if (
			$user instanceof \WP_User
			&& TwoFactorState::Blocked === $this->policy->state( $user )
			&& ! $this->bypass->should_bypass_challenge( $user )
		) {
			$this->announce_blocked( $user );

			return new \WP_Error( Messages::BLOCKED_CODE, $this->messages->blocked() );
		}

		return $user;
	}

	/**
	 * Send users who must set up two-factor to the setup page.
	 */
	public function enforce_dashboard(): void {
		$user = wp_get_current_user();

		if ( ! $user->exists() ) {
			return;
		}

		// Covers users who were already logged in when two-factor became required.
		$this->policy->start_grace( $user );

		$state = $this->policy->state( $user );

		if ( ! $state->must_set_up_now() || $this->bypass->is_current_session_bypassed( $user->ID ) ) {
			return;
		}

		if ( TwoFactorState::Blocked === $state ) {
			$this->announce_blocked( $user );
			wp_logout();
			wp_safe_redirect( $this->messages->login_url( 'blocked' ) );
			exit;
		}

		if ( $this->setup->is_current() ) {
			return;
		}

		if ( wp_doing_ajax() ) {
			wp_die( esc_html( $this->messages->setup_required() ), '', array( 'response' => 403 ) );
		}

		wp_safe_redirect( $this->setup->url() );
		exit;
	}

	/**
	 * Announce that the policy kept a user out.
	 *
	 * @param \WP_User $user User.
	 */
	private function announce_blocked( \WP_User $user ): void {
		/**
		 * Fires when a user is refused login (or logged out) for not setting up
		 * two-factor before the grace period ended.
		 *
		 * @param \WP_User $user User.
		 */
		do_action( 'lvl_login_security_2fa_login_blocked', $user );
	}

	/**
	 * Refuse REST requests (other than the setup API) from users who must set up two-factor.
	 *
	 * @param mixed            $result  Response so far; null to continue.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function enforce_rest( $result, $server, $request ) {
		if ( null !== $result || ! is_user_logged_in() || ! empty( $GLOBALS['wp_rest_application_password_uuid'] ) ) {
			return $result;
		}

		if ( str_starts_with( (string) $request->get_route(), '/' . RestController::NAMESPACE . TwoFactorController::BASE ) ) {
			return $result;
		}

		$user = wp_get_current_user();

		if ( $this->policy->state( $user )->must_set_up_now() && ! $this->bypass->is_current_session_bypassed( $user->ID ) ) {
			return new \WP_Error( 'lvl_login_security_2fa_required', $this->messages->setup_required(), array( 'status' => 403 ) );
		}

		return $result;
	}

	/**
	 * Remind users in their grace period.
	 */
	public function grace_notice(): void {
		$user = wp_get_current_user();

		if ( ! $user->exists() || $this->setup->is_current() || TwoFactorState::Grace !== $this->policy->state( $user ) ) {
			return;
		}

		$deadline = $this->policy->grace_deadline( $user );
		$text     = null === $deadline
			? __( 'Your account requires two-factor authentication.', 'lvl-login-security' )
			: sprintf(
				/* translators: %s: time left, such as "3 days". */
				__( 'Your account requires two-factor authentication. Please set it up within %s.', 'lvl-login-security' ),
				human_time_diff( $this->clock->now(), $deadline )
			);

		wp_admin_notice(
			sprintf(
				'%s <a href="%s">%s</a>',
				esc_html( $text ),
				esc_url( $this->setup->url() ),
				esc_html__( 'Set up two-factor', 'lvl-login-security' )
			),
			array( 'type' => 'warning' )
		);
	}
}
