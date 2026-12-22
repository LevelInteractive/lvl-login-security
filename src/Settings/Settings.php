<?php
/**
 * Plugin settings stored in a single option.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Settings;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Reads and writes the lvl_login_security_settings option.
 */
class Settings {

	/**
	 * Option name.
	 */
	public const OPTION = 'lvl_login_security_settings';

	/**
	 * Per-request cache of the sanitized settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Constructor.
	 *
	 * @param SettingsSanitizer $sanitizer Settings sanitizer.
	 */
	public function __construct( private readonly SettingsSanitizer $sanitizer ) {}

	/**
	 * All settings, with defaults applied.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = $this->sanitizer->sanitize( array(), is_array( $stored ) ? $stored : array() );
		}

		return $this->cache;
	}

	/**
	 * Maximum failed attempts before a lockout.
	 */
	public function max_attempts(): int {
		return $this->all()['max_attempts'];
	}

	/**
	 * Window, in minutes, in which failed attempts are counted.
	 */
	public function attempt_window(): int {
		return $this->all()['attempt_window'];
	}

	/**
	 * Lockout duration in minutes.
	 */
	public function lockout_duration(): int {
		return $this->all()['lockout_duration'];
	}

	/**
	 * Whether a login with a username that doesn't exist locks the IP immediately.
	 */
	public function block_unknown_users(): bool {
		return $this->all()['block_unknown_users'];
	}

	/**
	 * The $_SERVER key used to read the client IP.
	 */
	public function ip_source(): string {
		return $this->all()['ip_source'];
	}

	/**
	 * Whether XML-RPC is turned off.
	 */
	public function disable_xmlrpc(): bool {
		return $this->all()['disable_xmlrpc'];
	}

	/**
	 * Whether the REST API's user endpoints are limited to users who can edit posts.
	 */
	public function disable_rest_users(): bool {
		return $this->all()['disable_rest_users'];
	}

	/**
	 * Whether two-factor authentication is required for editors and above.
	 */
	public function two_factor_required(): bool {
		return $this->all()['two_factor_required'];
	}

	/**
	 * Whether a two-factor method is enabled.
	 *
	 * @param string $method "totp", "email" or "backup_codes".
	 */
	public function two_factor_method_enabled( string $method ): bool {
		return (bool) ( $this->all()[ 'two_factor_' . $method ] ?? false );
	}

	/**
	 * Grace period in seconds (0 = none).
	 */
	public function two_factor_grace_seconds(): int {
		return $this->all()['two_factor_grace_period'] * HOUR_IN_SECONDS;
	}

	/**
	 * What happens to users who haven't set up 2FA when the grace period ends.
	 *
	 * @return string One of the SettingsSanitizer::AFTER_GRACE_* constants.
	 */
	public function two_factor_after_grace(): string {
		return $this->all()['two_factor_after_grace'];
	}

	/**
	 * How long "remember this device" lasts, in seconds (0 when the option is off).
	 */
	public function two_factor_remember_seconds(): int {
		return $this->all()['two_factor_remember_device']
			? $this->all()['two_factor_remember_days'] * DAY_IN_SECONDS
			: 0;
	}

	/**
	 * Sanitize and save settings. Partial input keeps the other values.
	 *
	 * @param array<string, mixed> $input Submitted values.
	 * @return array<string, mixed> The saved settings.
	 */
	public function update( array $input ): array {
		$clean = $this->sanitizer->sanitize( $input, $this->all() );

		update_option( self::OPTION, $clean, false );
		$this->cache = $clean;

		return $clean;
	}

	/**
	 * Store defaults if no settings exist yet.
	 */
	public function install_defaults(): void {
		add_option( self::OPTION, SettingsSanitizer::DEFAULTS, '', false );
	}
}
