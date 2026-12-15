<?php
/**
 * Time-based one-time passwords (RFC 6238).
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor\Totp;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * The algorithm every authenticator app implements: HMAC-SHA1, 6 digits, 30-second steps.
 */
class Totp {

	/**
	 * Code length.
	 */
	public const DIGITS = 6;

	/**
	 * Seconds per time step.
	 */
	public const PERIOD = 30;

	/**
	 * Steps of clock drift accepted either side of now.
	 */
	public const WINDOW = 1;

	/**
	 * Constructor.
	 *
	 * @param Base32 $base32 Encoder.
	 */
	public function __construct( private readonly Base32 $base32 = new Base32() ) {}

	/**
	 * A new random secret (160 bits, base32).
	 */
	public function generate_secret(): string {
		return $this->base32->encode( random_bytes( 20 ) );
	}

	/**
	 * The time step for a Unix timestamp.
	 *
	 * @param int $timestamp Unix timestamp.
	 */
	public function step( int $timestamp ): int {
		return intdiv( $timestamp, self::PERIOD );
	}

	/**
	 * The code for a secret at a time step.
	 *
	 * @param string $secret Base32 secret.
	 * @param int    $step   Time step.
	 */
	public function code( #[\SensitiveParameter] string $secret, int $step ): string {
		$key  = (string) $this->base32->decode( $secret );
		$hash = hash_hmac( 'sha1', pack( 'J', $step ), $key, true );

		// Dynamic truncation (RFC 4226 section 5.3).
		$offset = ord( $hash[19] ) & 0x0F;
		$value  = ( ( ord( $hash[ $offset ] ) & 0x7F ) << 24 )
			| ( ord( $hash[ $offset + 1 ] ) << 16 )
			| ( ord( $hash[ $offset + 2 ] ) << 8 )
			| ord( $hash[ $offset + 3 ] );

		return str_pad( (string) ( $value % ( 10 ** self::DIGITS ) ), self::DIGITS, '0', STR_PAD_LEFT );
	}

	/**
	 * Check a code. Steps at or before $last_step are rejected so a code can't be reused.
	 *
	 * @param string $secret    Base32 secret.
	 * @param string $code      Code entered by the user (spaces allowed).
	 * @param int    $now       Unix timestamp.
	 * @param int    $last_step The last step accepted for this user, or -1.
	 * @return int|null The matching step, or null when the code is wrong or reused.
	 */
	public function verify( #[\SensitiveParameter] string $secret, string $code, int $now, int $last_step = -1 ): ?int {
		$code = preg_replace( '/\s+/', '', $code ) ?? '';

		if ( 1 !== preg_match( '/^\d{' . self::DIGITS . '}$/', $code ) ) {
			return null;
		}

		$current = $this->step( $now );

		for ( $step = $current - self::WINDOW; $step <= $current + self::WINDOW; $step++ ) {
			if ( $step > $last_step && hash_equals( $this->code( $secret, $step ), $code ) ) {
				return $step;
			}
		}

		return null;
	}

	/**
	 * The otpauth:// URI encoded in the setup QR code.
	 *
	 * @param string $secret  Base32 secret.
	 * @param string $account Account label (username or email).
	 * @param string $issuer  Site name shown in the app.
	 */
	public function uri( #[\SensitiveParameter] string $secret, string $account, string $issuer ): string {
		$label = rawurlencode( $issuer ) . ':' . rawurlencode( $account );

		return 'otpauth://totp/' . $label . '?' . http_build_query(
			array(
				'secret'    => $secret,
				'issuer'    => $issuer,
				'algorithm' => 'SHA1',
				'digits'    => self::DIGITS,
				'period'    => self::PERIOD,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}
}
