<?php
/**
 * Shared REST controller behaviour.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Rest;

use Level\LoginSecurity\Support\ValidationException;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Base for the plugin's REST controllers. Every route requires manage_options;
 * cookie-authenticated requests must also send a valid wp_rest nonce (X-WP-Nonce),
 * which core verifies before the permission callback runs.
 */
abstract class RestController {

	/**
	 * REST namespace.
	 */
	public const NAMESPACE = 'lvl-login-security/v1';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register this controller's routes.
	 */
	abstract public function register_routes(): void;

	/**
	 * Permission callback shared by every route.
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Run an action and map domain errors to WP_Error responses.
	 *
	 * @param callable(): mixed $action Returns response data.
	 * @param int               $status HTTP status on success.
	 */
	protected function respond( callable $action, int $status = 200 ): \WP_REST_Response|\WP_Error {
		try {
			return new \WP_REST_Response( $action(), $status );
		} catch ( ValidationException $e ) {
			return $e->to_wp_error();
		}
	}

	/**
	 * Argument definition for an optional admin note.
	 *
	 * @return array<string, mixed>
	 */
	protected function note_arg(): array {
		return array(
			'type'              => 'string',
			'default'           => '',
			'maxLength'         => 255,
			'sanitize_callback' => 'sanitize_text_field',
		);
	}

	/**
	 * Argument definition for an IP address or CIDR range.
	 *
	 * Format is validated by the services, which return a friendly message.
	 *
	 * @return array<string, mixed>
	 */
	protected function ip_arg(): array {
		return array(
			'type'              => 'string',
			'required'          => true,
			'maxLength'         => 64,
			'sanitize_callback' => 'sanitize_text_field',
		);
	}

	/**
	 * Argument definition for a numeric route ID.
	 *
	 * @return array<string, mixed>
	 */
	protected function id_arg(): array {
		return array(
			'type'     => 'integer',
			'minimum'  => 1,
			'required' => true,
		);
	}
}
