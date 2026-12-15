<?php
/**
 * Single-use backup codes.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor\Methods;

use Level\LoginSecurity\TwoFactor\UserState;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Ten codes such as "k7m2p-x9q4r". Stored with password_hash(), so they keep
 * working even if the site's salts change. Each code works once.
 */
class BackupCodes {

	/**
	 * Codes per set.
	 */
	public const COUNT = 10;

	/**
	 * Characters used: lowercase letters and digits without look-alikes (0/o, 1/l/i).
	 */
	private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

	/**
	 * Constructor.
	 *
	 * @param UserState            $state        User meta.
	 * @param array<string, mixed> $hash_options Options for password_hash() (tests use a lower cost).
	 */
	public function __construct(
		private readonly UserState $state,
		private readonly array $hash_options = array()
	) {}

	/**
	 * Create a new set, replacing any previous codes. The plain codes are only
	 * available here, so they must be shown to the user straight away.
	 *
	 * @param int $user_id User ID.
	 * @return string[] Codes formatted as "xxxxx-xxxxx".
	 */
	public function generate( int $user_id ): array {
		$codes  = array();
		$hashes = array();

		for ( $i = 0; $i < self::COUNT; $i++ ) {
			$raw = '';

			for ( $j = 0; $j < 10; $j++ ) {
				$raw .= self::ALPHABET[ random_int( 0, strlen( self::ALPHABET ) - 1 ) ];
			}

			$codes[]  = substr( $raw, 0, 5 ) . '-' . substr( $raw, 5 );
			$hashes[] = password_hash( $raw, PASSWORD_DEFAULT, $this->hash_options );
		}

		$this->state->set( $user_id, UserState::BACKUP_CODES, $hashes );

		return $codes;
	}

	/**
	 * Check a code and use it up if it matches.
	 *
	 * @param int    $user_id User ID.
	 * @param string $code    Code entered (case, spaces and dashes are ignored).
	 */
	public function verify( int $user_id, string $code ): bool {
		$normalized = strtolower( preg_replace( '/[\s-]+/', '', $code ) ?? '' );

		if ( 10 !== strlen( $normalized ) ) {
			return false;
		}

		$hashes = $this->hashes( $user_id );

		foreach ( $hashes as $index => $hash ) {
			if ( password_verify( $normalized, $hash ) ) {
				unset( $hashes[ $index ] );
				$this->state->set( $user_id, UserState::BACKUP_CODES, array_values( $hashes ) );

				return true;
			}
		}

		return false;
	}

	/**
	 * Unused codes left.
	 *
	 * @param int $user_id User ID.
	 */
	public function remaining( int $user_id ): int {
		return count( $this->hashes( $user_id ) );
	}

	/**
	 * Remove all codes.
	 *
	 * @param int $user_id User ID.
	 */
	public function clear( int $user_id ): void {
		$this->state->delete( $user_id, UserState::BACKUP_CODES );
	}

	/**
	 * Stored hashes.
	 *
	 * @param int $user_id User ID.
	 * @return string[]
	 */
	private function hashes( int $user_id ): array {
		$hashes = $this->state->get( $user_id, UserState::BACKUP_CODES, array() );

		return is_array( $hashes ) ? array_values( array_filter( $hashes, 'is_string' ) ) : array();
	}
}
