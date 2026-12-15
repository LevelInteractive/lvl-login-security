<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit;

use Level\LoginSecurity\Network\IpMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IpMatcherTest extends TestCase {

	private IpMatcher $matcher;

	protected function setUp(): void {
		$this->matcher = new IpMatcher();
	}

	public function test_normalize_accepts_valid_addresses(): void {
		$this->assertSame( '203.0.113.10', $this->matcher->normalize( ' 203.0.113.10 ' ) );
		$this->assertSame( '2001:db8::1', $this->matcher->normalize( '2001:0DB8:0000:0000:0000:0000:0000:0001' ) );
	}

	public function test_normalize_rejects_invalid_addresses(): void {
		$this->assertNull( $this->matcher->normalize( '' ) );
		$this->assertNull( $this->matcher->normalize( '999.1.1.1' ) );
		$this->assertNull( $this->matcher->normalize( 'not-an-ip' ) );
		$this->assertNull( $this->matcher->normalize( '203.0.113.0/24' ) );
	}

	public function test_normalize_range(): void {
		$this->assertSame( '203.0.113.0/24', $this->matcher->normalize_range( '203.0.113.0/24' ) );
		$this->assertSame( '203.0.113.5', $this->matcher->normalize_range( '203.0.113.5/32' ) );
		$this->assertSame( '2001:db8::/48', $this->matcher->normalize_range( '2001:DB8:0::/48' ) );
		$this->assertNull( $this->matcher->normalize_range( '203.0.113.0/33' ) );
		$this->assertNull( $this->matcher->normalize_range( '203.0.113.0/0' ) );
		$this->assertNull( $this->matcher->normalize_range( '203.0.113.0/abc' ) );
		$this->assertNull( $this->matcher->normalize_range( 'nope/24' ) );
	}

	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function match_cases(): array {
		return array(
			'exact ipv4'               => array( '203.0.113.10', '203.0.113.10', true ),
			'different ipv4'           => array( '203.0.113.11', '203.0.113.10', false ),
			'inside /24'               => array( '203.0.113.200', '203.0.113.0/24', true ),
			'outside /24'              => array( '203.0.114.1', '203.0.113.0/24', false ),
			'inside /20 (partial byte)' => array( '10.0.15.255', '10.0.0.0/20', true ),
			'outside /20'              => array( '10.0.16.0', '10.0.0.0/20', false ),
			'host bits set in range'   => array( '203.0.113.7', '203.0.113.99/24', true ),
			'ipv6 exact, other form'   => array( '2001:db8::1', '2001:0db8:0:0:0:0:0:1', true ),
			'inside ipv6 /64'          => array( '2001:db8:0:0:ffff::1', '2001:db8::/64', true ),
			'outside ipv6 /64'         => array( '2001:db8:0:1::1', '2001:db8::/64', false ),
			'mixed families'           => array( '203.0.113.10', '2001:db8::/32', false ),
			'invalid ip'               => array( 'garbage', '203.0.113.0/24', false ),
		);
	}

	#[DataProvider( 'match_cases' )]
	public function test_matches( string $ip, string $range, bool $expected ): void {
		$this->assertSame( $expected, $this->matcher->matches( $ip, $range ) );
	}

	public function test_matches_any(): void {
		$ranges = array( '192.0.2.1', '198.51.100.0/24' );

		$this->assertTrue( $this->matcher->matches_any( '198.51.100.42', $ranges ) );
		$this->assertFalse( $this->matcher->matches_any( '203.0.113.1', $ranges ) );
		$this->assertFalse( $this->matcher->matches_any( '203.0.113.1', array() ) );
	}
}
