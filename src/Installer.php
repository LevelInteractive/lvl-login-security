<?php
/**
 * Activation, deactivation and uninstall.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity;

use Level\LoginSecurity\Cron\Cleanup;
use Level\LoginSecurity\Database\Schema;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Settings\SettingsSanitizer;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Plugin lifecycle tasks.
 */
class Installer {

	/**
	 * Constructor.
	 *
	 * @param Schema $schema Database tables.
	 */
	public function __construct( private readonly Schema $schema ) {}

	/**
	 * On activation: create tables and default settings.
	 *
	 * On multisite, other sites get their tables the first time the plugin
	 * loads there (see Schema::maybe_upgrade()).
	 */
	public function activate(): void {
		$this->schema->install();
		( new Settings( new SettingsSanitizer() ) )->install_defaults();
	}

	/**
	 * On deactivation: stop the cleanup job. Data is kept.
	 */
	public function deactivate(): void {
		wp_clear_scheduled_hook( Cleanup::HOOK );
	}

	/**
	 * On uninstall: remove all plugin data for the current site.
	 */
	public function uninstall(): void {
		$this->schema->drop();
		delete_option( Settings::OPTION );
		wp_clear_scheduled_hook( Cleanup::HOOK );
	}
}
