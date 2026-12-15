<?php
/**
 * RFC 4648 base32, as used by authenticator apps.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor\Totp;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Base32 encoding without padding.
 */
class Base32 {

	/**
	 * RFC 4648 alphabet.
	 */
	private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	/**
	 * Encode binary data.
	 *
	 * @param string $data Binary data.
	 */
	public function encode( string $data ): string {
		$bits = '';

		foreach ( str_split( $data ) as $char ) {
			$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
		}

		$output = '';

		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$output .= self::ALPHABET[ bindec( str_pad( $chunk, 5, '0' ) ) ];
		}

		return '' === $data ? '' : $output;
	}

	/**
	 * Decode, ignoring case, spaces and padding. Returns null for invalid input.
	 *
	 * @param string $encoded Base32 text.
	 */
	public function decode( string $encoded ): ?string {
		$encoded = strtoupper( str_replace( array( ' ', '=' ), '', $encoded ) );
		$bits    = '';

		foreach ( str_split( $encoded ) as $char ) {
			$index = strpos( self::ALPHABET, $char );

			if ( false === $index ) {
				return null;
			}

			$bits .= str_pad( decbin( $index ), 5, '0', STR_PAD_LEFT );
		}

		$output = '';

		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$output .= chr( (int) bindec( $byte ) );
			}
		}

		return $output;
	}
}
