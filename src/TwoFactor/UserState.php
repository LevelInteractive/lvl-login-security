<?php
/**
 * Per-user two-factor data.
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
 * All two-factor user meta goes through this class. Keys are stored with the
 * lvl_login_security_2fa_ prefix.
 */
class UserState {

	public const METHOD          = 'method';
	public const TOTP_SECRET     = 'totp_secret';
	public const TOTP_LAST_STEP  = 'totp_last_step';
	public const PENDING_TOTP    = 'pending_totp';
	public const EMAIL_CODE      = 'email_code';
	public const BACKUP_CODES    = 'backup_codes';
	public const GRACE_STARTED   = 'grace_started';
	public const UNBLOCKED       = 'unblocked';
	public const DEVICES         = 'devices';
	public const CHALLENGE       = 'challenge';
	public const BYPASS_SESSIONS = 'bypass_sessions';

	/**
	 * Every key, for uninstall.
	 */
	public const KEYS = array(
		self::METHOD,
		self::TOTP_SECRET,
		self::TOTP_LAST_STEP,
		self::PENDING_TOTP,
		self::EMAIL_CODE,
		self::BACKUP_CODES,
		self::GRACE_STARTED,
		self::UNBLOCKED,
		self::DEVICES,
		self::CHALLENGE,
		self::BYPASS_SESSIONS,
	);

	/**
	 * Meta key prefix.
	 */
	private const PREFIX = 'lvl_login_security_2fa_';

	/**
	 * Read a value.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     One of the class constants.
	 * @param mixed  $fallback Value when the key isn't set.
	 */
	public function get( int $user_id, string $key, mixed $fallback = null ): mixed {
		$value = get_user_meta( $user_id, self::PREFIX . $key, true );

		return '' === $value || false === $value ? $fallback : $value;
	}

	/**
	 * Write a value.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     One of the class constants.
	 * @param mixed  $value   Value.
	 */
	public function set( int $user_id, string $key, mixed $value ): void {
		update_user_meta( $user_id, self::PREFIX . $key, $value );
	}

	/**
	 * Remove a value.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     One of the class constants.
	 */
	public function delete( int $user_id, string $key ): void {
		delete_user_meta( $user_id, self::PREFIX . $key );
	}

	/**
	 * The user's active method: "totp", "email" or "" when not set up.
	 *
	 * @param int $user_id User ID.
	 */
	public function method( int $user_id ): string {
		$method = $this->get( $user_id, self::METHOD, '' );

		return in_array( $method, array( 'totp', 'email' ), true ) ? $method : '';
	}

	/**
	 * Remove everything: method, secrets, codes, devices, and grace/unblock status.
	 * The grace period restarts at the user's next login.
	 *
	 * @param int $user_id User ID.
	 */
	public function reset( int $user_id ): void {
		foreach ( self::KEYS as $key ) {
			$this->delete( $user_id, $key );
		}
	}

	/**
	 * Full meta key, for uninstall.
	 *
	 * @param string $key One of the class constants.
	 */
	public static function meta_key( string $key ): string {
		return self::PREFIX . $key;
	}
}
