<?php
/**
 * Lockout value object.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Lockout;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * One row of the lockouts table. Timestamps are Unix seconds (UTC).
 */
final class Lockout {

	/**
	 * Constructor.
	 *
	 * @param int           $id           Row ID.
	 * @param string        $ip           IP address or CIDR range.
	 * @param string        $username     Last username tried (may be empty).
	 * @param LockoutReason $reason       Why the IP was locked out.
	 * @param int           $attempts     Failed attempts that led to the lockout.
	 * @param bool          $is_permanent Whether the lockout never expires.
	 * @param string        $note         Admin note.
	 * @param int           $created_at   When the lockout started.
	 * @param int|null      $expires_at   When it ends; null for permanent lockouts.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $ip,
		public readonly string $username,
		public readonly LockoutReason $reason,
		public readonly int $attempts,
		public readonly bool $is_permanent,
		public readonly string $note,
		public readonly int $created_at,
		public readonly ?int $expires_at
	) {}

	/**
	 * Build from a database row.
	 *
	 * @param object $row Row from $wpdb->get_row()/get_results().
	 */
	public static function from_row( object $row ): self {
		return new self(
			(int) $row->id,
			(string) $row->ip,
			(string) $row->username,
			LockoutReason::tryFrom( (string) $row->reason ) ?? LockoutReason::Manual,
			(int) $row->attempts,
			(bool) (int) $row->is_permanent,
			(string) $row->note,
			self::to_timestamp( (string) $row->created_at ) ?? 0,
			null === $row->expires_at ? null : self::to_timestamp( (string) $row->expires_at )
		);
	}

	/**
	 * Whether the lockout is in force at the given time.
	 *
	 * @param int $now Unix timestamp.
	 */
	public function is_active( int $now ): bool {
		return $this->is_permanent || ( null !== $this->expires_at && $this->expires_at > $now );
	}

	/**
	 * Data for the REST API. Dates are ISO 8601 in UTC so the browser can localize them.
	 *
	 * @param int $now Unix timestamp, used for the active flag.
	 * @return array<string, mixed>
	 */
	public function to_array( int $now ): array {
		return array(
			'id'           => $this->id,
			'ip'           => $this->ip,
			'username'     => $this->username,
			'reason'       => $this->reason->value,
			'reason_label' => $this->reason->label(),
			'attempts'     => $this->attempts,
			'is_permanent' => $this->is_permanent,
			'is_active'    => $this->is_active( $now ),
			'note'         => $this->note,
			'created_at'   => gmdate( 'c', $this->created_at ),
			'expires_at'   => null === $this->expires_at ? null : gmdate( 'c', $this->expires_at ),
		);
	}

	/**
	 * Parse a UTC DATETIME string.
	 *
	 * @param string $datetime MySQL DATETIME.
	 */
	private static function to_timestamp( string $datetime ): ?int {
		$timestamp = strtotime( $datetime . ' UTC' );

		return false === $timestamp ? null : $timestamp;
	}
}
