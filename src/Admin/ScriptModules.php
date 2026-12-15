<?php
/**
 * Registers the plugin's script modules.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Admin;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Modules get bare IDs ("@lvl-login-security/<name>") and the plugin version, so
 * WordPress's import map adds version query strings and busts caches on update.
 */
class ScriptModules {

	/**
	 * Module ID prefix.
	 */
	public const PREFIX = '@lvl-login-security/';

	/**
	 * Constructor.
	 *
	 * @param string $url     Plugin base URL.
	 * @param string $version Plugin version.
	 */
	public function __construct(
		private readonly string $url,
		private readonly string $version
	) {}

	/**
	 * Register modules and enqueue the entry module.
	 *
	 * @param string                                       $entry   Entry module name.
	 * @param array<string, array{0: string, 1: string[]}> $modules Name => [path under assets/, dependency names].
	 */
	public function enqueue( string $entry, array $modules ): void {
		foreach ( $modules as $name => [ $file, $deps ] ) {
			wp_register_script_module(
				self::PREFIX . $name,
				$this->url . 'assets/' . $file,
				array_map( static fn ( string $dep ): string => self::PREFIX . $dep, $deps ),
				$this->version
			);
		}

		wp_enqueue_script_module( self::PREFIX . $entry );
	}
}
