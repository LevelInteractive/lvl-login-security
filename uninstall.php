<?php
/**
 * Fired when the plugin is deleted: removes all plugin data.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity;

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/autoload.php';

$lvl_login_security_sites = is_multisite()
	? get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	)
	: array( get_current_blog_id() );

foreach ( $lvl_login_security_sites as $lvl_login_security_site_id ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $lvl_login_security_site_id );
	}

	( new Installer( new Database\Schema( $GLOBALS['wpdb'] ) ) )->uninstall();

	if ( is_multisite() ) {
		restore_current_blog();
	}
}

( new Installer( new Database\Schema( $GLOBALS['wpdb'] ) ) )->uninstall_user_data();
