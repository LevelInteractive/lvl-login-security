<?php
/**
 * Where a user stands with two-factor authentication.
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
 * Two-factor states.
 */
enum TwoFactorState: string {

	/** Set up: a code is required at login. */
	case Configured = 'configured';

	/** Not set up and not required for this user. */
	case NotRequired = 'not_required';

	/** Required, not set up, still inside the grace period. */
	case Grace = 'grace';

	/** Required and overdue: can log in, but the dashboard only shows setup. */
	case SetupRequired = 'setup_required';

	/** Required and overdue: can't log in until an administrator unblocks them. */
	case Blocked = 'blocked';

	/**
	 * Human-readable label.
	 */
	public function label(): string {
		// PHPCompatibility 9 doesn't recognise $this inside enum methods.
		return match ( $this ) { // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
			self::Configured    => __( 'Enabled', 'lvl-login-security' ),
			self::NotRequired   => __( 'Off', 'lvl-login-security' ),
			self::Grace         => __( 'Grace period', 'lvl-login-security' ),
			self::SetupRequired => __( 'Setup required', 'lvl-login-security' ),
			self::Blocked       => __( 'Blocked', 'lvl-login-security' ),
		};
	}

	/**
	 * Whether the user must finish setup before using the dashboard or REST API.
	 */
	public function must_set_up_now(): bool {
		return self::SetupRequired === $this || self::Blocked === $this; // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
	}
}
