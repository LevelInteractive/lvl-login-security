<?php
/**
 * Unit test bootstrap. Tests cover the WordPress-independent classes, so only a
 * handful of constants, functions and classes are stubbed.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

define( 'WPINC', 'wp-includes' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

/**
 * Translation stub.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 */
function __( string $text, string $domain = 'default' ): string { // phpcs:ignore
	return $text;
}

/**
 * Records actions so tests can assert on them.
 *
 * @param string $hook_name Hook.
 * @param mixed  ...$args   Arguments.
 */
function do_action( string $hook_name, ...$args ): void { // phpcs:ignore
	$GLOBALS['lvl_login_security_test_actions'][] = array( $hook_name, $args );
}

/**
 * Filter stub: returns the value unchanged.
 *
 * @param string $hook_name Hook.
 * @param mixed  $value     Value.
 * @param mixed  ...$args   Extra arguments.
 */
function apply_filters( string $hook_name, $value, ...$args ) { // phpcs:ignore
	return $value;
}

/**
 * Capability stub: users get the capabilities listed in $user->caps.
 *
 * @param WP_User $user       User.
 * @param string  $capability Capability.
 */
function user_can( $user, string $capability ): bool { // phpcs:ignore
	return in_array( $capability, $user->caps, true );
}

/**
 * Minimal WP_User stand-in.
 */
class WP_User { // phpcs:ignore

	/**
	 * Password hash.
	 *
	 * @var string
	 */
	public string $user_pass = '';

	/**
	 * Constructor.
	 *
	 * @param int      $ID         User ID.
	 * @param string   $user_login Login.
	 * @param string   $user_email Email.
	 * @param string[] $caps       Capabilities.
	 * @param string[] $roles      Roles.
	 */
	public function __construct(
		public int $ID = 1, // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		public string $user_login = 'editor',
		public string $user_email = 'editor@example.com',
		public array $caps = array(),
		public array $roles = array( 'editor' )
	) {}
}

/**
 * Plural translation stub.
 *
 * @param string $single Singular.
 * @param string $plural Plural.
 * @param int    $number Count.
 * @param string $domain Text domain.
 */
function _n( string $single, string $plural, int $number, string $domain = 'default' ): string { // phpcs:ignore
	return 1 === $number ? $single : $plural;
}

/**
 * Admin URL stub.
 *
 * @param string $path Path.
 */
function self_admin_url( string $path = '' ): string { // phpcs:ignore
	return 'https://example.com/wp-admin/' . $path;
}

/**
 * Query argument stub (single key/value form only).
 *
 * @param string $key   Key.
 * @param mixed  $value Value.
 * @param string $url   URL.
 */
function add_query_arg( $key, $value, string $url ): string { // phpcs:ignore
	return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . $key . '=' . $value;
}

/**
 * Current user capability stub: reads $GLOBALS['lvl_login_security_test_current_user_caps'].
 *
 * @param string $capability Capability.
 */
function current_user_can( string $capability ): bool { // phpcs:ignore
	return in_array( $capability, $GLOBALS['lvl_login_security_test_current_user_caps'] ?? array(), true );
}

/**
 * Minimal WP_Error stand-in.
 */
class WP_Error { // phpcs:ignore

	/**
	 * Constructor.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @param mixed  $data    Error data.
	 */
	public function __construct( private string $code = '', private string $message = '', private mixed $data = '' ) {}

	/**
	 * Error code.
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Error data.
	 */
	public function get_error_data(): mixed {
		return $this->data;
	}
}

require dirname( __DIR__ ) . '/vendor/autoload.php';

/**
 * User meta stub: reads $GLOBALS['lvl_login_security_test_user_meta'][ user ID ][ key ].
 *
 * @param int    $user_id User ID.
 * @param string $key     Meta key.
 * @param bool   $single  Single value.
 * @return mixed
 */
function get_user_meta( int $user_id, string $key = '', bool $single = false ) { // phpcs:ignore
	$values = $GLOBALS['lvl_login_security_test_user_meta'][ $user_id ][ $key ] ?? array();

	return $single ? ( $values[0] ?? '' ) : $values;
}
