<?php
/**
 * Describes changes to the plugin's settings for the activity log.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\ActivityLog;

use Level\LoginSecurity\Settings\SettingsSanitizer;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * One event per changed setting. Turning off the two-factor requirement or
 * turning XML-RPC back on gets its own critical event instead.
 */
class SettingsChanges {

	/**
	 * Events for a settings update.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $new_value New option value.
	 * @return array<int, array{0: int, 1: array<string, string>}> [event ID, data] pairs.
	 */
	public function events( $old_value, $new_value ): array {
		$old    = is_array( $old_value ) ? $old_value : array();
		$new    = is_array( $new_value ) ? $new_value : array();
		$events = array();

		foreach ( SettingsSanitizer::DEFAULTS as $key => $default ) {
			$before = $old[ $key ] ?? $default;
			$after  = $new[ $key ] ?? $default;

			if ( $before === $after ) {
				continue;
			}

			if ( 'two_factor_required' === $key && true === $before && false === $after ) {
				$events[] = array( Events::TWO_FACTOR_REQUIRED_OFF, array() );
				continue;
			}

			if ( 'disable_xmlrpc' === $key && true === $before && false === $after ) {
				$events[] = array( Events::XMLRPC_TURNED_ON, array() );
				continue;
			}

			$events[] = array(
				Events::SETTING_CHANGED,
				array(
					'Setting'  => $this->label( $key ),
					'OldValue' => $this->format( $key, $before ),
					'NewValue' => $this->format( $key, $after ),
				),
			);
		}

		return $events;
	}

	/**
	 * Setting name as shown on the settings screen.
	 *
	 * @param string $key Setting key.
	 */
	private function label( string $key ): string {
		$labels = array(
			'max_attempts'               => __( 'Failed attempts before lockout', 'lvl-login-security' ),
			'attempt_window'             => __( 'Attempt window', 'lvl-login-security' ),
			'lockout_duration'           => __( 'Lockout duration', 'lvl-login-security' ),
			'block_unknown_users'        => __( 'Lock out unknown usernames immediately', 'lvl-login-security' ),
			'ip_source'                  => __( 'IP address source', 'lvl-login-security' ),
			'disable_xmlrpc'             => __( 'Disable XML-RPC', 'lvl-login-security' ),
			'disable_rest_users'         => __( 'Disable user REST endpoints', 'lvl-login-security' ),
			'two_factor_required'        => __( 'Require two-factor for editors and above', 'lvl-login-security' ),
			'two_factor_totp'            => __( 'Two-factor method: authenticator app', 'lvl-login-security' ),
			'two_factor_email'           => __( 'Two-factor method: email', 'lvl-login-security' ),
			'two_factor_backup_codes'    => __( 'Two-factor backup codes', 'lvl-login-security' ),
			'two_factor_grace_period'    => __( 'Two-factor grace period', 'lvl-login-security' ),
			'two_factor_after_grace'     => __( 'When the grace period ends', 'lvl-login-security' ),
			'two_factor_remember_device' => __( 'Offer "Remember this device"', 'lvl-login-security' ),
			'two_factor_remember_days'   => __( 'Remember devices for', 'lvl-login-security' ),
		);

		return $labels[ $key ] ?? $key;
	}

	/**
	 * Readable value.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value.
	 */
	private function format( string $key, $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? __( 'On', 'lvl-login-security' ) : __( 'Off', 'lvl-login-security' );
		}

		return match ( $key ) {
			'attempt_window', 'lockout_duration' => $this->duration( (int) $value, 1 ),
			'two_factor_grace_period'            => $this->duration( (int) $value, 60 ),
			'two_factor_remember_days'           => $this->duration( (int) $value, 1440 ),
			'two_factor_after_grace'             => SettingsSanitizer::AFTER_GRACE_BLOCK_LOGIN === $value
				? __( 'Block login', 'lvl-login-security' )
				: __( 'Block dashboard', 'lvl-login-security' ),
			default                              => (string) $value,
		};
	}

	/**
	 * A duration in the largest whole unit.
	 *
	 * @param int $amount     Amount in the setting's own unit.
	 * @param int $per_minute Minutes per unit of the setting (1 = minutes, 60 = hours, 1440 = days).
	 */
	private function duration( int $amount, int $per_minute ): string {
		$minutes = $amount * $per_minute;

		if ( $minutes > 0 && 0 === $minutes % 1440 ) {
			$days = intdiv( $minutes, 1440 );

			/* translators: %d: number of days. */
			return sprintf( _n( '%d day', '%d days', $days, 'lvl-login-security' ), $days );
		}

		if ( $minutes > 0 && 0 === $minutes % 60 ) {
			$hours = intdiv( $minutes, 60 );

			/* translators: %d: number of hours. */
			return sprintf( _n( '%d hour', '%d hours', $hours, 'lvl-login-security' ), $hours );
		}

		/* translators: %d: number of minutes. */
		return sprintf( _n( '%d minute', '%d minutes', $minutes, 'lvl-login-security' ), $minutes );
	}
}
