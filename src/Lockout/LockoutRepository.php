<?php
/**
 * Lockouts table access.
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
 * Reads and writes lockout rows. All times are Unix timestamps (UTC).
 */
class LockoutRepository {

	/**
	 * Status filters accepted by paginate().
	 */
	public const STATUSES = array( 'active', 'permanent', 'temporary', 'expired', 'all' );

	/**
	 * Constructor.
	 *
	 * @param \wpdb  $wpdb   WordPress database object.
	 * @param Schema $schema Table names.
	 * @param Clock  $clock  Time source / formatter.
	 */
	public function __construct(
		private readonly \wpdb $wpdb,
		private readonly Schema $schema,
		private readonly Clock $clock
	) {}

	/**
	 * Find a lockout by ID.
	 *
	 * @param int $id Row ID.
	 */
	public function find( int $id ): ?Lockout {
		$row = $this->wpdb->get_row(
			$this->wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->schema->lockouts_table(), $id )
		);

		return $row ? Lockout::from_row( $row ) : null;
	}

	/**
	 * The active lockout stored for this exact IP (or range string), if any.
	 * Permanent lockouts win over temporary ones.
	 *
	 * @param string $ip  IP address or CIDR range, exactly as stored.
	 * @param int    $now Unix timestamp.
	 */
	public function find_active_exact( string $ip, int $now ): ?Lockout {
		$row = $this->wpdb->get_row(
			$this->wpdb->prepare(
				'SELECT * FROM %i
				WHERE ip = %s AND ( is_permanent = 1 OR expires_at > %s )
				ORDER BY is_permanent DESC, expires_at DESC
				LIMIT 1',
				$this->schema->lockouts_table(),
				$ip,
				$this->clock->to_db( $now )
			)
		);

		return $row ? Lockout::from_row( $row ) : null;
	}

	/**
	 * Active lockouts that cover a CIDR range rather than a single IP.
	 *
	 * @param int $now Unix timestamp.
	 * @return Lockout[]
	 */
	public function active_ranges( int $now ): array {
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				'SELECT * FROM %i WHERE ip LIKE %s AND ( is_permanent = 1 OR expires_at > %s )',
				$this->schema->lockouts_table(),
				'%/%',
				$this->clock->to_db( $now )
			)
		);

		return array_map( array( Lockout::class, 'from_row' ), $rows ? $rows : array() );
	}

	/**
	 * All active lockouts.
	 *
	 * @param int $now Unix timestamp.
	 * @return Lockout[]
	 */
	public function active( int $now ): array {
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				'SELECT * FROM %i WHERE is_permanent = 1 OR expires_at > %s',
				$this->schema->lockouts_table(),
				$this->clock->to_db( $now )
			)
		);

		return array_map( array( Lockout::class, 'from_row' ), $rows ? $rows : array() );
	}

	/**
	 * A page of lockouts for the admin screen, newest first.
	 *
	 * @param string $status   One of self::STATUSES.
	 * @param string $search   Matches IP, username or note.
	 * @param int    $page     1-based page number.
	 * @param int    $per_page Rows per page.
	 * @param int    $now      Unix timestamp.
	 * @return array{items: Lockout[], total: int}
	 */
	public function paginate( string $status, string $search, int $page, int $per_page, int $now ): array {
		$now_db = $this->clock->to_db( $now );
		$where  = array();
		$args   = array( $this->schema->lockouts_table() );

		switch ( $status ) {
			case 'permanent':
				$where[] = 'is_permanent = 1';
				break;
			case 'temporary':
				$where[] = 'is_permanent = 0 AND expires_at > %s';
				$args[]  = $now_db;
				break;
			case 'expired':
				$where[] = 'is_permanent = 0 AND expires_at <= %s';
				$args[]  = $now_db;
				break;
			case 'all':
				break;
			default:
				$where[] = '( is_permanent = 1 OR expires_at > %s )';
				$args[]  = $now_db;
		}

		if ( '' !== $search ) {
			$like    = '%' . $this->wpdb->esc_like( $search ) . '%';
			$where[] = '( ip LIKE %s OR username LIKE %s OR note LIKE %s )';
			array_push( $args, $like, $like, $like );
		}

		$where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';

		/*
		 * $where_sql only contains the fixed fragments above; every value is a
		 * placeholder bound through prepare().
		 */
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$total = (int) $this->wpdb->get_var(
			$this->wpdb->prepare( "SELECT COUNT(*) FROM %i {$where_sql}", $args )
		);

		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM %i {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				array_merge( $args, array( $per_page, max( 0, ( $page - 1 ) * $per_page ) ) )
			)
		);
		// phpcs:enable

		return array(
			'items' => array_map( array( Lockout::class, 'from_row' ), $rows ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Insert a lockout and return its ID.
	 *
	 * @param string        $ip           IP address or CIDR range.
	 * @param string        $username     Last username tried.
	 * @param LockoutReason $reason       Reason.
	 * @param int           $attempts     Failed attempt count.
	 * @param bool          $is_permanent Whether it never expires.
	 * @param string        $note         Admin note.
	 * @param int           $created_at   Unix timestamp.
	 * @param int|null      $expires_at   Unix timestamp, or null when permanent.
	 */
	public function insert(
		string $ip,
		string $username,
		LockoutReason $reason,
		int $attempts,
		bool $is_permanent,
		string $note,
		int $created_at,
		?int $expires_at
	): int {
		$this->wpdb->insert(
			$this->schema->lockouts_table(),
			array(
				'ip'           => $ip,
				'username'     => $username,
				'reason'       => $reason->value,
				'attempts'     => $attempts,
				'is_permanent' => $is_permanent ? 1 : 0,
				'note'         => $note,
				'created_at'   => $this->clock->to_db( $created_at ),
				'expires_at'   => null === $expires_at ? null : $this->clock->to_db( $expires_at ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Restart a temporary lockout: new expiry, one more attempt, latest username.
	 *
	 * @param int    $id         Row ID.
	 * @param string $username   Username tried.
	 * @param int    $expires_at New expiry (Unix timestamp).
	 */
	public function restart( int $id, string $username, int $expires_at ): bool {
		$table   = $this->schema->lockouts_table();
		$expires = $this->clock->to_db( $expires_at );

		// Keep the previous username when this attempt didn't send one.
		$query = '' === $username
			? $this->wpdb->prepare(
				'UPDATE %i SET expires_at = %s, attempts = attempts + 1 WHERE id = %d AND is_permanent = 0',
				$table,
				$expires,
				$id
			)
			: $this->wpdb->prepare(
				'UPDATE %i SET expires_at = %s, attempts = attempts + 1, username = %s WHERE id = %d AND is_permanent = 0',
				$table,
				$expires,
				$username,
				$id
			);

		return false !== $this->wpdb->query( $query );
	}

	/**
	 * Flag a lockout as permanent, optionally replacing its note.
	 *
	 * @param int         $id   Row ID.
	 * @param string|null $note New note, or null to keep the current one.
	 */
	public function make_permanent( int $id, ?string $note = null ): bool {
		$data = array(
			'is_permanent' => 1,
			'expires_at'   => null,
		);

		if ( null !== $note ) {
			$data['note'] = $note;
		}

		return false !== $this->wpdb->update( $this->schema->lockouts_table(), $data, array( 'id' => $id ) );
	}

	/**
	 * Delete a lockout (unlocks the IP).
	 *
	 * @param int $id Row ID.
	 */
	public function delete( int $id ): bool {
		return (bool) $this->wpdb->delete( $this->schema->lockouts_table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Delete temporary lockouts that expired before a given time.
	 *
	 * @param int $before Unix timestamp.
	 * @return int Rows deleted.
	 */
	public function delete_expired_before( int $before ): int {
		return (int) $this->wpdb->query(
			$this->wpdb->prepare(
				'DELETE FROM %i WHERE is_permanent = 0 AND expires_at < %s',
				$this->schema->lockouts_table(),
				$this->clock->to_db( $before )
			)
		);
	}

	/**
	 * Number of lockouts currently in force.
	 *
	 * @param int $now Unix timestamp.
	 */
	public function count_active( int $now ): int {
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE is_permanent = 1 OR expires_at > %s',
				$this->schema->lockouts_table(),
				$this->clock->to_db( $now )
			)
		);
	}

	/**
	 * Number of permanent lockouts.
	 */
	public function count_permanent(): int {
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE is_permanent = 1', $this->schema->lockouts_table() )
		);
	}

	/**
	 * Number of automatic lockouts created since a given time.
	 *
	 * @param int $since Unix timestamp.
	 */
	public function count_automatic_since( int $since ): int {
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE reason <> %s AND created_at >= %s',
				$this->schema->lockouts_table(),
				LockoutReason::Manual->value,
				$this->clock->to_db( $since )
			)
		);
	}
}
