<?php
/**
 * Text shown to locked-out visitors.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Auth;

use Level\LoginSecurity\Lockout\Lockout;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Builds the lockout error. It deliberately doesn't say how long the lockout lasts.
 */
class LockoutMessage {

	/**
	 * WP_Error code used for lockout errors.
	 */
	public const ERROR_CODE = 'lvl_login_security_locked_out';

	/**
	 * The message for a lockout.
	 *
	 * @param Lockout $lockout Active lockout.
	 */
	public function text( Lockout $lockout ): string {
		if ( $lockout->is_permanent ) {
			return __( '<strong>Error:</strong> Logins from your IP address have been blocked.', 'lvl-login-security' );
		}

		return __( '<strong>Error:</strong> Too many failed login attempts. Please try again later.', 'lvl-login-security' );
	}

	/**
	 * The message as a WP_Error.
	 *
	 * @param Lockout $lockout Active lockout.
	 */
	public function error( Lockout $lockout ): \WP_Error {
		return new \WP_Error( self::ERROR_CODE, $this->text( $lockout ) );
	}
}
