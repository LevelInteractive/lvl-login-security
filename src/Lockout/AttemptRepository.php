<?php
/**
 * Failed login attempts table access.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Lockout;

use Level\LoginSecurity\Database\Schema;
use Level\LoginSecurity\Support\Clock;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Records failed logins so they can be counted inside the attempt window.
 */
class AttemptRepository {

	/**
	 * Constructor.
	 *
	 * @param \wpdb  $wpdb   WordPress database object.
	 * @param Schema $schema Table names.
	 * @param Clock  $clock  Time formatter.
	 */
	public function __construct(
		private readonly \wpdb $wpdb,
		private readonly Schema $schema,
		private readonly Clock $clock
	) {}

	/**
	 * Record one failed attempt.
	 *
	 * @param string $ip       Client IP.
	 * @param string $username Username tried.
	 * @param int    $time     Unix timestamp.
	 */
	public function record( string $ip, string $username, int $time ): void {
		$this->wpdb->insert(
			$this->schema->attempts_table(),
			array(
				'ip'           => $ip,
				'username'     => $username,
				'attempted_at' => $this->clock->to_db( $time ),
			),
			array( '%s', '%s', '%s' )
		);
	}

	/**
	 * Failed attempts by an IP since a given time.
	 *
	 * @param string $ip    Client IP.
	 * @param int    $since Unix timestamp.
	 */
	public function count_since( string $ip, int $since ): int {
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE ip = %s AND attempted_at >= %s',
				$this->schema->attempts_table(),
				$ip,
				$this->clock->to_db( $since )
			)
		);
	}

	/**
	 * Forget an IP's attempts (after it is locked out or unlocked).
	 *
	 * @param string $ip Client IP.
	 */
	public function clear( string $ip ): void {
		$this->wpdb->delete( $this->schema->attempts_table(), array( 'ip' => $ip ), array( '%s' ) );
	}

	/**
	 * Delete attempts older than a given time.
	 *
	 * @param int $before Unix timestamp.
	 * @return int Rows deleted.
	 */
	public function delete_before( int $before ): int {
		return (int) $this->wpdb->query(
			$this->wpdb->prepare(
				'DELETE FROM %i WHERE attempted_at < %s',
				$this->schema->attempts_table(),
				$this->clock->to_db( $before )
			)
		);
	}
}
