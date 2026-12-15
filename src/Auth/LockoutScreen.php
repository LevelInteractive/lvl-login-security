<?php
/**
 * Replaces the login form for locked-out visitors.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Auth;

use Level\LoginSecurity\Lockout\LockoutService;
use Level\LoginSecurity\Network\ClientIp;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * While an IP is locked out, wp-login.php shows the lockout message on the
 * standard login page, with no form and no "Lost your password?" link.
 *
 * Other login paths (XML-RPC, application passwords) are blocked by LoginGuard.
 */
class LockoutScreen {

	/**
	 * Constructor.
	 *
	 * @param LockoutService $lockouts  Lockout rules.
	 * @param ClientIp       $client_ip Current client IP.
	 * @param LockoutMessage $message   Lockout message.
	 */
	public function __construct(
		private readonly LockoutService $lockouts,
		private readonly ClientIp $client_ip,
		private readonly LockoutMessage $message
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		// Fires on wp-login.php for the default "login" action, before core handles the request.
		add_action( 'login_form_login', array( $this, 'maybe_render' ) );
	}

	/**
	 * Render the lockout page and stop, if the visitor is locked out.
	 */
	public function maybe_render(): void {
		$lockout = $this->lockouts->active_lockout_for( $this->client_ip->get() );

		if ( null === $lockout ) {
			return;
		}

		/*
		 * A submitted form (or a bot posting directly) is still a login attempt and
		 * restarts the lockout. Core's login form has no nonce to verify; the values
		 * are only checked for presence and the username is sanitized for the log.
		 */
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$username = isset( $_POST['log'] ) && is_string( $_POST['log'] ) ? sanitize_user( wp_unslash( $_POST['log'] ) ) : '';
		$password = ! empty( $_POST['pwd'] );
		// phpcs:enable

		if ( '' !== $username || $password ) {
			$this->lockouts->restart_lockout( $lockout, $username );
		}

		status_header( 403 );
		nocache_headers();

		login_header( __( 'Log In', 'lvl-login-security' ), '', $this->message->error( $lockout ) );
		login_footer();

		exit;
	}
}
