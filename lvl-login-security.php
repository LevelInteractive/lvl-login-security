<?php
/**
 * Plugin Name:       Level Login Security
 * Plugin URI:        https://level.agency
 * Description:       Stops brute force login attempts. Locks out IPs after repeated failed logins or unknown usernames, supports permanent blocks, and never locks out whitelisted IPs.
 * Version:           1.1.1
 * Requires at least: 6.9
 * Requires PHP:      8.3
 * Author:            Mike Hennessie
 * Author URI:        https://level.agency
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       lvl-login-security
 * Domain Path:       /languages
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

define( 'LVL_LOGIN_SECURITY_VERSION', '1.1.1' );
define( 'LVL_LOGIN_SECURITY_FILE', __FILE__ );
define( 'LVL_LOGIN_SECURITY_PATH', plugin_dir_path( __FILE__ ) );
define( 'LVL_LOGIN_SECURITY_URL', plugin_dir_url( __FILE__ ) );
define( 'LVL_LOGIN_SECURITY_BASENAME', plugin_basename( __FILE__ ) );

require_once __DIR__ . '/autoload.php';

register_activation_hook(
	__FILE__,
	static function (): void {
		( new Installer( new Database\Schema( $GLOBALS['wpdb'] ) ) )->activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		( new Installer( new Database\Schema( $GLOBALS['wpdb'] ) ) )->deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		( new Plugin() )->register();
	}
);
