<?php
/**
 * Validates and normalizes plugin settings.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Settings;

use Level\LoginSecurity\Network\IpResolver;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Pure sanitizer: unknown keys are dropped, missing keys keep their current value,
 * numbers are clamped to safe ranges and choices are limited to known values.
 */
class SettingsSanitizer {

	/**
	 * After the grace period: users can log in but are kept on the 2FA setup page.
	 */
	public const AFTER_GRACE_BLOCK_DASHBOARD = 'block_dashboard';

	/**
	 * After the grace period: users can't log in until an administrator unblocks them.
	 */
	public const AFTER_GRACE_BLOCK_LOGIN = 'block_login';

	/**
	 * Default settings.
	 */
	public const DEFAULTS = array(
		// Brute force protection.
		'max_attempts'               => 5,
		'attempt_window'             => 15,
		'lockout_duration'           => 60,
		'block_unknown_users'        => false,
		'ip_source'                  => 'REMOTE_ADDR',
		'disable_xmlrpc'             => true,
		'disable_rest_users'         => false,
		// Two-factor authentication.
		'two_factor_required'        => false,
		'two_factor_totp'            => true,
		'two_factor_email'           => true,
		'two_factor_backup_codes'    => true,
		'two_factor_grace_period'    => 72,
		'two_factor_after_grace'     => self::AFTER_GRACE_BLOCK_DASHBOARD,
		'two_factor_remember_device' => true,
		'two_factor_remember_days'   => 30,
	);

	/**
	 * Inclusive [min, max] bounds for integer settings.
	 *
	 * Attempt window: minutes, up to 1 day. Lockout duration: minutes, up to 1 year.
	 * Grace period: hours, 0 (none) up to 1 year. Remember device: days, up to 1 year.
	 */
	public const BOUNDS = array(
		'max_attempts'             => array( 1, 100 ),
		'attempt_window'           => array( 1, 1440 ),
		'lockout_duration'         => array( 1, 525600 ),
		'two_factor_grace_period'  => array( 0, 8760 ),
		'two_factor_remember_days' => array( 1, 365 ),
	);

	/**
	 * Boolean settings.
	 */
	public const BOOLEANS = array(
		'block_unknown_users',
		'disable_xmlrpc',
		'disable_rest_users',
		'two_factor_required',
		'two_factor_totp',
		'two_factor_email',
		'two_factor_backup_codes',
		'two_factor_remember_device',
	);

	/**
	 * Allowed values for choice settings.
	 *
	 * @return array<string, string[]>
	 */
	public static function choices(): array {
		return array(
			'ip_source'              => IpResolver::SOURCES,
			'two_factor_after_grace' => array( self::AFTER_GRACE_BLOCK_DASHBOARD, self::AFTER_GRACE_BLOCK_LOGIN ),
		);
	}

	/**
	 * Merge input over the current settings and sanitize the result.
	 *
	 * @param array<string, mixed> $input   Submitted values (may be partial).
	 * @param array<string, mixed> $current Current stored settings.
	 * @return array<string, mixed> Every key in DEFAULTS, sanitized.
	 */
	public function sanitize( array $input, array $current = array() ): array {
		$base   = array_merge( self::DEFAULTS, array_intersect_key( $current, self::DEFAULTS ) );
		$merged = array_merge( $base, array_intersect_key( $input, self::DEFAULTS ) );

		$clean = array();

		foreach ( self::BOUNDS as $key => [ $min, $max ] ) {
			$clean[ $key ] = $this->to_int( $merged[ $key ], (int) $base[ $key ], $min, $max );
		}

		foreach ( self::BOOLEANS as $key ) {
			$clean[ $key ] = $this->to_bool( $merged[ $key ] );
		}

		foreach ( self::choices() as $key => $allowed ) {
			$clean[ $key ] = in_array( $merged[ $key ], $allowed, true ) ? $merged[ $key ] : self::DEFAULTS[ $key ];
		}

		// At least one way to receive a code must stay available.
		if ( ! $clean['two_factor_totp'] && ! $clean['two_factor_email'] ) {
			$clean['two_factor_totp'] = true;
		}

		// Keep the documented key order.
		return array_merge( array_intersect_key( self::DEFAULTS, $clean ), $clean );
	}

	/**
	 * Convert to an integer within bounds, falling back when not numeric.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $fallback Value to use when $value is not an integer.
	 * @param int   $min      Minimum.
	 * @param int   $max      Maximum.
	 */
	private function to_int( mixed $value, int $fallback, int $min, int $max ): int {
		$int = filter_var( $value, FILTER_VALIDATE_INT );

		if ( false === $int ) {
			$int = $fallback;
		}

		return max( $min, min( $max, $int ) );
	}

	/**
	 * Convert common truthy representations ("1", "true", "on", true) to bool.
	 *
	 * @param mixed $value Raw value.
	 */
	private function to_bool( mixed $value ): bool {
		return true === filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}
}
