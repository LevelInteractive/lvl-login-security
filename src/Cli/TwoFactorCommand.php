<?php
/**
 * WP-CLI commands for two-factor.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Cli;

use Level\LoginSecurity\TwoFactor\Policy;
use Level\LoginSecurity\TwoFactor\UserState;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Manage users' two-factor authentication.
 *
 * ## EXAMPLES
 *
 *     wp lvl-login-security 2fa status admin
 *     wp lvl-login-security 2fa reset jane@example.com
 *     wp lvl-login-security 2fa unblock 42
 */
class TwoFactorCommand {

	/**
	 * Constructor.
	 *
	 * @param Policy    $policy Two-factor policy.
	 * @param UserState $state  User meta.
	 */
	public function __construct(
		private readonly Policy $policy,
		private readonly UserState $state
	) {}

	/**
	 * Show a user's two-factor status.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login or email.
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function status( array $args ): void {
		$user     = $this->user( $args[0] );
		$deadline = $this->policy->grace_deadline( $user );

		\WP_CLI::log( sprintf( 'User:     %s (#%d)', $user->user_login, $user->ID ) );
		\WP_CLI::log( sprintf( 'Status:   %s', $this->policy->state( $user )->label() ) );
		\WP_CLI::log( sprintf( 'Method:   %s', $this->policy->is_configured( $user ) ? $this->state->method( $user->ID ) : '-' ) );
		\WP_CLI::log( sprintf( 'Required: %s', $this->policy->is_required( $user ) ? 'yes' : 'no' ) );

		if ( null !== $deadline ) {
			\WP_CLI::log( sprintf( 'Grace ends: %s UTC', gmdate( 'Y-m-d H:i', $deadline ) ) );
		}
	}

	/**
	 * Remove a user's two-factor method, backup codes and remembered devices.
	 *
	 * Their grace period starts again at their next login.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login or email.
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function reset( array $args ): void {
		$user = $this->user( $args[0] );
		$this->state->reset( $user->ID );

		do_action( 'lvl_login_security_2fa_reset', $user->ID );

		\WP_CLI::success( sprintf( 'Two-factor reset for %s.', $user->user_login ) );
	}

	/**
	 * Let a user who missed the grace period log in; they must set up two-factor straight away.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login or email.
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function unblock( array $args ): void {
		$user = $this->user( $args[0] );
		$this->policy->unblock( $user->ID );

		\WP_CLI::success( sprintf( '%s can log in and must set up two-factor first.', $user->user_login ) );
	}

	/**
	 * Find a user by ID, login or email.
	 *
	 * @param string $identifier User ID, login or email.
	 */
	private function user( string $identifier ): \WP_User {
		$user = ctype_digit( $identifier ) ? get_userdata( (int) $identifier ) : false;
		$user = $user ? $user : get_user_by( 'login', $identifier );
		$user = $user ? $user : get_user_by( 'email', $identifier );

		if ( ! $user instanceof \WP_User ) {
			\WP_CLI::error( sprintf( 'User "%s" not found.', $identifier ) );
		}

		return $user;
	}
}
