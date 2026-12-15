<?php
/**
 * A user managing their own two-factor settings.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Support\ValidationException;
use Level\LoginSecurity\TwoFactor\Methods\BackupCodes;
use Level\LoginSecurity\TwoFactor\Methods\EmailMethod;
use Level\LoginSecurity\TwoFactor\Methods\TotpMethod;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Rules for the setup page. Throws ValidationException; the REST controller
 * turns those into error responses.
 */
class SetupService {

	/**
	 * Constructor.
	 *
	 * @param Settings       $settings Plugin settings.
	 * @param Policy         $policy   Two-factor policy.
	 * @param UserState      $state    User meta.
	 * @param TotpMethod     $totp     Authenticator method.
	 * @param EmailMethod    $email    Email method.
	 * @param BackupCodes    $backup   Backup codes.
	 * @param TrustedDevices $devices  Remembered devices.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Policy $policy,
		private readonly UserState $state,
		private readonly TotpMethod $totp,
		private readonly EmailMethod $email,
		private readonly BackupCodes $backup,
		private readonly TrustedDevices $devices
	) {}

	/**
	 * Everything the setup page shows.
	 *
	 * @param \WP_User $user User.
	 * @return array<string, mixed>
	 */
	public function status( \WP_User $user ): array {
		$state = $this->policy->state( $user );

		return array(
			'state'           => $state->value,
			'stateLabel'      => $state->label(),
			'mustSetUpNow'    => $state->must_set_up_now(),
			'required'        => $this->policy->is_required( $user ),
			'graceDeadline'   => TwoFactorState::Grace === $state ? $this->policy->grace_deadline( $user ) : null,
			'method'          => $this->policy->is_configured( $user ) ? $this->state->method( $user->ID ) : '',
			'email'           => (string) $user->user_email,
			'methods'         => array(
				'totp'        => $this->settings->two_factor_method_enabled( 'totp' ),
				'email'       => $this->settings->two_factor_method_enabled( 'email' ),
				'backupCodes' => $this->settings->two_factor_method_enabled( 'backup_codes' ),
			),
			'backupCodesLeft' => $this->backup->remaining( $user->ID ),
			'rememberEnabled' => $this->devices->is_enabled(),
			'devices'         => $this->devices->count( $user->ID ),
		);
	}

	/**
	 * Start authenticator setup.
	 *
	 * @param \WP_User $user User.
	 * @return array{secret: string, uri: string}
	 * @throws ValidationException When the request isn't allowed or the code is wrong.
	 */
	public function begin_totp( \WP_User $user ): array {
		$this->require_method( 'totp' );

		return $this->totp->begin_setup( $user->ID, (string) ( $user->user_email ? $user->user_email : $user->user_login ) );
	}

	/**
	 * Finish authenticator setup.
	 *
	 * @param \WP_User $user User.
	 * @param string   $code Code from the app.
	 * @return string[] New backup codes, when this created the first set.
	 * @throws ValidationException When the request isn't allowed or the code is wrong.
	 */
	public function confirm_totp( \WP_User $user, string $code ): array {
		$this->require_method( 'totp' );

		$previous = $this->current_method( $user );

		if ( ! $this->totp->confirm_setup( $user->ID, $code ) ) {
			throw new ValidationException( 'invalid_code', __( 'That code isn\'t valid. Check the time on your phone is correct, then try the current code.', 'lvl-login-security' ) );
		}

		return $this->activated( $user, 'totp', $previous );
	}

	/**
	 * Email a setup code to the user.
	 *
	 * @param \WP_User $user User.
	 * @throws ValidationException When the request isn't allowed or the code is wrong.
	 */
	public function send_email_code( \WP_User $user ): void {
		$this->require_method( 'email' );

		if ( '' === (string) $user->user_email ) {
			throw new ValidationException( 'no_email', __( 'Your profile has no email address.', 'lvl-login-security' ) );
		}

		if ( ! $this->email->send_code( $user->ID, (string) $user->user_email ) ) {
			throw new ValidationException( 'email_not_sent', __( 'The email couldn\'t be sent. Wait a moment and try again; if it keeps failing, the site may not be able to send email.', 'lvl-login-security' ), 429 );
		}
	}

