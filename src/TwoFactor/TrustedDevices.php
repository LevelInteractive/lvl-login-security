<?php
/**
 * "Remember this device".
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\TwoFactor\Crypto\KeyRing;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * A remembered browser gets an HttpOnly cookie holding a random token; the user's
 * meta keeps only a keyed hash of it, with an expiry. Turning the setting off
 * stops remembered devices from being honoured straight away.
 */
class TrustedDevices {

	/**
	 * Cookie name.
	 */
	public const COOKIE = 'lvl_ls_2fa_device';

	/**
	 * Most devices remembered per user; the oldest is dropped beyond this.
	 */
	private const MAX_DEVICES = 10;

	/**
	 * Constructor.
	 *
	 * @param UserState $state    User meta.
	 * @param KeyRing   $keys     Hashing keys.
	 * @param Settings  $settings Plugin settings.
	 * @param Clock     $clock    Time source.
	 */
	public function __construct(
		private readonly UserState $state,
		private readonly KeyRing $keys,
		private readonly Settings $settings,
		private readonly Clock $clock
	) {}

	/**
	 * Whether "remember this device" is offered.
	 */
	public function is_enabled(): bool {
		return $this->settings->two_factor_remember_seconds() > 0;
	}

	/**
	 * Days a device is remembered for.
	 */
	public function days(): int {
		return intdiv( $this->settings->two_factor_remember_seconds(), DAY_IN_SECONDS );
	}

	/**
	 * Remember the current browser for a user.
	 *
	 * @param \WP_User $user User.
	 */
	public function remember( \WP_User $user ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$now     = $this->clock->now();
		$expires = $now + $this->settings->two_factor_remember_seconds();
		$id      = bin2hex( random_bytes( 8 ) );
		$token   = bin2hex( random_bytes( 32 ) );
		$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		$devices        = $this->devices( $user->ID );
		$devices[ $id ] = array(
			'hash'    => $this->keys->hash( 'device', $user->ID . '|' . $id . '|' . $token ),
			'expires' => $expires,
			'created' => $now,
			'agent'   => substr( $agent, 0, 190 ),
		);

		uasort( $devices, static fn ( array $a, array $b ): int => $b['created'] <=> $a['created'] );
		$this->state->set( $user->ID, UserState::DEVICES, array_slice( $devices, 0, self::MAX_DEVICES, true ) );

		$this->set_cookie( $user->ID . '|' . $id . '|' . $token, $expires );
	}

	/**
	 * Whether the current browser is a remembered device for this user.
	 *
	 * @param \WP_User $user User.
	 */
	public function is_trusted( \WP_User $user ): bool {
		if ( ! $this->is_enabled() || empty( $_COOKIE[ self::COOKIE ] ) ) {
			return false;
		}

		$parts = explode( '|', sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );

		if ( 3 !== count( $parts ) || (int) $parts[0] !== $user->ID ) {
			return false;
		}

		[ , $id, $token ] = $parts;
		$device           = $this->devices( $user->ID )[ $id ] ?? null;

		return null !== $device
			&& hash_equals( (string) $device['hash'], $this->keys->hash( 'device', $user->ID . '|' . $id . '|' . $token ) );
	}

	/**
	 * Number of remembered devices.
	 *
	 * @param int $user_id User ID.
	 */
	public function count( int $user_id ): int {
		return count( $this->devices( $user_id ) );
	}

	/**
	 * Forget every remembered device for a user.
	 *
	 * @param int $user_id User ID.
	 */
	public function forget_all( int $user_id ): void {
		$this->state->delete( $user_id, UserState::DEVICES );

		if ( ! empty( $_COOKIE[ self::COOKIE ] ) && get_current_user_id() === $user_id ) {
			$this->set_cookie( '', $this->clock->now() - YEAR_IN_SECONDS );
		}
	}

	/**
	 * Unexpired devices.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, array{hash: string, expires: int, created: int, agent: string}>
	 */
	private function devices( int $user_id ): array {
		$devices = $this->state->get( $user_id, UserState::DEVICES, array() );
		$now     = $this->clock->now();

		return is_array( $devices )
			? array_filter( $devices, static fn ( $device ): bool => is_array( $device ) && (int) ( $device['expires'] ?? 0 ) > $now )
			: array();
	}

	/**
	 * Send the device cookie.
	 *
	 * @param string $value   Cookie value.
	 * @param int    $expires Expiry timestamp.
	 */
	private function set_cookie( string $value, int $expires ): void {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH,
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
