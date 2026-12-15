<?php
/**
 * The pending second step of a login.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\TwoFactor\Crypto\KeyRing;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * After a correct password, the browser gets a short-lived HttpOnly cookie
 * ("user_id|token") and the user's meta stores a hash of the token along with
 * the login details (remember me, where to go next). Nothing sensitive goes in
 * the URL. The code form also carries a token derived from the cookie, so
 * another site can't submit it on the user's behalf.
 */
class ChallengeStore {

	/**
	 * Cookie name.
	 */
	private const COOKIE = 'lvl_ls_2fa_challenge';

	/**
	 * How long the user has to enter a code.
	 */
	public const TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * The current challenge cookie value, once read or created in this request.
	 *
	 * @var string|null
	 */
	private ?string $cookie_value = null;

	/**
	 * Constructor.
	 *
	 * @param UserState $state User meta.
	 * @param KeyRing   $keys  Hashing keys.
	 * @param Clock     $clock Time source.
	 */
	public function __construct(
		private readonly UserState $state,
		private readonly KeyRing $keys,
		private readonly Clock $clock
	) {}

	/**
	 * Start a challenge for a user, replacing any previous one.
	 *
	 * @param \WP_User $user        User who passed the password step.
	 * @param bool     $remember    Whether "Remember me" was ticked.
	 * @param string   $redirect_to Where to go after login.
	 * @param bool     $interim     Whether this is the in-dashboard re-login modal.
	 */
	public function create( \WP_User $user, bool $remember, string $redirect_to, bool $interim ): void {
		$token   = bin2hex( random_bytes( 32 ) );
		$expires = $this->clock->now() + self::TTL;

		$this->state->set(
			$user->ID,
			UserState::CHALLENGE,
			array(
				'hash'        => $this->keys->hash( 'challenge', $user->ID . '|' . $token ),
				'expires'     => $expires,
				'remember'    => $remember,
				'redirect_to' => $redirect_to,
				'interim'     => $interim,
				'tries'       => 0,
			)
		);

		$this->cookie_value = $user->ID . '|' . $token;
		$this->set_cookie( $this->cookie_value, $expires );
	}

	/**
	 * The challenge for this browser, if it is valid.
	 *
	 * @return array{user: \WP_User, remember: bool, redirect_to: string, interim: bool, tries: int}|null
	 */
	public function current(): ?array {
		$value = $this->cookie_value ?? ( isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '' );
		$parts = explode( '|', $value );

		if ( 2 !== count( $parts ) ) {
			return null;
		}

		$user = get_userdata( (int) $parts[0] );
		$data = $user ? $this->state->get( $user->ID, UserState::CHALLENGE ) : null;

		if (
			! $user
			|| ! is_array( $data )
			|| (int) ( $data['expires'] ?? 0 ) < $this->clock->now()
			|| ! hash_equals( (string) ( $data['hash'] ?? '' ), $this->keys->hash( 'challenge', $user->ID . '|' . $parts[1] ) )
		) {
			return null;
		}

		$this->cookie_value = $value;

		return array(
			'user'        => $user,
			'remember'    => (bool) ( $data['remember'] ?? false ),
			'redirect_to' => (string) ( $data['redirect_to'] ?? '' ),
			'interim'     => (bool) ( $data['interim'] ?? false ),
			'tries'       => (int) ( $data['tries'] ?? 0 ),
		);
	}

	/**
	 * Count a wrong code.
	 *
	 * @param int $user_id User ID.
	 * @return int Wrong codes so far.
	 */
	public function record_failure( int $user_id ): int {
		$data = $this->state->get( $user_id, UserState::CHALLENGE );

		if ( ! is_array( $data ) ) {
			return PHP_INT_MAX;
		}

		$data['tries'] = (int) ( $data['tries'] ?? 0 ) + 1;
		$this->state->set( $user_id, UserState::CHALLENGE, $data );

		return $data['tries'];
	}

	/**
	 * End the challenge.
	 *
	 * @param int $user_id User ID.
	 */
	public function clear( int $user_id ): void {
		$this->state->delete( $user_id, UserState::CHALLENGE );
		$this->cookie_value = null;
		$this->set_cookie( '', $this->clock->now() - YEAR_IN_SECONDS );
	}

	/**
	 * Anti-forgery token for the code form, derived from the challenge cookie.
	 */
	public function form_token(): string {
		return $this->keys->hash( 'challenge-form', (string) $this->cookie_value );
	}

	/**
	 * Check the form's anti-forgery token.
	 *
	 * @param string $token Submitted token.
	 */
	public function verify_form_token( string $token ): bool {
		return null !== $this->cookie_value && hash_equals( $this->form_token(), $token );
	}

	/**
	 * Send the challenge cookie.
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
				'path'     => SITECOOKIEPATH,
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
