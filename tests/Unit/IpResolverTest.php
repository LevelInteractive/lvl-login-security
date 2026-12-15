<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit;

use Level\LoginSecurity\Network\IpMatcher;
use Level\LoginSecurity\Network\IpResolver;
use PHPUnit\Framework\TestCase;

final class IpResolverTest extends TestCase {

	public function test_uses_remote_addr_by_default(): void {
		$resolver = $this->resolver(
			array(
				'REMOTE_ADDR'          => '198.51.100.7',
				'HTTP_X_FORWARDED_FOR' => '203.0.113.1',
			)
		);

		$this->assertSame( '198.51.100.7', $resolver->resolve() );
	}

	public function test_uses_left_most_valid_forwarded_address(): void {
		$resolver = $this->resolver(
			array(
				'REMOTE_ADDR'          => '10.0.0.1',
				'HTTP_X_FORWARDED_FOR' => 'unknown, 203.0.113.1, 10.0.0.2',
			)
		);

		$this->assertSame( '203.0.113.1', $resolver->resolve( 'HTTP_X_FORWARDED_FOR' ) );
	}

	public function test_falls_back_to_remote_addr_when_header_missing_or_invalid(): void {
		$resolver = $this->resolver(
			array(
				'REMOTE_ADDR'           => '10.0.0.1',
				'HTTP_CF_CONNECTING_IP' => 'not-an-ip',
			)
		);

		$this->assertSame( '10.0.0.1', $resolver->resolve( 'HTTP_CF_CONNECTING_IP' ) );
		$this->assertSame( '10.0.0.1', $resolver->resolve( 'HTTP_X_REAL_IP' ) );
	}

	public function test_ignores_unsupported_sources(): void {
		$resolver = $this->resolver(
			array(
				'REMOTE_ADDR'   => '10.0.0.1',
				'HTTP_X_CUSTOM' => '203.0.113.1',
			)
		);

		$this->assertSame( '10.0.0.1', $resolver->resolve( 'HTTP_X_CUSTOM' ) );
	}

	public function test_returns_unknown_when_nothing_valid(): void {
		$this->assertSame( IpResolver::UNKNOWN, $this->resolver( array() )->resolve() );
	}

	public function test_normalizes_ipv6(): void {
		$resolver = $this->resolver( array( 'REMOTE_ADDR' => '2001:0db8:0000:0000:0000:0000:0000:0001' ) );

		$this->assertSame( '2001:db8::1', $resolver->resolve() );
	}

	public function test_detect_all_reports_each_source(): void {
		$detected = $this->resolver( array( 'REMOTE_ADDR' => '10.0.0.1' ) )->detect_all();

		$this->assertSame( IpResolver::SOURCES, array_keys( $detected ) );
		$this->assertSame( '10.0.0.1', $detected['REMOTE_ADDR'] );
		$this->assertNull( $detected['HTTP_X_FORWARDED_FOR'] );
	}

	/**
	 * @param array<string, string> $server Server vars.
	 */
	private function resolver( array $server ): IpResolver {
		return new IpResolver( new IpMatcher(), $server );
	}
}
