<?php
/**
 * Forgets remembered devices when a password changes.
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
 * A password change (own profile, an administrator, WP-CLI or a reset link)
 * forgets every remembered device for that user, so a browser trusted before
 * the change has to enter a two-factor code again.
 */
class PasswordChangeListener {

	/**
	 * Constructor.
	 *
	 * @param TrustedDevices $devices Remembered devices.
	 */
	public function __construct( private readonly TrustedDevices $devices ) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		// wp_set_password(): password reset links and direct calls.
		add_action( 'wp_set_password', array( $this, 'on_password_set' ), 10, 2 );
		// wp_update_user(): profile screens and WP-CLI.
		add_action( 'profile_update', array( $this, 'on_profile_update' ), 10, 3 );
	}

	/**
	 * Password set directly.
	 *
	 * @param string $password New password (unused).
	 * @param int    $user_id  User ID.
	 */
	public function on_password_set( $password, $user_id = 0 ): void {
		unset( $password );

		$this->forget( (int) $user_id );
	}

	/**
	 * User updated: forget devices only if the password hash changed.
	 *
	 * @param int                  $user_id       User ID.
	 * @param \WP_User|mixed       $old_user_data User before the update.
	 * @param array<string, mixed> $userdata      Data that was saved (password already hashed).
	 */
	public function on_profile_update( $user_id, $old_user_data = null, $userdata = array() ): void {
		if (
			! $old_user_data instanceof \WP_User
			|| ! is_array( $userdata )
			|| empty( $userdata['user_pass'] )
			|| $userdata['user_pass'] === $old_user_data->user_pass
		) {
			return;
		}

		$this->forget( (int) $user_id );
	}

	/**
	 * Forget the user's devices.
	 *
	 * @param int $user_id User ID.
	 */
	private function forget( int $user_id ): void {
		if ( $user_id > 0 ) {
			$this->devices->forget_all( $user_id );
		}
	}
}
