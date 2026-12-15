<?php
/**
 * WP Activity Log adapter.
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
 * Sends events to WP Activity Log (Melapress) through its Alert_Manager.
 * Does nothing when that plugin isn't active.
 */
class WsalLogger implements EventLogger {

	/**
	 * WP Activity Log's event manager class.
	 */
	private const ALERT_MANAGER = '\WSAL\Controllers\Alert_Manager';

	/**
	 * Register event definitions.
	 *
	 * @param array<string, array<string, array<int, array<int, mixed>>>> $groups Category => subcategory => definitions.
	 */
	public function register_events( array $groups ): void {
		if ( class_exists( self::ALERT_MANAGER ) ) {
			\WSAL\Controllers\Alert_Manager::register_group( $groups );
		}
	}

	/**
	 * Record an event.
	 *
	 * @param int                  $event_id Event ID.
	 * @param array<string, mixed> $data     Event data.
	 */
	public function log( int $event_id, array $data ): void {
		if ( class_exists( self::ALERT_MANAGER ) ) {
			\WSAL\Controllers\Alert_Manager::trigger_event( $event_id, $data );
		}
	}
}
