<?php
/**
 * Custom database tables.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Database;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Creates, upgrades and drops the plugin's tables, and knows their names.
 */
class Schema {

	/**
	 * Bump when the table definitions change; dbDelta() applies the difference.
	 */
	public const VERSION = '1.0.0';

	/**
	 * Option that records the installed schema version.
	 */
	public const VERSION_OPTION = 'lvl_login_security_db_version';

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb WordPress database object.
	 */
	public function __construct( private readonly \wpdb $wpdb ) {}

	/**
	 * Lockouts table name.
	 */
	public function lockouts_table(): string {
		return $this->wpdb->prefix . 'lvl_login_security_lockouts';
	}

	/**
	 * Failed attempts table name.
	 */
	public function attempts_table(): string {
		return $this->wpdb->prefix . 'lvl_login_security_attempts';
	}

	/**
	 * Whitelist table name.
	 */
	public function whitelist_table(): string {
		return $this->wpdb->prefix . 'lvl_login_security_whitelist';
	}

	/**
	 * Install or upgrade the tables when the stored version is out of date.
	 * Runs on every load so updates and network sites get their tables too.
	 */
	public function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) !== self::VERSION ) {
			$this->install();
		}
	}

	/**
	 * Create or update the tables.
	 */
	public function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $this->wpdb->get_charset_collate();

		/*
		 * dbDelta() is strict about formatting: one column per line and two
		 * spaces after PRIMARY KEY.
		 */
		dbDelta(
			"CREATE TABLE {$this->lockouts_table()} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ip varchar(64) NOT NULL,
				username varchar(191) NOT NULL DEFAULT '',
				reason varchar(32) NOT NULL DEFAULT '',
				attempts int(10) unsigned NOT NULL DEFAULT 0,
				is_permanent tinyint(1) unsigned NOT NULL DEFAULT 0,
				note varchar(255) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				expires_at datetime NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY ip (ip),
				KEY expires_at (expires_at),
				KEY is_permanent (is_permanent)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$this->attempts_table()} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ip varchar(64) NOT NULL,
				username varchar(191) NOT NULL DEFAULT '',
				attempted_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY ip_attempted_at (ip,attempted_at),
				KEY attempted_at (attempted_at)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$this->whitelist_table()} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ip_range varchar(64) NOT NULL,
				note varchar(255) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY ip_range (ip_range)
			) {$charset};"
		);

		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	/**
	 * Drop all tables and the version option. Used on uninstall only.
	 */
	public function drop(): void {
		foreach ( array( $this->lockouts_table(), $this->attempts_table(), $this->whitelist_table() ) as $table ) {
			// Table names come from $wpdb->prefix and constants, never user input.
			$this->wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		delete_option( self::VERSION_OPTION );
	}
}
