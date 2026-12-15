<?php
/**
 * The current request's client IP.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Network;

use Level\LoginSecurity\Settings\Settings;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Resolves the client IP using the source chosen in settings.
 */
class ClientIp {

	/**
	 * Constructor.
	 *
	 * @param IpResolver $resolver IP resolver.
	 * @param Settings   $settings Plugin settings.
	 */
	public function __construct(
		private readonly IpResolver $resolver,
		private readonly Settings $settings
	) {}

	/**
	 * The client IP for this request.
	 */
	public function get(): string {
		return $this->resolver->resolve( $this->settings->ip_source() );
	}

	/**
	 * What each supported source reports for this request.
	 *
	 * @return array<string, string|null>
	 */
	public function detect_all(): array {
		return $this->resolver->detect_all();
	}
}
