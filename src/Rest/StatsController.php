<?php
/**
 * Dashboard stats REST endpoint.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Rest;

use Level\LoginSecurity\Lockout\LockoutStats;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * GET /lvl-login-security/v1/stats
 */
class StatsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param LockoutStats $stats Stats collector.
	 */
	public function __construct( private readonly LockoutStats $stats ) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/stats',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'show' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * Current figures.
	 */
	public function show(): \WP_REST_Response|\WP_Error {
		return $this->respond( fn (): array => $this->stats->collect() );
	}
}
