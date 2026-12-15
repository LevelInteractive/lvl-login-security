<?php
/**
 * Whitelist entry value object.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Whitelist;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * One row of the whitelist table.
 */
final class WhitelistEntry {

	/**
	 * Constructor.
	 *
	 * @param int    $id         Row ID.
	 * @param string $ip_range   IP address or CIDR range.
	 * @param string $note       Admin note.
	 * @param int    $created_at Unix timestamp (UTC).
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $ip_range,
		public readonly string $note,
		public readonly int $created_at
	) {}

	/**
	 * Build from a database row.
	 *
	 * @param object $row Row from $wpdb.
	 */
	public static function from_row( object $row ): self {
		$created = strtotime( (string) $row->created_at . ' UTC' );

		return new self(
			(int) $row->id,
			(string) $row->ip_range,
			(string) $row->note,
			false === $created ? 0 : $created
		);
	}

	/**
	 * Data for the REST API.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'         => $this->id,
			'ip_range'   => $this->ip_range,
			'note'       => $this->note,
			'created_at' => gmdate( 'c', $this->created_at ),
		);
	}
}
