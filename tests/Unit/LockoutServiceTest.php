<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit;

use Level\LoginSecurity\Lockout\AttemptRepository;
use Level\LoginSecurity\Lockout\Lockout;
use Level\LoginSecurity\Lockout\LockoutReason;
use Level\LoginSecurity\Lockout\LockoutRepository;
use Level\LoginSecurity\Lockout\LockoutService;
use Level\LoginSecurity\Network\IpMatcher;
use Level\LoginSecurity\Network\IpResolver;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\Support\ValidationException;
use Level\LoginSecurity\Whitelist\WhitelistService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class LockoutServiceTest extends TestCase {

	private const NOW = 1_700_000_000;
	private const IP  = '198.51.100.7';

	private Settings&MockObject $settings;
	private LockoutRepository&MockObject $lockouts;
	private AttemptRepository&MockObject $attempts;
	private WhitelistService&MockObject $whitelist;
	private LockoutService $service;

	protected function setUp(): void {
		$GLOBALS['lvl_login_security_test_actions'] = array();

		$this->settings  = $this->createMock( Settings::class );
		$this->lockouts  = $this->createMock( LockoutRepository::class );
		$this->attempts  = $this->createMock( AttemptRepository::class );
		$this->whitelist = $this->createMock( WhitelistService::class );

		$this->settings->method( 'max_attempts' )->willReturn( 3 );
		$this->settings->method( 'attempt_window' )->willReturn( 15 );
		$this->settings->method( 'lockout_duration' )->willReturn( 60 );

		$clock = $this->createMock( Clock::class );
		$clock->method( 'now' )->willReturn( self::NOW );

		$this->service = new LockoutService(
			$this->settings,
			$this->lockouts,
			$this->attempts,
			$this->whitelist,
			new IpMatcher(),
			$clock
		);
	}

	public function test_failure_below_threshold_is_recorded_without_lockout(): void {
		$this->attempts->expects( $this->once() )->method( 'record' )->with( self::IP, 'bob', self::NOW );
		$this->attempts->method( 'count_since' )->willReturn( 2 );
		$this->lockouts->expects( $this->never() )->method( 'insert' );

		$this->assertNull( $this->service->register_failure( self::IP, 'bob', false ) );
	}

	public function test_reaching_threshold_locks_out_for_configured_duration(): void {
		$this->attempts->method( 'count_since' )
			->with( self::IP, self::NOW - 15 * 60 )
			->willReturn( 3 );
		$this->lockouts->expects( $this->once() )
			->method( 'insert' )
			->with( self::IP, 'bob', LockoutReason::FailedAttempts, 3, false, '', self::NOW, self::NOW + 3600 )
			->willReturn( 42 );
		$this->attempts->expects( $this->once() )->method( 'clear' )->with( self::IP );

		$lockout = $this->service->register_failure( self::IP, 'bob', false );

		$this->assertInstanceOf( Lockout::class, $lockout );
		$this->assertSame( 42, $lockout->id );
		$this->assertSame( self::NOW + 3600, $lockout->expires_at );
		$this->assertFalse( $lockout->is_permanent );
		$this->assertSame( 'lvl_login_security_locked_out', $GLOBALS['lvl_login_security_test_actions'][0][0] );
	}

	public function test_unknown_username_locks_out_immediately_when_enabled(): void {
		$this->settings->method( 'block_unknown_users' )->willReturn( true );
		$this->attempts->method( 'count_since' )->willReturn( 1 );
		$this->lockouts->expects( $this->once() )
			->method( 'insert' )
			->with( self::IP, 'admin', LockoutReason::UnknownUsername )
			->willReturn( 7 );

		$lockout = $this->service->register_failure( self::IP, 'admin', true );

		$this->assertSame( LockoutReason::UnknownUsername, $lockout?->reason );
	}

	public function test_unknown_username_counts_normally_when_disabled(): void {
		$this->settings->method( 'block_unknown_users' )->willReturn( false );
		$this->attempts->method( 'count_since' )->willReturn( 1 );
		$this->lockouts->expects( $this->never() )->method( 'insert' );

		$this->assertNull( $this->service->register_failure( self::IP, 'admin', true ) );
	}

	public function test_whitelisted_ip_is_never_tracked(): void {
		$this->whitelist->method( 'contains' )->willReturn( true );
		$this->attempts->expects( $this->never() )->method( 'record' );

		$this->assertNull( $this->service->register_failure( self::IP, 'bob', true ) );
		$this->assertNull( $this->service->active_lockout_for( self::IP ) );
	}

	public function test_unresolvable_ip_is_never_tracked(): void {
		$this->attempts->expects( $this->never() )->method( 'record' );

		$this->assertNull( $this->service->register_failure( IpResolver::UNKNOWN, 'bob', false ) );
	}

	public function test_already_locked_ip_is_not_recorded_again(): void {
		$this->lockouts->method( 'find_active_exact' )->willReturn( $this->lockout( 1, self::IP, false ) );
		$this->attempts->expects( $this->never() )->method( 'record' );

		$this->assertNull( $this->service->register_failure( self::IP, 'bob', false ) );
	}

	public function test_attempt_during_lockout_restarts_full_duration(): void {
		$lockout = $this->lockout( 4, self::IP, false );

		$this->lockouts->expects( $this->once() )
			->method( 'restart' )
			->with( 4, 'bob', self::NOW + 3600 );

		$this->service->restart_lockout( $lockout, 'bob' );
	}

	public function test_attempt_during_permanent_lockout_changes_nothing(): void {
		$this->lockouts->expects( $this->never() )->method( 'restart' );

		$this->service->restart_lockout( $this->lockout( 4, self::IP, true ), 'bob' );
	}

	public function test_active_lockout_matches_cidr_ranges(): void {
		$range = $this->lockout( 9, '198.51.100.0/24', true );

		$this->lockouts->method( 'find_active_exact' )->willReturn( null );
		$this->lockouts->method( 'active_ranges' )->willReturn( array( $range ) );

		$this->assertSame( $range, $this->service->active_lockout_for( self::IP ) );
		$this->assertNull( $this->service->active_lockout_for( '203.0.113.1' ) );
	}

	public function test_block_permanently_creates_manual_lockout(): void {
		$created = $this->lockout( 5, '203.0.113.0/24', true );

		$this->lockouts->expects( $this->once() )
			->method( 'insert' )
			->with( '203.0.113.0/24', '', LockoutReason::Manual, 0, true, 'Spam bot', self::NOW, null )
			->willReturn( 5 );
		$this->lockouts->method( 'find' )->with( 5 )->willReturn( $created );

		$this->assertSame( $created, $this->service->block_permanently( ' 203.0.113.0/24 ', 'Spam bot', self::IP ) );
	}

	public function test_block_permanently_upgrades_existing_temporary_lockout(): void {
		$temporary = $this->lockout( 3, '203.0.113.9', false );
		$permanent = $this->lockout( 3, '203.0.113.9', true );

		$this->lockouts->method( 'find_active_exact' )->willReturn( $temporary );
		$this->lockouts->method( 'find' )->willReturnOnConsecutiveCalls( $temporary, $permanent );
		$this->lockouts->expects( $this->once() )->method( 'make_permanent' )->with( 3, null );
		$this->lockouts->expects( $this->never() )->method( 'insert' );

		$this->assertTrue( $this->service->block_permanently( '203.0.113.9', '', self::IP )->is_permanent );
	}

	public function test_block_permanently_rejects_own_ip_even_inside_a_range(): void {
		$this->assertValidationError( 'own_ip', fn () => $this->service->block_permanently( '198.51.100.0/24', '', self::IP ) );
	}

	public function test_block_permanently_rejects_invalid_ip(): void {
		$this->assertValidationError( 'invalid_ip', fn () => $this->service->block_permanently( 'example.com', '', self::IP ) );
	}

	public function test_block_permanently_rejects_whitelisted_ip(): void {
		$this->whitelist->method( 'contains' )->willReturn( true );
		$this->assertValidationError( 'whitelisted', fn () => $this->service->block_permanently( '203.0.113.9', '', self::IP ) );
	}

	public function test_block_permanently_rejects_duplicate(): void {
		$this->lockouts->method( 'find_active_exact' )->willReturn( $this->lockout( 3, '203.0.113.9', true ) );
		$this->assertValidationError( 'duplicate', fn () => $this->service->block_permanently( '203.0.113.9', '', self::IP ) );
	}

	public function test_unlock_deletes_lockout_and_resets_attempts(): void {
		$this->lockouts->method( 'find' )->willReturn( $this->lockout( 3, '203.0.113.9', false ) );
		$this->lockouts->expects( $this->once() )->method( 'delete' )->with( 3 );
		$this->attempts->expects( $this->once() )->method( 'clear' )->with( '203.0.113.9' );

		$this->service->unlock( 3 );
	}

	public function test_unlock_missing_lockout_is_not_found(): void {
		$this->lockouts->method( 'find' )->willReturn( null );
		$this->assertValidationError( 'not_found', fn () => $this->service->unlock( 999 ) );
	}

	private function lockout( int $id, string $ip, bool $permanent ): Lockout {
		return new Lockout(
			$id,
			$ip,
			'',
			LockoutReason::FailedAttempts,
			3,
			$permanent,
			'',
			self::NOW - 60,
			$permanent ? null : self::NOW + 600
		);
	}

	/**
	 * Assert that an action throws a ValidationException with the given code.
	 */
	private function assertValidationError( string $code, callable $action ): void {
		try {
			$action();
		} catch ( ValidationException $e ) {
			$this->assertSame( $code, $e->error_code );
			$this->assertNotSame( '', $e->getMessage() );
			return;
		}

		$this->fail( "Expected ValidationException '{$code}'." );
	}
}
