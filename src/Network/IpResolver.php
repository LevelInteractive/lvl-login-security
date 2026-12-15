<?php
/**
 * Resolves the visitor's IP address.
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
 * Reads the client IP from the configured $_SERVER key.
 *
 * Proxy headers can be forged by the client, so they should only be used when
 * the site sits behind a proxy or CDN that overwrites them. REMOTE_ADDR is the
 * safe default and the fallback whenever the configured header is missing or invalid.
 */
class IpResolver {

	/**
	 * Supported IP sources (the $_SERVER key).
	 */
	public const SOURCES = array(
		'REMOTE_ADDR',
		'HTTP_X_FORWARDED_FOR',
		'HTTP_X_REAL_IP',
		'HTTP_CF_CONNECTING_IP',
		'HTTP_TRUE_CLIENT_IP',
	);

	/**
	 * Fallback returned when no valid address can be found.
	 */
	public const UNKNOWN = '0.0.0.0';

	/**
	 * Constructor.
	 *
	 * @param IpMatcher            $matcher IP helper.
	 * @param array<string, mixed> $server  Server variables, usually $_SERVER.
	 */
	public function __construct(
		private readonly IpMatcher $matcher,
		private readonly array $server
	) {}

	/**
	 * Resolve the client IP using the given source.
	 *
	 * @param string $source One of self::SOURCES.
	 */
	public function resolve( string $source = 'REMOTE_ADDR' ): string {
		if ( 'REMOTE_ADDR' !== $source && in_array( $source, self::SOURCES, true ) ) {
			$ip = $this->from_key( $source );

			if ( null !== $ip ) {
				return $ip;
			}
		}

		return $this->from_key( 'REMOTE_ADDR' ) ?? self::UNKNOWN;
	}

	/**
	 * The IP each supported source currently reports, for the settings screen.
	 *
	 * @return array<string, string|null> Source => IP, or null when not present.
	 */
	public function detect_all(): array {
		$detected = array();

		foreach ( self::SOURCES as $source ) {
			$detected[ $source ] = $this->from_key( $source );
		}

		return $detected;
	}

	/**
	 * Read and validate an IP from a server key.
	 *
	 * X-Forwarded-For may hold a comma-separated chain ("client, proxy1, proxy2");
	 * the left-most valid address is the original client.
	 *
	 * @param string $key $_SERVER key.
	 */
	private function from_key( string $key ): ?string {
		$value = $this->server[ $key ] ?? '';

		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}

		foreach ( explode( ',', $value ) as $candidate ) {
			$ip = $this->matcher->normalize( $candidate );

			if ( null !== $ip ) {
				return $ip;
			}
		}

		return null;
	}
}
