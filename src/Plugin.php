<?php
/**
 * Composition root.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity;

use Level\LoginSecurity\Admin\AdminPage;
use Level\LoginSecurity\Auth\LockoutMessage;
use Level\LoginSecurity\Auth\LockoutScreen;
use Level\LoginSecurity\Auth\LoginGuard;
use Level\LoginSecurity\Auth\XmlRpcBlocker;
use Level\LoginSecurity\Cron\Cleanup;
use Level\LoginSecurity\Database\Schema;
use Level\LoginSecurity\Lockout\AttemptRepository;
use Level\LoginSecurity\Lockout\LockoutRepository;
use Level\LoginSecurity\Lockout\LockoutService;
use Level\LoginSecurity\Lockout\LockoutStats;
use Level\LoginSecurity\Network\ClientIp;
use Level\LoginSecurity\Network\IpMatcher;
use Level\LoginSecurity\Network\IpResolver;
use Level\LoginSecurity\Rest\LockoutsController;
use Level\LoginSecurity\Rest\SettingsController;
use Level\LoginSecurity\Rest\StatsController;
use Level\LoginSecurity\Rest\WhitelistController;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Settings\SettingsSanitizer;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\Update\Updater;
use Level\LoginSecurity\Whitelist\WhitelistRepository;
use Level\LoginSecurity\Whitelist\WhitelistService;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Builds the object graph and registers each component's hooks.
 */
class Plugin {

	/**
	 * Wire everything up. Called once on plugins_loaded.
	 */
	public function register(): void {
		global $wpdb;

		load_plugin_textdomain( 'lvl-login-security', false, dirname( LVL_LOGIN_SECURITY_BASENAME ) . '/languages' );

		$schema = new Schema( $wpdb );
		$schema->maybe_upgrade();

		$clock     = new Clock();
		$matcher   = new IpMatcher();
		$settings  = new Settings( new SettingsSanitizer() );
		$client_ip = new ClientIp( new IpResolver( $matcher, $_SERVER ), $settings );

		$lockouts  = new LockoutRepository( $wpdb, $schema, $clock );
		$attempts  = new AttemptRepository( $wpdb, $schema, $clock );
		$whitelist = new WhitelistService(
			new WhitelistRepository( $wpdb, $schema, $clock ),
			$lockouts,
			$attempts,
			$matcher,
			$clock
		);
		$service   = new LockoutService( $settings, $lockouts, $attempts, $whitelist, $matcher, $clock );
		$stats     = new LockoutStats( $lockouts, $whitelist, $client_ip, $clock );
		$message   = new LockoutMessage();

		$components = array(
			new LoginGuard( $service, $client_ip, $message ),
			new LockoutScreen( $service, $client_ip, $message ),
			new XmlRpcBlocker( $settings ),
			new Cleanup( $lockouts, $attempts, $clock ),
			new SettingsController( $settings ),
			new LockoutsController( $service, $lockouts, $client_ip, $clock ),
			new WhitelistController( $whitelist ),
			new StatsController( $stats ),
			new Updater( LVL_LOGIN_SECURITY_FILE, LVL_LOGIN_SECURITY_VERSION ),
		);

		if ( is_admin() ) {
			$components[] = new AdminPage(
				$settings,
				$stats,
				$client_ip,
				LVL_LOGIN_SECURITY_URL,
				LVL_LOGIN_SECURITY_PATH,
				LVL_LOGIN_SECURITY_VERSION,
				LVL_LOGIN_SECURITY_BASENAME
			);
		}

		foreach ( $components as $component ) {
			$component->register();
		}
	}
}
