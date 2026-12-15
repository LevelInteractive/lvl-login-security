<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\ActivityLog;

use Level\LoginSecurity\ActivityLog\EventLogger;

/**
 * Keeps logged events in memory.
 */
final class RecordingLogger implements EventLogger {

	/**
	 * Logged events: [event ID, data].
	 *
	 * @var array<int, array{0: int, 1: array<string, mixed>}>
	 */
	public array $logged = array();

	/**
	 * Registered groups.
	 *
	 * @var array<string, mixed>
	 */
	public array $groups = array();

	public function register_events( array $groups ): void {
		$this->groups = $groups;
	}

	public function log( int $event_id, array $data ): void {
		$this->logged[] = array( $event_id, $data );
	}
}
