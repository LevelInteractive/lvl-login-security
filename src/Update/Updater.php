<?php
/**
 * Self-hosted updates from the Level package API.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Update;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Checks WordPress.level-cdn.com for new releases and feeds them to the WordPress updater.
 *
 * Same API contract as the updater used by Level's other plugins (e.g. Schema Foundry).
 */
class Updater {

	/**
	 * Package API base URL.
	 */
	private const BASE_URI = 'https://wordpress.level-cdn.com/api/packages';

	/**
	 * Remote data, cached for the request.
	 *
	 * @var array<string, mixed>|false|null
	 */
	private array|false|null $remote_data = null;

	/**
	 * Plugin slug (directory name).
	 *
	 * @var string
	 */
	private readonly string $slug;

	/**
	 * Constructor.
	 *
	 * @param string $file    Main plugin file.
	 * @param string $version Installed version.
	 */
	public function __construct(
		private readonly string $file,
		private readonly string $version
	) {
		$this->slug = basename( dirname( $file ) );
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'package_info' ), 20, 3 );
		add_filter( 'upgrader_pre_install', array( $this, 'pre_install' ), 10, 2 );
	}

	/**
	 * Add our release to the update transient when it is newer.
	 *
	 * @param mixed $transient Update transient.
	 * @return mixed
	 */
	public function check_for_update( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$identifier = plugin_basename( $this->file );

		if ( ! isset( $transient->checked[ $identifier ] ) ) {
			return $transient;
		}

		$release        = $this->latest_release();
		$remote_version = is_array( $release ) ? ( $release['version'] ?? '' ) : '';

		if ( '' === $remote_version || ! version_compare( $this->version, $remote_version, '<' ) ) {
			return $transient;
		}

		$transient->response[ $identifier ] = (object) array(
			'slug'        => $this->slug,
			'plugin'      => $identifier,
			'new_version' => $remote_version,
			'package'     => $release['download_url'] ?? '',
			'url'         => $release['html_url'] ?? '',
		);

		return $transient;
	}

	/**
	 * Block updates over a git checkout so local work isn't overwritten.
	 *
	 * @param bool|\WP_Error       $response Installation response.
	 * @param array<string, mixed> $args     Extra arguments.
	 * @return bool|\WP_Error
	 */
	public function pre_install( $response, $args ) {
		$plugin = is_array( $args ) ? (string) ( $args['plugin'] ?? '' ) : '';

		if ( ! str_starts_with( $plugin, $this->slug . '/' ) ) {
			return $response;
		}

		if ( is_dir( dirname( $this->file ) . '/.git' ) ) {
			return new \WP_Error(
				'git_present',
				/* translators: %s: plugin slug. */
				sprintf( __( 'Update blocked: %s contains a .git directory.', 'lvl-login-security' ), $this->slug )
			);
		}

		return $response;
	}

	/**
	 * Provide the "View details" modal content.
	 *
	 * @param mixed  $result Default result.
	 * @param string $action API action.
	 * @param object $args   Request arguments.
	 * @return mixed
	 */
	public function package_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || $args->slug !== $this->slug ) {
			return $result;
		}

		$data = $this->remote_data();

		if ( false === $data ) {
			return $result;
		}

		$package = $data['package'] ?? array();
		$release = $data['releases'][0] ?? array();

		return (object) array(
			'name'           => $package['name'] ?? $this->slug,
			'slug'           => $this->slug,
			'version'        => $release['version'] ?? $this->version,
			'author'         => $release['author']['login'] ?? '',
			'author_profile' => $release['author']['url'] ?? '',
			'homepage'       => $release['html_url'] ?? '',
			'download_link'  => $release['download_url'] ?? '',
			'trunk'          => $release['download_url'] ?? '',
			'last_updated'   => $release['published_at'] ?? '',
			'sections'       => array(
				'description' => esc_html( $package['name'] ?? '' ),
				'changelog'   => $this->format_changelog( $data['releases'] ?? array() ),
			),
		);
	}

	/**
	 * The newest release, if the API returned one.
	 *
	 * @return array<string, mixed>|null
	 */
	private function latest_release(): ?array {
		$data = $this->remote_data();

		return false !== $data && isset( $data['releases'][0] ) && is_array( $data['releases'][0] )
			? $data['releases'][0]
			: null;
	}

	/**
	 * Fetch and cache package data.
	 *
	 * @return array<string, mixed>|false
	 */
	private function remote_data(): array|false {
		if ( null !== $this->remote_data ) {
			return $this->remote_data;
		}

		$response = wp_remote_get(
			self::BASE_URI . '/' . rawurlencode( $this->slug ) . '?action=version_check',
			array(
				'timeout' => 10,
				'headers' => $this->headers(),
			)
		);

		$this->remote_data = false;

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_array( $data ) ) {
			$this->remote_data = $data;
		}

		return $this->remote_data;
	}

	/**
	 * Request headers expected by the package API.
	 *
	 * @return array<string, string>
	 */
	private function headers(): array {
		global $wpdb;

		return array(
			'Accept'               => 'application/json',
			'User-Agent'           => 'Lvl/WordPress/Updater',
			'X-WordPress-Version'  => (string) get_bloginfo( 'version' ),
			'X-PHP-Version'        => PHP_VERSION,
			'X-MySQL-Version'      => (string) $wpdb->db_version(),
			'X-WordPress-Hostname' => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'X-Server-Software'    => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '?',
		);
	}

	/**
	 * Build the changelog HTML from release notes.
	 *
	 * @param array<int, array<string, mixed>> $releases Releases, newest first.
	 */
	private function format_changelog( array $releases ): string {
		$changelog = array();

		foreach ( $releases as $release ) {
			if ( empty( $release['notes']['html'] ) ) {
				continue;
			}

			$changelog[] = '<h3>' . esc_html( (string) ( $release['tag_name'] ?? '' ) ) . '</h3>' . wp_kses_post( (string) $release['notes']['html'] );
		}

		return implode( '', $changelog );
	}
}
