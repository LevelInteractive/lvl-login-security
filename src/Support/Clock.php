<?php
/**
 * Clock abstraction so time-dependent logic can be tested.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Support;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Provides the current UTC time.
 */
class Clock {

	/**
	 * MySQL DATETIME format used for all stored timestamps (UTC).
	 */
	public const DB_FORMAT = 'Y-m-d H:i:s';

	/**
	 * Current Unix timestamp.
	 */
	public function now(): int {
		return time();
	}

	/**
	 * Format a Unix timestamp as a UTC MySQL DATETIME string.
	 *
	 * @param int $timestamp Unix timestamp.
	 */
	public function to_db( int $timestamp ): string {
		return gmdate( self::DB_FORMAT, $timestamp );
	}
}
