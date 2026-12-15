<?php
/**
 * Email code method.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor\Methods;

use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\TwoFactor\Crypto\KeyRing;
use Level\LoginSecurity\TwoFactor\UserState;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Emails a 6-digit code. Codes are stored hashed, expire after 10 minutes,
 * work once, and allow a limited number of guesses.
 */
class EmailMethod {

	/**
	 * Code lifetime in seconds.
	 */
	public const CODE_TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * Minimum seconds between sends.
	 */
	public const RESEND_INTERVAL = 30;

	/**
	 * Wrong guesses allowed per code.
	 */
	public const MAX_TRIES = 5;

	/**
	 * Constructor.
	 *
	 * @param UserState  $state  User meta.
	 * @param KeyRing    $keys   Hashing keys.
	 * @param Clock      $clock  Time source.
	 * @param CodeMailer $mailer Email sender.
	 */
	public function __construct(
		private readonly UserState $state,
		private readonly KeyRing $keys,
		private readonly Clock $clock,
		private readonly CodeMailer $mailer
	) {}

	/**
	 * Send a new code, replacing any previous one.
	 *
	 * @param int    $user_id User ID.
	 * @param string $email   Address to send to.
	 * @return bool False when throttled or the email couldn't be sent.
	 */
	public function send_code( int $user_id, string $email ): bool {
		$now      = $this->clock->now();
		$previous = $this->state->get( $user_id, UserState::EMAIL_CODE );

		if ( is_array( $previous ) && ( $previous['sent'] ?? 0 ) > $now - self::RESEND_INTERVAL ) {
			return false;
		}

		$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );

		$this->state->set(
			$user_id,
			UserState::EMAIL_CODE,
			array(
				'hash'    => $this->keys->hash( 'email-code', $user_id . '|' . $code ),
				'expires' => $now + self::CODE_TTL,
				'sent'    => $now,
				'tries'   => 0,
			)
		);

		return $this->mailer->send( $email, $code, intdiv( self::CODE_TTL, MINUTE_IN_SECONDS ) );
	}

	/**
	 * Check a code. A correct code is consumed; wrong guesses are counted.
	 *
	 * @param int    $user_id User ID.
	 * @param string $code    Code entered by the user.
	 */
	public function verify( int $user_id, string $code ): bool {
		$stored = $this->state->get( $user_id, UserState::EMAIL_CODE );

		if ( ! is_array( $stored ) || ( $stored['expires'] ?? 0 ) < $this->clock->now() || ( $stored['tries'] ?? 0 ) >= self::MAX_TRIES ) {
			return false;
		}

		$code = preg_replace( '/\s+/', '', $code ) ?? '';

		if ( hash_equals( (string) $stored['hash'], $this->keys->hash( 'email-code', $user_id . '|' . $code ) ) ) {
			$this->state->delete( $user_id, UserState::EMAIL_CODE );

			return true;
		}

		$stored['tries'] = ( $stored['tries'] ?? 0 ) + 1;
		$this->state->set( $user_id, UserState::EMAIL_CODE, $stored );

		return false;
	}

	/**
	 * Finish setup with the code that was emailed.
	 *
	 * @param int    $user_id User ID.
	 * @param string $code    Code entered by the user.
	 */
	public function confirm_setup( int $user_id, string $code ): bool {
		if ( ! $this->verify( $user_id, $code ) ) {
			return false;
		}

		$this->state->set( $user_id, UserState::METHOD, 'email' );

		return true;
	}
}
