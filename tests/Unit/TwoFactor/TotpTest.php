<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\TwoFactor;

use Level\LoginSecurity\TwoFactor\Totp\Base32;
use Level\LoginSecurity\TwoFactor\Totp\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase {

	/**
	 * RFC 6238 appendix B seed for SHA1, base32 encoded.
	 */
	private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

	private Totp $totp;

	protected function setUp(): void {
		$this->totp = new Totp();
	}

	public function test_base32_round_trip(): void {
		$base32 = new Base32();

		$this->assertSame( self::RFC_SECRET, $base32->encode( '12345678901234567890' ) );
		$this->assertSame( '12345678901234567890', $base32->decode( self::RFC_SECRET ) );
		$this->assertSame( '12345678901234567890', $base32->decode( strtolower( 'GEZD GNBV GY3T QOJQ GEZD GNBV GY3T QOJQ' ) ) );
		$this->assertNull( $base32->decode( 'NOT*BASE32' ) );
		$this->assertSame( '', $base32->encode( '' ) );
	}

	/**
	 * RFC 6238 SHA1 vectors; 6-digit codes are the last 6 digits of the 8-digit values.
	 *
	 * @return array<string, array{int, string}>
	 */
	public static function rfc_vectors(): array {
		return array(
			'59'          => array( 59, '287082' ),
			'1111111109'  => array( 1111111109, '081804' ),
			'1111111111'  => array( 1111111111, '050471' ),
			'1234567890'  => array( 1234567890, '005924' ),
			'2000000000'  => array( 2000000000, '279037' ),
			'20000000000' => array( 20000000000, '353130' ),
		);
	}

	#[DataProvider( 'rfc_vectors' )]
	public function test_matches_rfc_6238_vectors( int $time, string $expected ): void {
		$this->assertSame( $expected, $this->totp->code( self::RFC_SECRET, $this->totp->step( $time ) ) );
	}

	public function test_verify_accepts_one_step_of_drift_either_way(): void {
		$now = 1234567890;

		foreach ( array( -30, 0, 30 ) as $offset ) {
			$code = $this->totp->code( self::RFC_SECRET, $this->totp->step( $now + $offset ) );
			$this->assertNotNull( $this->totp->verify( self::RFC_SECRET, $code, $now ), "offset {$offset}" );
		}

		$too_old = $this->totp->code( self::RFC_SECRET, $this->totp->step( $now - 90 ) );
		$this->assertNull( $this->totp->verify( self::RFC_SECRET, $too_old, $now ) );
	}

	public function test_verify_rejects_reused_steps(): void {
		$now  = 1234567890;
		$code = $this->totp->code( self::RFC_SECRET, $this->totp->step( $now ) );
		$step = $this->totp->verify( self::RFC_SECRET, $code, $now );

		$this->assertSame( $this->totp->step( $now ), $step );
		$this->assertNull( $this->totp->verify( self::RFC_SECRET, $code, $now, $step ) );
	}

	public function test_verify_rejects_malformed_codes(): void {
		$this->assertNull( $this->totp->verify( self::RFC_SECRET, '12345', 59 ) );
		$this->assertNull( $this->totp->verify( self::RFC_SECRET, 'abcdef', 59 ) );
		$this->assertNotNull( $this->totp->verify( self::RFC_SECRET, '287 082', 59 ) );
	}

	public function test_generated_secret_is_160_bit_base32(): void {
		$secret = $this->totp->generate_secret();

		$this->assertMatchesRegularExpression( '/^[A-Z2-7]{32}$/', $secret );
		$this->assertSame( 20, strlen( (string) ( new Base32() )->decode( $secret ) ) );
	}

	public function test_uri(): void {
		$uri = $this->totp->uri( 'ABC234', 'jane@example.com', 'My Site' );

		$this->assertSame(
			'otpauth://totp/My%20Site:jane%40example.com?secret=ABC234&issuer=My%20Site&algorithm=SHA1&digits=6&period=30',
			$uri
		);
	}
}
