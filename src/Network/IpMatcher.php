<?php
/**
 * IP address validation, normalization and CIDR matching.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Network;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Works with single IPv4/IPv6 addresses and CIDR ranges (e.g. 203.0.113.0/24).
 */
class IpMatcher {

	/**
	 * Return the canonical form of a single IP address, or null when invalid.
	 *
	 * Canonical form matters for IPv6, where the same address can be written
	 * several ways (2001:db8::1 vs 2001:0db8:0:0:0:0:0:1).
	 *
	 * @param string $ip Raw IP address.
	 */
	public function normalize( string $ip ): ?string {
		$ip = trim( $ip );

		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}

		$packed = inet_pton( $ip );

		if ( false === $packed ) {
			return null;
		}

		$canonical = inet_ntop( $packed );

		return false === $canonical ? null : $canonical;
	}

	/**
	 * Return the canonical form of an IP or CIDR range, or null when invalid.
	 *
	 * A range with a full-length prefix (/32 or /128) collapses to the plain IP.
	 *
	 * @param string $value IP address or CIDR range.
	 */
	public function normalize_range( string $value ): ?string {
		$value = trim( $value );

		if ( ! str_contains( $value, '/' ) ) {
			return $this->normalize( $value );
		}

		[ $address, $prefix ] = explode( '/', $value, 2 );

		$address = $this->normalize( $address );

		if ( null === $address || ! ctype_digit( $prefix ) ) {
			return null;
		}

		$prefix     = (int) $prefix;
		$max_prefix = $this->is_ipv6( $address ) ? 128 : 32;

		if ( $prefix < 1 || $prefix > $max_prefix ) {
			return null;
		}

		if ( $prefix === $max_prefix ) {
			return $address;
		}

		return $address . '/' . $prefix;
	}

	/**
	 * Whether a value is a CIDR range rather than a single address.
	 *
	 * @param string $value IP address or CIDR range.
	 */
	public function is_range( string $value ): bool {
		return str_contains( $value, '/' );
	}

	/**
	 * Whether an IP address falls inside an IP or CIDR range.
	 *
	 * @param string $ip    IP address to test.
	 * @param string $range Single IP or CIDR range.
	 */
	public function matches( string $ip, string $range ): bool {
		$ip = $this->normalize( $ip );

		if ( null === $ip ) {
			return false;
		}

		if ( ! $this->is_range( $range ) ) {
			return $this->normalize( $range ) === $ip;
		}

		[ $network, $prefix ] = explode( '/', $range, 2 );

		$ip_bin      = inet_pton( $ip );
		$network_bin = inet_pton( trim( $network ) );

		// Different families (IPv4 vs IPv6) or invalid input never match.
		if ( false === $ip_bin || false === $network_bin || strlen( $ip_bin ) !== strlen( $network_bin ) ) {
			return false;
		}

		$prefix = (int) $prefix;
		$bytes  = intdiv( $prefix, 8 );
		$bits   = $prefix % 8;

		if ( 0 !== strncmp( $ip_bin, $network_bin, $bytes ) ) {
			return false;
		}

		if ( 0 === $bits ) {
			return true;
		}

		$mask = ( 0xFF << ( 8 - $bits ) ) & 0xFF;

		return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $network_bin[ $bytes ] ) & $mask );
	}

	/**
	 * Whether an IP matches any of the given ranges.
	 *
	 * @param string   $ip     IP address to test.
	 * @param string[] $ranges Single IPs and/or CIDR ranges.
	 */
	public function matches_any( string $ip, array $ranges ): bool {
		foreach ( $ranges as $range ) {
			if ( $this->matches( $ip, $range ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a canonical address is IPv6.
	 *
	 * @param string $ip Canonical IP address.
	 */
	private function is_ipv6( string $ip ): bool {
		return str_contains( $ip, ':' );
	}
}
