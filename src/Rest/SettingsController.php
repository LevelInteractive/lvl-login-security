<?php
/**
 * Settings REST endpoints.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Rest;

use Level\LoginSecurity\Network\IpResolver;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Settings\SettingsSanitizer;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * GET/POST /lvl-login-security/v1/settings
 */
class SettingsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		[ $attempts_min, $attempts_max ] = SettingsSanitizer::BOUNDS['max_attempts'];
		[ $window_min, $window_max ]     = SettingsSanitizer::BOUNDS['attempt_window'];
		[ $duration_min, $duration_max ] = SettingsSanitizer::BOUNDS['lockout_duration'];

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'max_attempts'        => array(
							'type'    => 'integer',
							'minimum' => $attempts_min,
							'maximum' => $attempts_max,
						),
						'attempt_window'      => array(
							'type'    => 'integer',
							'minimum' => $window_min,
							'maximum' => $window_max,
						),
						'lockout_duration'    => array(
							'type'    => 'integer',
							'minimum' => $duration_min,
							'maximum' => $duration_max,
						),
						'block_unknown_users' => array( 'type' => 'boolean' ),
						'ip_source'           => array(
							'type' => 'string',
							'enum' => IpResolver::SOURCES,
						),
					),
				),
			)
		);
	}

	/**
	 * Current settings.
	 */
	public function show(): \WP_REST_Response|\WP_Error {
		return $this->respond( fn (): array => $this->settings->all() );
	}

	/**
	 * Save settings. Only known, validated keys are passed through.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$input = array_intersect_key( $request->get_params(), SettingsSanitizer::DEFAULTS );

		return $this->respond( fn (): array => $this->settings->update( $input ) );
	}
}
