<?php
/**
 * Blocks the REST API's user endpoints for visitors.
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
 * The /wp/v2/users endpoints publicly list authors and their slugs, which are
 * usually their usernames. When the setting is on, only users who can edit
 * posts can use them (the block editor needs them for its author list).
 */
class UsersEndpointBlocker {

	/**
	 * Core users route.
	 */
	private const ROUTE = '/wp/v2/users';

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
		if ( ! $this->settings->disable_rest_users() ) {
			return;
		}

		add_filter( 'rest_dispatch_request', array( $this, 'block' ), 10, 3 );
	}

	/**
	 * Refuse requests to the users endpoints, including /users/<id> and /users/me.
	 *
	 * @param mixed            $result  Dispatch result, null to let the request through.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $route   Registered route pattern that matched the request.
	 * @return mixed
	 */
	public function block( $result, $request, $route ) {
		if ( ! $this->is_users_route( (string) $route ) || current_user_can( 'edit_posts' ) ) {
			return $result;
		}

		return new \WP_Error( 'rest_forbidden', __( 'Access denied.', 'lvl-login-security' ), array( 'status' => 403 ) );
	}

	/**
	 * Whether a route is the users collection or anything below it.
	 *
	 * @param string $route Route pattern.
	 */
	private function is_users_route( string $route ): bool {
		return self::ROUTE === $route || str_starts_with( $route, self::ROUTE . '/' );
	}
}
