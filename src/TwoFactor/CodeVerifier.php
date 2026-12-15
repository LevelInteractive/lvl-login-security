<?php
/**
 * Checks a login code with whichever method the user chose.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\TwoFactor\Methods\BackupCodes;
use Level\LoginSecurity\TwoFactor\Methods\EmailMethod;
use Level\LoginSecurity\TwoFactor\Methods\TotpMethod;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * The login screen offers the user's own method plus backup codes (when enabled and
 * some are left). A method switched off in settings keeps working for users who
 * already use it, so turning one off never removes someone's second factor.
 */
class CodeVerifier {

	/**
	 * Constructor.
	 *
	 * @param UserState   $state    User meta.
	 * @param TotpMethod  $totp     Authenticator method.
	 * @param EmailMethod $email    Email method.
	 * @param BackupCodes $backup   Backup codes.
	 * @param Settings    $settings Plugin settings.
	 */
	public function __construct(
		private readonly UserState $state,
		private readonly TotpMethod $totp,
		private readonly EmailMethod $email,
		private readonly BackupCodes $backup,
		private readonly Settings $settings
	) {}

	/**
	 * Methods the user can use at login, primary first.
	 *
	 * @param \WP_User $user User.
	 * @return string[] "totp", "email" and/or "backup".
	 */
	public function available( \WP_User $user ): array {
		$methods = array();
		$primary = $this->state->method( $user->ID );

		if ( '' !== $primary ) {
			$methods[] = $primary;
		}

		if ( $this->settings->two_factor_method_enabled( 'backup_codes' ) && $this->backup->remaining( $user->ID ) > 0 ) {
			$methods[] = 'backup';
		}

		return $methods;
	}

	/**
	 * Email a login code.
	 *
	 * @param \WP_User $user User.
	 * @return bool False when throttled or sending failed.
	 */
	public function send_email_code( \WP_User $user ): bool {
		return $this->email->send_code( $user->ID, (string) $user->user_email );
	}

	/**
	 * Check a code.
	 *
	 * @param \WP_User $user   User.
	 * @param string   $method One of available().
	 * @param string   $code   Code entered.
	 */
	public function verify( \WP_User $user, string $method, string $code ): bool {
		if ( ! in_array( $method, $this->available( $user ), true ) ) {
			return false;
		}

		return match ( $method ) {
			'totp'   => $this->totp->verify( $user->ID, $code ),
			'email'  => $this->email->verify( $user->ID, $code ),
			'backup' => $this->backup->verify( $user->ID, $code ),
			default  => false,
		};
	}

	/**
	 * Backup codes left.
	 *
	 * @param \WP_User $user User.
	 */
	public function backup_codes_remaining( \WP_User $user ): int {
		return $this->backup->remaining( $user->ID );
	}
}
