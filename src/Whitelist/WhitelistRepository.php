<?php
/**
 * Whitelist table access.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Whitelist;

use Level\LoginSecurity\Database\Schema;
use Level\LoginSecurity\Support\Clock;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Reads and writes whitelisted IPs and ranges.
 */
class WhitelistRepository {

	/**
	 * Per-request cache of all entries.
	 *
	 * @var WhitelistEntry[]|null
	 */
	private ?array $cache = null;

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
	 * All entries, newest first. The list is expected to be short.
	 *
	 * @return WhitelistEntry[]
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$rows = $this->wpdb->get_results(
				$this->wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC, id DESC', $this->schema->whitelist_table() )
			);

			$this->cache = array_map( array( WhitelistEntry::class, 'from_row' ), $rows ? $rows : array() );
		}

		return $this->cache;
	}

	/**
	 * Just the IPs/ranges, for matching.
	 *
	 * @return string[]
	 */
	public function ranges(): array {
		return array_map( static fn ( WhitelistEntry $entry ): string => $entry->ip_range, $this->all() );
	}

	/**
	 * Find an entry by ID.
	 *
	 * @param int $id Row ID.
	 */
	public function find( int $id ): ?WhitelistEntry {
		foreach ( $this->all() as $entry ) {
			if ( $entry->id === $id ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Whether this exact IP/range string is already whitelisted.
	 *
	 * @param string $ip_range Normalized IP or range.
	 */
	public function exists( string $ip_range ): bool {
		return in_array( $ip_range, $this->ranges(), true );
	}

	/**
	 * Add an entry and return its ID.
	 *
	 * @param string $ip_range Normalized IP or range.
	 * @param string $note     Admin note.
	 * @param int    $time     Unix timestamp.
	 */
	public function insert( string $ip_range, string $note, int $time ): int {
		$this->wpdb->insert(
			$this->schema->whitelist_table(),
			array(
				'ip_range'   => $ip_range,
				'note'       => $note,
				'created_at' => $this->clock->to_db( $time ),
			),
			array( '%s', '%s', '%s' )
		);

		$this->cache = null;

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Change an entry's note.
	 *
	 * @param int    $id   Row ID.
	 * @param string $note Admin note.
	 */
	public function update_note( int $id, string $note ): void {
		$this->wpdb->update(
			$this->schema->whitelist_table(),
			array( 'note' => $note ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		$this->cache = null;
	}

	/**
	 * Remove an entry.
	 *
	 * @param int $id Row ID.
	 */
	public function delete( int $id ): bool {
		$this->cache = null;

		return (bool) $this->wpdb->delete( $this->schema->whitelist_table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Number of entries.
	 */
	public function count(): int {
		return count( $this->all() );
	}
}
