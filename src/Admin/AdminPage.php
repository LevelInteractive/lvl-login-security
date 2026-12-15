<?php
/**
 * Admin screen.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Admin;

use Level\LoginSecurity\Lockout\LockoutStats;
use Level\LoginSecurity\Network\ClientIp;
use Level\LoginSecurity\Rest\RestController;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\TwoFactor\SetupLink;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Registers the "Login Security" menu page and loads its assets.
 */
class AdminPage {

	/**
	 * Page slug.
	 */
	public const SLUG = 'lvl-login-security';

	/**
	 * Capability required to view the page.
	 */
	private const CAPABILITY = 'manage_options';

	/**
	 * ID of the entry script module.
	 */
	private const ENTRY_MODULE = '@lvl-login-security/admin';

	/**
	 * Script modules: ID suffix => [file, dependency ID suffixes].
	 * Registered with versions so WordPress's import map busts caches on update.
	 */
	private const MODULES = array(
		'api-client'      => array( 'ApiClient.js', array() ),
		'formatter'       => array( 'Formatter.js', array() ),
		'toaster'         => array( 'Toaster.js', array() ),
		'confirm-dialog'  => array( 'ConfirmDialog.js', array() ),
		'tabs'            => array( 'Tabs.js', array() ),
		'stats-panel'     => array( 'StatsPanel.js', array() ),
		'settings-panel'  => array( 'SettingsPanel.js', array() ),
		'lockouts-panel'  => array( 'LockoutsPanel.js', array() ),
		'whitelist-panel' => array( 'WhitelistPanel.js', array() ),
		'admin'           => array(
			'admin.js',
			array( 'api-client', 'formatter', 'toaster', 'confirm-dialog', 'tabs', 'stats-panel', 'settings-panel', 'lockouts-panel', 'whitelist-panel' ),
		),
	);

	/**
	 * Hook suffix returned by add_menu_page().
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param Settings     $settings  Plugin settings.
	 * @param LockoutStats $stats     Dashboard figures.
	 * @param ClientIp     $client_ip Current client IP.
	 * @param SetupLink    $setup     Two-factor setup page.
	 * @param string       $url       Plugin base URL.
	 * @param string       $path      Plugin base path.
	 * @param string       $version   Plugin version (asset cache busting).
	 * @param string       $basename  Plugin basename (action links).
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly LockoutStats $stats,
		private readonly ClientIp $client_ip,
		private readonly SetupLink $setup,
		private readonly string $url,
		private readonly string $path,
		private readonly string $version,
		private readonly string $basename
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'script_module_data_' . self::ENTRY_MODULE, array( $this, 'module_data' ) );
		add_filter( 'plugin_action_links_' . $this->basename, array( $this, 'action_links' ) );
	}

	/**
	 * Add the top-level menu page.
	 */
	public function add_menu(): void {
		$this->hook_suffix = (string) add_menu_page(
			__( 'Level Login Security', 'lvl-login-security' ),
			__( 'Login Security', 'lvl-login-security' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-shield-alt',
			81
		);
	}

	/**
	 * Load CSS and JS on our page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'lvl-login-security-admin', $this->url . 'assets/css/admin.css', array(), $this->version );

		foreach ( self::MODULES as $id => [ $file, $deps ] ) {
			wp_register_script_module(
				'@lvl-login-security/' . $id,
				$this->url . 'assets/js/' . $file,
				array_map( static fn ( string $dep ): string => '@lvl-login-security/' . $dep, $deps ),
				$this->version
			);
		}

		wp_enqueue_script_module( self::ENTRY_MODULE );
	}

	/**
	 * Data passed to the entry module (printed as JSON by WordPress).
	 *
	 * @param array<string, mixed> $data Existing data.
	 * @return array<string, mixed>
	 */
	public function module_data( array $data ): array {
		return array_merge(
			$data,
			array(
				'restUrl' => esc_url_raw( rest_url( RestController::NAMESPACE . '/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => ( new Strings() )->all(),
			)
		);
	}

	/**
	 * Add a "Settings" link on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Existing links.
	 * @return array<int|string, string>
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
				esc_html__( 'Settings', 'lvl-login-security' )
			)
		);

		return $links;
	}

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'lvl-login-security' ) );
		}

		$settings       = $this->settings->all();
		$stats          = $this->stats->collect();
		$ip_sources     = $this->client_ip->detect_all();
		$duration       = $this->split_duration( $settings['lockout_duration'], array( 1440, 60 ) );
		$grace          = $this->split_duration( $settings['two_factor_grace_period'], array( 24 ) );
		$two_factor_url = $this->setup->url();

		require $this->path . 'templates/admin-page.php';
	}

	/**
	 * Express a duration in the largest whole unit, for number + unit fields.
	 *
	 * @param int   $amount Duration in the base unit (minutes or hours).
	 * @param int[] $units  Larger units, largest first, as multiples of the base unit.
	 * @return array{value: int, unit: int} Unit is the number of base units per unit.
	 */
	private function split_duration( int $amount, array $units ): array {
		foreach ( $units as $unit ) {
			if ( $amount > 0 && 0 === $amount % $unit ) {
				return array(
					'value' => intdiv( $amount, $unit ),
					'unit'  => $unit,
				);
			}
		}

		return array(
			'value' => $amount,
			'unit'  => 1,
		);
	}
}
