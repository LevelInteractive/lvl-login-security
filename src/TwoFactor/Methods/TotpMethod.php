<?php
/**
 * Authenticator app method.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor\Methods;

use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\TwoFactor\Crypto\SecretBox;
use Level\LoginSecurity\TwoFactor\Totp\Totp;
use Level\LoginSecurity\TwoFactor\UserState;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Setup and verification of authenticator app codes. Secrets are stored encrypted.
 */
class TotpMethod {

	/**
	 * How long an unconfirmed setup stays valid.
	 */
	private const PENDING_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param UserState $state  User meta.
	 * @param Totp      $totp   Algorithm.
	 * @param SecretBox $box    Encryption.
	 * @param Clock     $clock  Time source.
	 * @param string    $issuer Name shown in the authenticator app (the site name).
	 */
	public function __construct(
		private readonly UserState $state,
		private readonly Totp $totp,
		private readonly SecretBox $box,
		private readonly Clock $clock,
		private readonly string $issuer
	) {}

	/**
	 * Whether the user has an authenticator secret stored.
	 *
	 * Deliberately doesn't require the secret to decrypt: after the key changes
	 * the user must still be challenged (and can use a backup code, or be reset
	 * by an administrator), never let in with only a password.
	 *
	 * @param int $user_id User ID.
	 */
	public function is_configured( int $user_id ): bool {
		$stored = $this->state->get( $user_id, UserState::TOTP_SECRET );

		return is_string( $stored ) && '' !== $stored;
	}

	/**
	 * Whether the stored secret can be decrypted with the current key.
	 *
	 * @param int $user_id User ID.
	 */
	public function is_readable( int $user_id ): bool {
		return null !== $this->secret( $user_id );
	}

	/**
	 * Start setup: create a new secret, kept pending until confirmed with a code.
	 *
	 * @param int    $user_id User ID.
	 * @param string $account Label shown in the app (usually the email address).
	 * @return array{secret: string, uri: string}
	 */
	public function begin_setup( int $user_id, string $account ): array {
		$secret = $this->totp->generate_secret();

		$this->state->set(
			$user_id,
			UserState::PENDING_TOTP,
			array(
				'secret'  => $this->box->encrypt( $secret ),
				'expires' => $this->clock->now() + self::PENDING_TTL,
			)
		);

		return array(
			'secret' => $secret,
			'uri'    => $this->totp->uri( $secret, $account, $this->issuer ),
		);
	}

	/**
	 * Finish setup by checking a code from the app. On success the new secret
	 * replaces any previous one and the method becomes active.
	 *
	 * @param int    $user_id User ID.
	 * @param string $code    Code from the app.
	 */
	public function confirm_setup( int $user_id, string $code ): bool {
		$pending = $this->state->get( $user_id, UserState::PENDING_TOTP );
		$now     = $this->clock->now();

		if ( ! is_array( $pending ) || ( $pending['expires'] ?? 0 ) < $now ) {
			return false;
		}

		$secret = $this->box->decrypt( (string) ( $pending['secret'] ?? '' ) );
		$step   = null === $secret ? null : $this->totp->verify( $secret, $code, $now );

		if ( null === $step ) {
			return false;
		}

		$this->state->set( $user_id, UserState::TOTP_SECRET, $pending['secret'] );
		$this->state->set( $user_id, UserState::TOTP_LAST_STEP, $step );
		$this->state->set( $user_id, UserState::METHOD, 'totp' );
		$this->state->delete( $user_id, UserState::PENDING_TOTP );

		return true;
	}

	/**
	 * Check a login code. Each code works once.
	 *
	 * @param int    $user_id User ID.
	 * @param string $code    Code from the app.
	 */
	public function verify( int $user_id, string $code ): bool {
		$secret = $this->secret( $user_id );

		if ( null === $secret ) {
			return false;
		}

		$last = (int) $this->state->get( $user_id, UserState::TOTP_LAST_STEP, -1 );
		$step = $this->totp->verify( $secret, $code, $this->clock->now(), $last );

		if ( null === $step ) {
			return false;
		}

		$this->state->set( $user_id, UserState::TOTP_LAST_STEP, $step );

		return true;
	}

	/**
	 * Remove the user's authenticator secret.
	 *
	 * @param int $user_id User ID.
	 */
	public function remove( int $user_id ): void {
		$this->state->delete( $user_id, UserState::TOTP_SECRET );
		$this->state->delete( $user_id, UserState::TOTP_LAST_STEP );
		$this->state->delete( $user_id, UserState::PENDING_TOTP );
	}

	/**
	 * The decrypted secret, or null.
	 *
	 * @param int $user_id User ID.
	 */
	private function secret( int $user_id ): ?string {
		$stored = $this->state->get( $user_id, UserState::TOTP_SECRET );

		return is_string( $stored ) ? $this->box->decrypt( $stored ) : null;
	}
}
