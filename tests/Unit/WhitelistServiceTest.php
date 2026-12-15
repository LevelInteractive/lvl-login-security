<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit;

use Level\LoginSecurity\Lockout\AttemptRepository;
use Level\LoginSecurity\Lockout\LockoutRepository;
use Level\LoginSecurity\Network\IpMatcher;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\Support\ValidationException;
use Level\LoginSecurity\Whitelist\WhitelistEntry;
use Level\LoginSecurity\Whitelist\WhitelistRepository;
use Level\LoginSecurity\Whitelist\WhitelistService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class WhitelistServiceTest extends TestCase {

	private WhitelistRepository&MockObject $repository;
	private WhitelistService $service;

	protected function setUp(): void {
		$this->repository = $this->createMock( WhitelistRepository::class );
		$this->service    = new WhitelistService(
			$this->repository,
			$this->createMock( LockoutRepository::class ),
			$this->createMock( AttemptRepository::class ),
			new IpMatcher(),
			$this->createMock( Clock::class )
		);
	}

	public function test_update_note_saves_and_returns_the_entry(): void {
		$before = new WhitelistEntry( 3, '203.0.113.0/24', '', 1_700_000_000 );
		$after  = new WhitelistEntry( 3, '203.0.113.0/24', 'Office network', 1_700_000_000 );

		$this->repository->method( 'find' )->with( 3 )->willReturnOnConsecutiveCalls( $before, $after );
		$this->repository->expects( $this->once() )->method( 'update_note' )->with( 3, 'Office network' );

		$entry = $this->service->update_note( 3, 'Office network' );

		$this->assertSame( 'Office network', $entry->note );
		$this->assertSame( '203.0.113.0/24', $entry->ip_range );
	}

	public function test_update_note_on_missing_entry_fails(): void {
		$this->repository->method( 'find' )->willReturn( null );
		$this->repository->expects( $this->never() )->method( 'update_note' );

		try {
			$this->service->update_note( 99, 'Note' );
			$this->fail( 'Expected ValidationException' );
		} catch ( ValidationException $e ) {
			$this->assertSame( 'not_found', $e->error_code );
			$this->assertSame( 404, $e->status );
		}
	}
}
