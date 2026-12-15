<?php
/**
 * Why an IP was locked out.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Lockout;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Lockout reasons, stored in the lockouts.reason column.
 */
enum LockoutReason: string {

	case FailedAttempts  = 'failed_attempts';
	case UnknownUsername = 'unknown_username';
	case Manual          = 'manual';

	/**
	 * Human-readable label.
	 */
	public function label(): string {
		// PHPCompatibility 9 doesn't recognise $this inside enum methods.
		return match ( $this ) { // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
			self::FailedAttempts  => __( 'Too many failed logins', 'lvl-login-security' ),
			self::UnknownUsername => __( 'Unknown username', 'lvl-login-security' ),
			self::Manual          => __( 'Added manually', 'lvl-login-security' ),
		};
	}
}
