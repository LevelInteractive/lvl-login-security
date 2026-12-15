<?php
/**
 * Something that records activity log events.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\ActivityLog;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * An activity log the plugin reports to.
 */
interface EventLogger {

	/**
	 * Register the plugin's event definitions with the log.
	 *
	 * @param array<string, array<string, array<int, array<int, mixed>>>> $groups Category => subcategory => definitions.
	 */
	public function register_events( array $groups ): void;

	/**
	 * Record an event.
	 *
	 * @param int                  $event_id Event ID.
	 * @param array<string, mixed> $data     Event data (placeholders and metadata).
	 */
	public function log( int $event_id, array $data ): void;
}