	/**
	 * Finish email setup.
	 *
	 * @param \WP_User $user User.
	 * @param string   $code Code from the email.
	 * @return string[] New backup codes, when this created the first set.
	 * @throws ValidationException When the request isn't allowed or the code is wrong.
	 */
	public function confirm_email( \WP_User $user, string $code ): array {
		$this->require_method( 'email' );

		$previous = $this->current_method( $user );

		if ( ! $this->email->confirm_setup( $user->ID, $code ) ) {
			throw new ValidationException( 'invalid_code', __( 'That code isn\'t valid or has expired. Send a new code and try again.', 'lvl-login-security' ) );
		}

		return $this->activated( $user, 'email', $previous );
	}

	/**
	 * Replace the user's backup codes.
	 *
	 * @param \WP_User $user User.
	 * @return string[]
	 * @throws ValidationException When the request isn't allowed or the code is wrong.
	 */
	public function regenerate_backup_codes( \WP_User $user ): array {
		$this->require_method( 'backup_codes' );

		if ( ! $this->policy->is_configured( $user ) ) {
			throw new ValidationException( 'not_configured', __( 'Set up an authenticator app or email codes first.', 'lvl-login-security' ), 409 );
		}

		$codes = $this->backup->generate( $user->ID );

		/**
		 * Fires after a user replaces their backup codes.
		 *
		 * @param \WP_User $user User.
		 */
		do_action( 'lvl_login_security_2fa_backup_codes_regenerated', $user );

		return $codes;
	}

	/**
	 * Forget every remembered device.
	 *
	 * @param \WP_User $user User.
	 */
	public function forget_devices( \WP_User $user ): void {
		$this->devices->forget_all( $user->ID );

		/**
		 * Fires after a user forgets all their remembered devices.
		 *
		 * @param \WP_User $user User.
		 */
		do_action( 'lvl_login_security_2fa_devices_forgotten', $user );
	}

	/**
	 * Turn two-factor off, when the policy doesn't require it.
	 *
	 * @param \WP_User $user User.
	 * @throws ValidationException When the request isn't allowed or the code is wrong.
	 */
	public function disable( \WP_User $user ): void {
		if ( $this->policy->is_required( $user ) ) {
			throw new ValidationException( 'required', __( 'Two-factor authentication is required for your account, so it can\'t be turned off.', 'lvl-login-security' ), 403 );
		}

		$previous = $this->current_method( $user );

		$this->devices->forget_all( $user->ID );
		$this->state->reset( $user->ID );

		/**
		 * Fires after a user turns two-factor off.
		 *
		 * @param \WP_User $user     User.
		 * @param string   $previous Method they were using ("totp", "email" or "").
		 */
		do_action( 'lvl_login_security_2fa_disabled', $user, $previous );
	}

	/**
	 * Tidy up after a method is switched on.
	 *
	 * @param \WP_User $user     User.
	 * @param string   $method   Method switched on.
	 * @param string   $previous Method in use before ("" if none).
	 * @return string[] New backup codes, when this created the first set.
	 */
	private function activated( \WP_User $user, string $method, string $previous ): array {
		if ( 'email' === $method ) {
			$this->totp->remove( $user->ID );
		}

		$this->state->delete( $user->ID, UserState::UNBLOCKED );
		$this->state->delete( $user->ID, UserState::GRACE_STARTED );

		/**
		 * Fires after a user sets up or switches their two-factor method.
		 *
		 * @param \WP_User $user     User.
		 * @param string   $method   New method: "totp" or "email".
		 * @param string   $previous Previous method ("totp", "email" or "").
		 */
		do_action( 'lvl_login_security_2fa_method_set', $user, $method, $previous );

		if ( $this->settings->two_factor_method_enabled( 'backup_codes' ) && 0 === $this->backup->remaining( $user->ID ) ) {
			return $this->backup->generate( $user->ID );
		}

		return array();
	}

	/**
	 * The user's working method, or "" when two-factor isn't set up.
	 *
	 * @param \WP_User $user User.
	 */
	private function current_method( \WP_User $user ): string {
		return $this->policy->is_configured( $user ) ? $this->state->method( $user->ID ) : '';
	}

	/**
	 * Refuse methods switched off in settings.
	 *
	 * @param string $method "totp", "email" or "backup_codes".
	 * @throws ValidationException When the request isn't allowed or the code is wrong.
	 */
	private function require_method( string $method ): void {
		if ( ! $this->settings->two_factor_method_enabled( $method ) ) {
			throw new ValidationException( 'method_disabled', __( 'That method has been turned off by the site administrator.', 'lvl-login-security' ), 403 );
		}
	}
}
