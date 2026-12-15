<?php
/**
 * Settings REST endpoints.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Rest;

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
					'args'                => $this->update_args(),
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

	/**
	 * Argument schema built from the sanitizer's definitions. All arguments are optional.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function update_args(): array {
		$args = array();

		foreach ( SettingsSanitizer::BOUNDS as $key => [ $min, $max ] ) {
			$args[ $key ] = array(
				'type'    => 'integer',
				'minimum' => $min,
				'maximum' => $max,
			);
		}

		foreach ( SettingsSanitizer::BOOLEANS as $key ) {
			$args[ $key ] = array( 'type' => 'boolean' );
		}

		foreach ( SettingsSanitizer::choices() as $key => $allowed ) {
			$args[ $key ] = array(
				'type' => 'string',
				'enum' => $allowed,
			);
		}

		return $args;
	}
}
