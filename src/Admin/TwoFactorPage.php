<?php
/**
 * The user's own two-factor page.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Admin;

use Level\LoginSecurity\Rest\RestController;
use Level\LoginSecurity\TwoFactor\SetupLink;
use Level\LoginSecurity\TwoFactor\SetupService;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Users > Two-factor (Profile > Two-factor for users who can't manage users).
 * Every logged-in user can open it.
 */
class TwoFactorPage {

	/**
	 * Entry script module name.
	 */
	private const ENTRY_MODULE = 'two-factor';

	/**
	 * Script modules: name => [path under assets/, dependency names].
	 */
	private const MODULES = array(
		'api-client'        => array( 'js/ApiClient.js', array() ),
		'toaster'           => array( 'js/Toaster.js', array() ),
		'confirm-dialog'    => array( 'js/ConfirmDialog.js', array() ),
		'qrcode-generator'  => array( 'vendor/qrcode-generator/qrcode.js', array() ),
		'qr-code'           => array( 'js/QrCode.js', array( 'qrcode-generator' ) ),
		'backup-codes-view' => array( 'js/BackupCodesView.js', array() ),
		'code-form'         => array( 'js/CodeForm.js', array() ),
		'two-factor-setup'  => array( 'js/TwoFactorSetup.js', array( 'code-form' ) ),
		'two-factor'        => array(
			'js/two-factor.js',
			array( 'api-client', 'toaster', 'confirm-dialog', 'qr-code', 'backup-codes-view', 'two-factor-setup' ),
		),
	);

	/**
	 * Hook suffix returned by add_users_page().
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param SetupService  $setup   Setup rules.
	 * @param ScriptModules $modules Script module loader.
	 * @param string        $url     Plugin base URL.
	 * @param string        $path    Plugin base path.
	 * @param string        $version Plugin version.
	 */
	public function __construct(
		private readonly SetupService $setup,
		private readonly ScriptModules $modules,
		private readonly string $url,
		private readonly string $path,
		private readonly string $version
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'script_module_data_' . ScriptModules::PREFIX . self::ENTRY_MODULE, array( $this, 'module_data' ) );
	}

	/**
	 * Add the page under Users (or Profile).
	 */
	public function add_menu(): void {
		$this->hook_suffix = (string) add_users_page(
			__( 'Two-factor authentication', 'lvl-login-security' ),
			__( 'Two-factor', 'lvl-login-security' ),
			'read',
			SetupLink::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Load CSS and JS on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'lvl-login-security-admin', $this->url . 'assets/css/admin.css', array(), $this->version );
		$this->modules->enqueue( self::ENTRY_MODULE, self::MODULES );
	}

	/**
	 * Data passed to the entry module.
	 *
	 * @param array<string, mixed> $data Existing data.
	 * @return array<string, mixed>
	 */
	public function module_data( array $data ): array {
		$user = wp_get_current_user();

		return array_merge(
			$data,
			array(
				'restUrl'  => esc_url_raw( rest_url( RestController::NAMESPACE . '/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'siteName' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'username' => (string) $user->user_login,
				'i18n'     => ( new Strings() )->two_factor(),
			)
		);
	}

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'lvl-login-security' ) );
		}

		$status = $this->setup->status( wp_get_current_user() );

		require $this->path . 'templates/two-factor-page.php';
	}
}
