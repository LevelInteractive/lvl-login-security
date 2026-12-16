<?php
/**
 * Stand-ins for WP Engine's sign-on mu-plugin (wpe-wp-sign-on-plugin).
 *
 * phpcs:disable
 */

declare(strict_types=1);

namespace wpengine\sign_on_plugin;

class WPESignOnPlugin {}

class SignOnUserProvider {

	/**
	 * Runs the callback the way WP Engine fires wp_login: from inside login_user().
	 */
	public function login_user( callable $fire_wp_login ): bool {
		return $fire_wp_login();
	}
}

class UserRequestIdHelper {

	public const WPE_LOGGED_REQUEST_IDS = 'WPE_LOGGED_REQUEST_IDS';

	/**
	 * Whether the helper confirms the request (set by tests).
	 */
	public static bool $matches = false;

	/**
	 * Throw instead of answering (set by tests).
	 */
	public static bool $throws = false;

	/**
	 * Arguments of the last call.
	 *
	 * @var array<int, mixed>
	 */
	public static array $last_args = array();

	public function request_id_matches_logged_request_id_for_user( $email, $request_ids ): bool {
		self::$last_args = array( $email, $request_ids );

		if ( self::$throws ) {
			throw new \RuntimeException( 'boom' );
		}

		return self::$matches;
	}
}
