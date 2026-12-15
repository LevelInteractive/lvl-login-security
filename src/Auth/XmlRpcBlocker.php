<?php
/**
 * Turns off XML-RPC.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Auth;

use Level\LoginSecurity\Settings\Settings;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * XML-RPC accepts a username and password on every call and can't show a
 * two-factor prompt, so it's a common brute force and 2FA bypass route.
 * When the setting is on, every XML-RPC method (including pingbacks) is removed
 * and the endpoint is no longer advertised.
 */
class XmlRpcBlocker {

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		if ( ! $this->settings->disable_xmlrpc() ) {
			return;
		}

		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', '__return_empty_array', PHP_INT_MAX );
		add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
		add_filter( 'bloginfo_url', array( $this, 'remove_pingback_url' ), 10, 2 );
		remove_action( 'wp_head', 'rsd_link' );
	}

	/**
	 * Stop advertising the pingback endpoint in response headers.
	 *
	 * @param array<string, string> $headers Response headers.
	 * @return array<string, string>
	 */
	public function remove_pingback_header( array $headers ): array {
		unset( $headers['X-Pingback'] );

		return $headers;
	}

	/**
	 * Return an empty pingback URL so themes don't print it.
	 *
	 * @param string $output URL.
	 * @param string $show   Which bloginfo value was requested.
	 */
	public function remove_pingback_url( $output, $show ) {
		return 'pingback_url' === $show ? '' : $output;
	}
}
