<?php
/**
 * Daily housekeeping.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Cron;

use Level\LoginSecurity\Lockout\AttemptRepository;
use Level\LoginSecurity\Lockout\LockoutRepository;
use Level\LoginSecurity\Support\Clock;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Prunes old failed attempts and long-expired lockouts.
 */
class Cleanup {

	/**
	 * Cron hook name.
	 */
	public const HOOK = 'lvl_login_security_cleanup';

	/**
	 * How long expired lockouts stay visible under the "Expired" filter.
	 */
	private const EXPIRED_RETENTION = 30 * DAY_IN_SECONDS;

	/**
	 * Attempts older than the longest possible window (1 day) are never counted.
	 */
	private const ATTEMPT_RETENTION = DAY_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param LockoutRepository $lockouts Lockout storage.
	 * @param AttemptRepository $attempts Attempt storage.
	 * @param Clock             $clock    Time source.
	 */
	public function __construct(
		private readonly LockoutRepository $lockouts,
		private readonly AttemptRepository $attempts,
		private readonly Clock $clock
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	/**
	 * Schedule the daily event if it isn't already.
	 */
	public function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( $this->clock->now() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Delete stale rows.
	 */
	public function run(): void {
		$now = $this->clock->now();

		$this->lockouts->delete_expired_before( $now - self::EXPIRED_RETENTION );
		$this->attempts->delete_before( $now - self::ATTEMPT_RETENTION );
	}

	/**
	 * Remove the scheduled event.
	 */
	public function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
