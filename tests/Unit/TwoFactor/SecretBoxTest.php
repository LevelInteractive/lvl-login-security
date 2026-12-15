<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\TwoFactor;

use Level\LoginSecurity\TwoFactor\Crypto\KeyRing;
use Level\LoginSecurity\TwoFactor\Crypto\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase {

	public function test_round_trip_with_random_nonce(): void {
		$box = new SecretBox( new KeyRing( 'master-secret' ) );

		$first  = $box->encrypt( 'JBSWY3DPEHPK3PXP' );
		$second = $box->encrypt( 'JBSWY3DPEHPK3PXP' );

		$this->assertNotSame( $first, $second );
		$this->assertStringStartsWith( 'v1:', $first );
		$this->assertSame( 'JBSWY3DPEHPK3PXP', $box->decrypt( $first ) );
		$this->assertSame( 'JBSWY3DPEHPK3PXP', $box->decrypt( $second ) );
	}

	public function test_wrong_key_tampering_and_garbage_return_null(): void {
		$payload = ( new SecretBox( new KeyRing( 'one' ) ) )->encrypt( 'secret' );
		$box     = new SecretBox( new KeyRing( 'two' ) );

		$this->assertNull( $box->decrypt( $payload ) );

		$raw        = base64_decode( substr( $payload, 3 ) );
		$raw[30]    = chr( ord( $raw[30] ) ^ 1 );
		$tampered   = 'v1:' . base64_encode( $raw );
		$same_key   = new SecretBox( new KeyRing( 'one' ) );

		$this->assertNull( $same_key->decrypt( $tampered ) );
		$this->assertNull( $same_key->decrypt( 'v1:not-base64!!' ) );
		$this->assertNull( $same_key->decrypt( 'plain text' ) );
		$this->assertNull( $same_key->decrypt( 'v1:' . base64_encode( 'short' ) ) );
	}

	public function test_keyring_separates_purposes(): void {
		$keys = new KeyRing( 'master' );

		$this->assertSame( 32, strlen( $keys->key( 'a' ) ) );
		$this->assertNotSame( $keys->key( 'a' ), $keys->key( 'b' ) );
		$this->assertNotSame( $keys->hash( 'a', 'x' ), $keys->hash( 'b', 'x' ) );
		$this->assertSame( $keys->hash( 'a', 'x' ), ( new KeyRing( 'master' ) )->hash( 'a', 'x' ) );
	}
}
