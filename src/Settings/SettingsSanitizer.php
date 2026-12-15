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
 * and numbers are clamped to safe ranges.
 */
class SettingsSanitizer {

	/**
	 * Default settings.
	 */
	public const DEFAULTS = array(
		'max_attempts'        => 5,
		'attempt_window'      => 15,
		'lockout_duration'    => 60,
		'block_unknown_users' => false,
		'ip_source'           => 'REMOTE_ADDR',
	);

	/**
	 * Inclusive [min, max] bounds for integer settings.
	 * Window: up to 1 day. Duration: up to 1 year. Both in minutes.
	 */
	public const BOUNDS = array(
		'max_attempts'     => array( 1, 100 ),
		'attempt_window'   => array( 1, 1440 ),
		'lockout_duration' => array( 1, 525600 ),
	);

	/**
	 * Merge input over the current settings and sanitize the result.
	 *
	 * @param array<string, mixed> $input   Submitted values (may be partial).
	 * @param array<string, mixed> $current Current stored settings.
	 * @return array{max_attempts: int, attempt_window: int, lockout_duration: int, block_unknown_users: bool, ip_source: string}
	 */
	public function sanitize( array $input, array $current = array() ): array {
		$base   = array_merge( self::DEFAULTS, array_intersect_key( $current, self::DEFAULTS ) );
		$merged = array_merge( $base, array_intersect_key( $input, self::DEFAULTS ) );

		$clean = array();

		foreach ( self::BOUNDS as $key => [ $min, $max ] ) {
			$clean[ $key ] = $this->to_int( $merged[ $key ], (int) $base[ $key ], $min, $max );
		}

		$clean['block_unknown_users'] = $this->to_bool( $merged['block_unknown_users'] );
		$clean['ip_source']           = in_array( $merged['ip_source'], IpResolver::SOURCES, true )
			? $merged['ip_source']
			: self::DEFAULTS['ip_source'];

		return $clean;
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
