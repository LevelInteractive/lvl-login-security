<?php
/**
 * Where users set up two-factor.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * The setup page sits under Users (or Profile for users who can't manage users),
 * matching where add_users_page() puts it.
 */
class SetupLink {

	/**
	 * Admin page slug.
	 */
	public const SLUG = 'lvl-login-security-2fa';

	/**
	 * URL of the setup page for the current user.
	 */
	public function url(): string {
		return admin_url( $this->parent() . '?page=' . self::SLUG );
	}

	/**
	 * Whether the current admin request is the setup page.
	 */
	public function is_current(): bool {
		global $pagenow;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page check.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		return self::SLUG === $page && in_array( $pagenow, array( 'users.php', 'profile.php' ), true );
	}

	/**
	 * Parent admin file, as add_users_page() chooses it.
	 */
	private function parent(): string {
		return current_user_can( 'edit_users' ) ? 'users.php' : 'profile.php';
	}
}
