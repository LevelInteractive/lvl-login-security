<?php
/**
 * The second login step.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

use Level\LoginSecurity\Auth\LockoutMessage;
use Level\LoginSecurity\Lockout\Lockout;
use Level\LoginSecurity\Lockout\LockoutService;
use Level\LoginSecurity\Network\ClientIp;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Asks for a code after a correct password.
 *
 * Hooks wp_login first (priority 1), so other plugins' wp_login handlers run only
 * once the code is verified; wp_login is fired again at that point. The session
 * WordPress just created is destroyed and its cookies cleared, then the browser
 * goes to wp-login.php?action=lvl_ls_2fa. Wrong codes count as failed logins for
 * the IP lockout rules.
 */
class LoginChallenge {

	/**
	 * The wp-login.php action.
	 */
	public const ACTION = 'lvl_ls_2fa';

	/**
	 * Wrong codes allowed before the password has to be entered again.
	 */
	private const MAX_TRIES = 5;

	/**
	 * Set while wp_login is fired again after a verified code.
	 *
	 * @var bool
	 */
	private bool $verified = false;

	/**
	 * Constructor.
	 *
	 * @param Policy         $policy     Two-factor policy.
	 * @param ChallengeStore $challenges Pending challenges.
	 * @param CodeVerifier   $verifier   Code checks.
	 * @param TrustedDevices $devices    Remembered devices.
	 * @param SessionTracker $sessions   New sessions in this request.
	 * @param SessionBypass  $bypass     Single sign-on bypass.
	 * @param Messages       $messages   Shared messages.
	 * @param LockoutService $lockouts   IP lockout rules.
	 * @param ClientIp       $client_ip  Current client IP.
	 * @param LockoutMessage $lockout_message Lockout text.
	 * @param string         $url        Plugin base URL.
	 * @param string         $path       Plugin base path.
	 * @param string         $version    Plugin version.
	 */
	public function __construct(
		private readonly Policy $policy,
		private readonly ChallengeStore $challenges,
		private readonly CodeVerifier $verifier,
		private readonly TrustedDevices $devices,
		private readonly SessionTracker $sessions,
		private readonly SessionBypass $bypass,
		private readonly Messages $messages,
		private readonly LockoutService $lockouts,
		private readonly ClientIp $client_ip,
		private readonly LockoutMessage $lockout_message,
		private readonly string $url,
		private readonly string $path,
		private readonly string $version
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp_login', array( $this, 'intercept' ), 1, 2 );
		add_action( 'login_form_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * After a correct password: start the grace period if needed, and ask for a
	 * code when the user has two-factor set up.
	 *
	 * @param string        $user_login Username.
	 * @param \WP_User|null $user       User.
	 */
	public function intercept( $user_login, $user = null ): void {
		if ( $this->verified || ! $user instanceof \WP_User ) {
			return;
		}

		$bypass = $this->bypass->bypass_source( $user );

		if ( null !== $bypass ) {
			$this->bypass->mark_latest_session( $user, $bypass );

			return;
		}

		$this->policy->start_grace( $user );

		if ( TwoFactorState::Configured !== $this->policy->state( $user ) ) {
			return;
		}

		if ( $this->devices->is_trusted( $user ) ) {
			/**
			 * Fires when a remembered device lets a user skip the two-factor code.
			 *
			 * @param \WP_User $user User.
			 */
			do_action( 'lvl_login_security_2fa_trusted_device', $user );

			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- Core's login form has no nonce; values are only carried forward.
		$remember    = ! empty( $_POST['rememberme'] );
		$redirect_to = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? sanitize_url( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		$interim     = isset( $_REQUEST['interim-login'] );
		// phpcs:enable

		$this->sessions->end_latest( $user->ID );
		$this->challenges->create( $user, $remember, $redirect_to, $interim );

		if ( 'email' === ( $this->verifier->available( $user )[0] ?? '' ) ) {
			$this->verifier->send_email_code( $user );
		}

		wp_safe_redirect( $this->form_url( $interim ) );
		exit;
	}

	/**
	 * Show and process the code form.
	 */
	public function handle(): void {
		nocache_headers();

		$lockout = $this->lockouts->active_lockout_for( $this->client_ip->get() );

		if ( null !== $lockout ) {
			$this->render_lockout( $lockout );
		}

		$challenge = $this->challenges->current();
		$methods   = null === $challenge ? array() : $this->verifier->available( $challenge['user'] );

		if ( null === $challenge || array() === $methods ) {
			$this->restart( 'expired', null === $challenge ? null : $challenge['user'] );
		}

		$user   = $challenge['user'];
		$method = $this->requested_method( $methods );
		$errors = new \WP_Error();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by verify_form_token(), tied to the challenge cookie.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$token = isset( $_POST['lvl_ls_token'] ) && is_string( $_POST['lvl_ls_token'] ) ? sanitize_text_field( wp_unslash( $_POST['lvl_ls_token'] ) ) : '';

			if ( ! $this->challenges->verify_form_token( $token ) ) {
				$errors->add( 'lvl_login_security_2fa_form', __( 'The form expired. Please try again.', 'lvl-login-security' ) );
			} elseif ( isset( $_POST['lvl_ls_resend'] ) && 'email' === $method ) {
				if ( $this->verifier->send_email_code( $user ) ) {
					$errors->add( 'lvl_login_security_2fa_sent', __( 'A new code is on its way.', 'lvl-login-security' ), 'message' );
				} else {
					$errors->add( 'lvl_login_security_2fa_wait', __( 'Please wait a moment before asking for another code.', 'lvl-login-security' ) );
				}
			} else {
				$code = isset( $_POST['lvl_ls_code'] ) && is_string( $_POST['lvl_ls_code'] ) ? sanitize_text_field( wp_unslash( $_POST['lvl_ls_code'] ) ) : '';

				if ( $this->verifier->verify( $user, $method, $code ) ) {
					$this->complete( $user, $challenge, $method, ! empty( $_POST['lvl_ls_remember_device'] ) );
				}

				$this->fail( $user, $method, $challenge['interim'] );
				$errors->add( 'lvl_login_security_2fa_invalid', __( 'That code isn\'t valid. Please try again.', 'lvl-login-security' ) );
			}
		}
		// phpcs:enable

		$this->render_form( $user, $method, $methods, $challenge['interim'], $errors );
	}

	/**
	 * Count a wrong code against the challenge and the IP.
	 *
	 * @param \WP_User $user    User.
	 * @param string   $method  Method used.
	 * @param bool     $interim Whether this is the re-login modal.
	 */
	private function fail( \WP_User $user, string $method, bool $interim ): void {
		/**
		 * Fires when a wrong two-factor code is entered.
		 *
		 * @param \WP_User $user   User.
		 * @param string   $method "totp", "email" or "backup".
		 */
		do_action( 'lvl_login_security_2fa_failed', $user, $method );

		$tries   = $this->challenges->record_failure( $user->ID );
		$lockout = $this->lockouts->register_failure( $this->client_ip->get(), (string) $user->user_login, false );

		if ( null !== $lockout ) {
			$this->challenges->clear( $user->ID );
			$this->render_lockout( $lockout );
		}

		if ( $tries >= self::MAX_TRIES ) {
			/**
			 * Fires when a user enters too many wrong codes and must log in again.
			 *
			 * @param \WP_User $user User.
			 */
			do_action( 'lvl_login_security_2fa_too_many_attempts', $user );

			$this->challenges->clear( $user->ID );
			$this->restart( 'too_many', $user, $interim );
		}
	}

	/**
	 * Log the user in after a verified code and send them on.
	 *
	 * @param \WP_User                                                  $user            User.
	 * @param array{remember: bool, redirect_to: string, interim: bool} $challenge       Challenge data.
	 * @param string                                                    $method          Method used.
	 * @param bool                                                      $remember_device Whether to remember this browser.
	 */
	private function complete( \WP_User $user, array $challenge, string $method, bool $remember_device ): never {
		$this->challenges->clear( $user->ID );

		if ( $remember_device ) {
			$this->devices->remember( $user );
		}

		wp_set_auth_cookie( $user->ID, $challenge['remember'] );
		wp_set_current_user( $user->ID );

		/**
		 * Fires after a two-factor code is verified and the user is logged in.
		 *
		 * @param \WP_User $user   User.
		 * @param string   $method "totp", "email" or "backup".
		 */
		do_action( 'lvl_login_security_2fa_verified', $user, $method );

		if ( 'backup' === $method ) {
			/**
			 * Fires after a backup code is used to log in.
			 *
			 * @param \WP_User $user      User.
			 * @param int      $remaining Unused backup codes left.
			 */
			do_action( 'lvl_login_security_2fa_backup_code_used', $user, $this->verifier->backup_codes_remaining( $user ) );
		}

		// Let everything else that listens for logins run now that the login is complete.
		$this->verified = true;
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

		if ( $challenge['interim'] ) {
			$this->render_interim_success();
		}

		$requested   = $challenge['redirect_to'];
		$redirect_to = apply_filters( 'login_redirect', '' !== $requested ? $requested : admin_url(), $requested, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

		wp_safe_redirect( (string) $redirect_to );
		exit;
	}

	/**
	 * The method to show: the one requested if available, else the user's own.
	 *
	 * @param string[] $methods Available methods.
	 */
	private function requested_method( array $methods ): string {
		// phpcs:disable WordPress.Security.NonceVerification -- Only selects among the user's own methods.
		$requested = '';

		if ( isset( $_REQUEST['method'] ) && is_string( $_REQUEST['method'] ) ) {
			$requested = sanitize_key( wp_unslash( $_REQUEST['method'] ) );
		}
		// phpcs:enable

		return in_array( $requested, $methods, true ) ? $requested : $methods[0];
	}

	/**
	 * URL of the code form.
	 *
	 * @param bool   $interim Whether this is the re-login modal.
	 * @param string $method  Method to show, or "" for the default.
	 */
	public function form_url( bool $interim, string $method = '' ): string {
		$args = array( 'action' => self::ACTION );

		if ( '' !== $method ) {
			$args['method'] = $method;
		}

		if ( $interim ) {
			$args['interim-login'] = '1';
		}

		return add_query_arg( $args, wp_login_url() );
	}

	/**
	 * Send the user back to the password form with a notice.
	 *
	 * @param string        $notice  Notice key.
	 * @param \WP_User|null $user    User, when known.
	 * @param bool          $interim Whether this is the re-login modal.
	 */
	private function restart( string $notice, ?\WP_User $user = null, bool $interim = false ): never {
		if ( null !== $user ) {
			$this->challenges->clear( $user->ID );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only keeps the modal layout.
		$interim = $interim || isset( $_REQUEST['interim-login'] );

		wp_safe_redirect( $this->messages->login_url( $notice, $interim ) );
		exit;
	}

	/**
	 * Show the lockout message instead of the form.
	 *
	 * @param Lockout $lockout Active lockout.
	 */
	private function render_lockout( Lockout $lockout ): never {
		status_header( 403 );

		login_header( __( 'Log In', 'lvl-login-security' ), '', $this->lockout_message->error( $lockout ) );
		login_footer();

		exit;
	}

	/**
	 * The page the re-login modal recognises as a successful login.
	 */
	private function render_interim_success(): never {
		$GLOBALS['interim_login'] = 'success'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Read by login_header() to mark the modal as done.

		login_header( '', '<p class="message">' . esc_html__( 'You have logged in successfully.', 'lvl-login-security' ) . '</p>' );
		login_footer();

		exit;
	}

	/**
	 * Show the code form.
	 *
	 * @param \WP_User  $user    User.
	 * @param string    $method  Method shown.
	 * @param string[]  $methods Available methods.
	 * @param bool      $interim Whether this is the re-login modal.
	 * @param \WP_Error $errors  Errors and messages.
	 */
	private function render_form( \WP_User $user, string $method, array $methods, bool $interim, \WP_Error $errors ): never {
		wp_enqueue_style( 'lvl-login-security-login', $this->url . 'assets/css/login.css', array(), $this->version );

		$form = array(
			'action'        => $this->form_url( $interim, $method ),
			'method'        => $method,
			'token'         => $this->challenges->form_token(),
			'instructions'  => $this->instructions( $user, $method ),
			'remember_days' => $this->devices->is_enabled() ? $this->devices->days() : 0,
			'backup_left'   => 'backup' === $method ? $this->verifier->backup_codes_remaining( $user ) : 0,
			'switch_links'  => array(),
		);

		foreach ( $methods as $other ) {
			if ( $other !== $method ) {
				$form['switch_links'][ $this->form_url( $interim, $other ) ] = $this->switch_label( $other );
			}
		}

		login_header( __( 'Two-factor authentication', 'lvl-login-security' ), '', $errors );
		require $this->path . 'templates/login-challenge.php';
		login_footer( 'lvl-ls-code' );

		exit;
	}

	/**
	 * Instructions for a method.
	 *
	 * @param \WP_User $user   User.
	 * @param string   $method Method.
	 */
	private function instructions( \WP_User $user, string $method ): string {
		return match ( $method ) {
			'totp'  => __( 'Enter the 6-digit code from your authenticator app.', 'lvl-login-security' ),
			'email' => sprintf(
				/* translators: %s: partly hidden email address. */
				__( 'We emailed a 6-digit code to %s. Enter it below.', 'lvl-login-security' ),
				$this->mask_email( (string) $user->user_email )
			),
			default => __( 'Enter one of your backup codes. Each code works once.', 'lvl-login-security' ),
		};
	}

	/**
	 * Link text for switching to a method.
	 *
	 * @param string $method Method.
	 */
	private function switch_label( string $method ): string {
		return match ( $method ) {
			'totp'  => __( 'Use your authenticator app', 'lvl-login-security' ),
			'email' => __( 'Use the code we emailed you', 'lvl-login-security' ),
			default => __( 'Use a backup code', 'lvl-login-security' ),
		};
	}

	/**
	 * Hide most of an email address: "jane@example.com" becomes "j***@example.com".
	 *
	 * @param string $email Email address.
	 */
	private function mask_email( string $email ): string {
		$at = strrpos( $email, '@' );

		return false === $at ? '***' : substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}
}
