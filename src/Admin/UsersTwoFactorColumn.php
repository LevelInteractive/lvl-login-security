<?php
/**
 * Two-factor status and actions on the Users screen.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Admin;

use Level\LoginSecurity\TwoFactor\Policy;
use Level\LoginSecurity\TwoFactor\TwoFactorState;
use Level\LoginSecurity\TwoFactor\UserState;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Adds a "Two-factor" column and two row actions for users the current user can edit:
 *
 * - Reset two-factor: removes the user's method, backup codes and remembered
 *   devices (for a lost phone). Their grace period starts again at next login.
 * - Unblock: lets a user who missed the grace period log in, straight to setup.
 */
class UsersTwoFactorColumn {

	/**
	 * Column key.
	 */
	private const COLUMN = 'lvl_ls_2fa';

	/**
	 * Admin-post actions.
	 */
	private const RESET   = 'lvl_login_security_2fa_reset';
	private const UNBLOCK = 'lvl_login_security_2fa_unblock';

	/**
	 * Query argument for the result notice.
	 */
	private const NOTICE_ARG = 'lvl_ls_2fa_done';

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
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'manage_users_columns', array( $this, 'add_column' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'render_column' ), 10, 3 );
		add_filter( 'user_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_' . self::RESET, array( $this, 'handle_reset' ) );
		add_action( 'admin_post_' . self::UNBLOCK, array( $this, 'handle_unblock' ) );
		add_action( 'admin_notices', array( $this, 'result_notice' ) );
	}

	/**
	 * Add the column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		$columns[ self::COLUMN ] = __( 'Two-factor', 'lvl-login-security' );

		return $columns;
	}

	/**
	 * Column content.
	 *
	 * @param string $output  Existing output.
	 * @param string $column  Column key.
	 * @param int    $user_id User ID.
	 */
	public function render_column( $output, $column, $user_id ): string {
		if ( self::COLUMN !== $column ) {
			return (string) $output;
		}

		$user = get_userdata( (int) $user_id );

		return $user ? esc_html( $this->policy->state( $user )->label() ) : '';
	}

	/**
	 * Add Reset / Unblock links.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_User              $user    User in the row.
	 * @return array<string, string>
	 */
	public function row_actions( array $actions, $user ): array {
		if ( ! $user instanceof \WP_User || ! current_user_can( 'edit_user', $user->ID ) ) {
			return $actions;
		}

		$state = $this->policy->state( $user );

		if ( TwoFactorState::Configured === $state ) {
			$actions[ self::RESET ] = $this->link( self::RESET, $user->ID, __( 'Reset two-factor', 'lvl-login-security' ) );
		}

		if ( TwoFactorState::Blocked === $state ) {
			$actions[ self::UNBLOCK ] = $this->link( self::UNBLOCK, $user->ID, __( 'Unblock', 'lvl-login-security' ) );
		}

		return $actions;
	}

	/**
	 * Handle "Reset two-factor".
	 */
	public function handle_reset(): void {
		$user_id = $this->authorize( self::RESET );
		$this->state->reset( $user_id );

		/**
		 * Fires after an administrator resets a user's two-factor settings.
		 *
		 * @param int $user_id User ID.
		 */
		do_action( 'lvl_login_security_2fa_reset', $user_id );

		$this->finish( 'reset' );
	}

	/**
	 * Handle "Unblock".
	 */
	public function handle_unblock(): void {
		$user_id = $this->authorize( self::UNBLOCK );
		$this->policy->unblock( $user_id );

		$this->finish( 'unblocked' );
	}

	/**
	 * Confirm a handled action on the Users screen.
	 */
	public function result_notice(): void {
		global $pagenow;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a fixed message.
		$done = isset( $_GET[ self::NOTICE_ARG ] ) && is_string( $_GET[ self::NOTICE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_ARG ] ) ) : '';

		$text = match ( $done ) {
			'reset'     => __( 'Two-factor was reset. The user will be asked to set it up again.', 'lvl-login-security' ),
			'unblocked' => __( 'User unblocked. They must set up two-factor right after logging in.', 'lvl-login-security' ),
			default     => '',
		};

		if ( 'users.php' === $pagenow && '' !== $text ) {
			wp_admin_notice(
				esc_html( $text ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}
	}

	/**
	 * A nonce-protected admin-post link.
	 *
	 * @param string $action  admin-post action.
	 * @param int    $user_id User ID.
	 * @param string $label   Link text.
	 */
	private function link( string $action, int $user_id, string $label ): string {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => $action,
					'user_id' => $user_id,
				),
				admin_url( 'admin-post.php' )
			),
			$action . '_' . $user_id
		);

		return sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) );
	}

	/**
	 * Check the nonce and capability; returns the target user ID.
	 *
	 * @param string $action admin-post action.
	 */
	private function authorize( string $action ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by check_admin_referer() below.
		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;

		check_admin_referer( $action . '_' . $user_id );

		if ( ! $user_id || ! get_userdata( $user_id ) || ! current_user_can( 'edit_user', $user_id ) ) {
			wp_die( esc_html__( 'You do not have permission to change this user.', 'lvl-login-security' ), '', array( 'response' => 403 ) );
		}

		return $user_id;
	}

	/**
	 * Go back to the Users screen with a notice.
	 *
	 * @param string $done Notice key.
	 */
	private function finish( string $done ): never {
		$back = wp_get_referer();

		wp_safe_redirect( add_query_arg( self::NOTICE_ARG, $done, $back ? $back : admin_url( 'users.php' ) ) );
		exit;
	}
}
