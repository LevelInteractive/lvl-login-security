<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\TwoFactor;

use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\TwoFactor\Crypto\KeyRing;
use Level\LoginSecurity\TwoFactor\Crypto\SecretBox;
use Level\LoginSecurity\TwoFactor\Methods\BackupCodes;
use Level\LoginSecurity\TwoFactor\Methods\CodeMailer;
use Level\LoginSecurity\TwoFactor\Methods\EmailMethod;
use Level\LoginSecurity\TwoFactor\Methods\TotpMethod;
use Level\LoginSecurity\TwoFactor\Totp\Totp;
use Level\LoginSecurity\TwoFactor\UserState;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MethodsTest extends TestCase {

	private const USER = 7;

	private InMemoryUserState $state;
	private Clock&MockObject $clock;
	private int $now = 1_700_000_000;

	protected function setUp(): void {
		$this->state = new InMemoryUserState();
		$this->clock = $this->createMock( Clock::class );
		$this->clock->method( 'now' )->willReturnCallback( fn (): int => $this->now );
	}

	// ------------------------------------------------------------------ Backup codes.

	public function test_backup_codes_are_unique_formatted_and_hashed(): void {
		$codes = ( new BackupCodes( $this->state, array( 'cost' => 4 ) ) )->generate( self::USER );

		$this->assertCount( 10, $codes );
		$this->assertCount( 10, array_unique( $codes ) );

		foreach ( $codes as $code ) {
			$this->assertMatchesRegularExpression( '/^[a-z2-9]{5}-[a-z2-9]{5}$/', $code );
		}

		$stored = $this->state->get( self::USER, UserState::BACKUP_CODES );
		$this->assertNotContains( str_replace( '-', '', $codes[0] ), $stored );
	}

	public function test_backup_code_works_once_and_ignores_case_and_dashes(): void {
		$backup = new BackupCodes( $this->state, array( 'cost' => 4 ) );
		$codes  = $backup->generate( self::USER );

		$this->assertTrue( $backup->verify( self::USER, strtoupper( str_replace( '-', ' ', $codes[3] ) ) ) );
		$this->assertSame( 9, $backup->remaining( self::USER ) );
		$this->assertFalse( $backup->verify( self::USER, $codes[3] ) );
		$this->assertFalse( $backup->verify( self::USER, 'aaaaa-aaaaa' ) );
		$this->assertFalse( $backup->verify( self::USER, 'short' ) );
	}

	public function test_regenerating_backup_codes_invalidates_old_ones(): void {
		$backup = new BackupCodes( $this->state, array( 'cost' => 4 ) );
		$old    = $backup->generate( self::USER );
		$backup->generate( self::USER );

		$this->assertFalse( $backup->verify( self::USER, $old[0] ) );
	}

	// ------------------------------------------------------------------ Email.

	public function test_email_code_is_sent_hashed_and_consumed(): void {
		$sent   = null;
		$method = $this->email_method( $sent );

		$this->assertTrue( $method->send_code( self::USER, 'jane@example.com' ) );
		$this->assertMatchesRegularExpression( '/^\d{6}$/', $sent );
		$this->assertStringNotContainsString( $sent, serialize( $this->state->data ) );

		$this->assertTrue( $method->verify( self::USER, $sent ) );
		$this->assertFalse( $method->verify( self::USER, $sent ), 'codes work once' );
	}

	public function test_email_resend_is_throttled(): void {
		$sent   = null;
		$method = $this->email_method( $sent );

		$this->assertTrue( $method->send_code( self::USER, 'jane@example.com' ) );
		$this->now += 10;
		$this->assertFalse( $method->send_code( self::USER, 'jane@example.com' ) );
		$this->now += EmailMethod::RESEND_INTERVAL;
		$this->assertTrue( $method->send_code( self::USER, 'jane@example.com' ) );
	}

	public function test_email_code_expires(): void {
		$sent   = null;
		$method = $this->email_method( $sent );
		$method->send_code( self::USER, 'jane@example.com' );

		$this->now += EmailMethod::CODE_TTL + 1;

		$this->assertFalse( $method->verify( self::USER, $sent ) );
	}

	public function test_email_code_stops_after_max_wrong_guesses(): void {
		$sent   = null;
		$method = $this->email_method( $sent );
		$method->send_code( self::USER, 'jane@example.com' );
		$wrong = '000000' === $sent ? '111111' : '000000';

		for ( $i = 0; $i < EmailMethod::MAX_TRIES; $i++ ) {
			$this->assertFalse( $method->verify( self::USER, $wrong ) );
		}

		$this->assertFalse( $method->verify( self::USER, $sent ), 'locked after too many guesses' );
	}

	public function test_email_setup_activates_method(): void {
		$sent   = null;
		$method = $this->email_method( $sent );
		$method->send_code( self::USER, 'jane@example.com' );

		$this->assertTrue( $method->confirm_setup( self::USER, $sent ) );
		$this->assertSame( 'email', $this->state->method( self::USER ) );
	}

	// ------------------------------------------------------------------ Authenticator app.

	public function test_totp_setup_needs_a_valid_code_then_activates(): void {
		$totp   = new Totp();
		$method = $this->totp_method();
		$setup  = $method->begin_setup( self::USER, 'jane@example.com' );

		$this->assertStringStartsWith( 'otpauth://totp/Test%20Site:jane%40example.com?secret=' . $setup['secret'], $setup['uri'] );
		$this->assertFalse( $method->is_configured( self::USER ) );
		$this->assertFalse( $method->confirm_setup( self::USER, '000000' === $totp->code( $setup['secret'], $totp->step( $this->now ) ) ? '111111' : '000000' ) );

		$code = $totp->code( $setup['secret'], $totp->step( $this->now ) );

		$this->assertTrue( $method->confirm_setup( self::USER, $code ) );
		$this->assertTrue( $method->is_configured( self::USER ) );
		$this->assertSame( 'totp', $this->state->method( self::USER ) );
		$this->assertStringStartsWith( 'v1:', $this->state->get( self::USER, UserState::TOTP_SECRET ) );
		$this->assertFalse( $method->verify( self::USER, $code ), 'setup code cannot be replayed at login' );

		$this->now += Totp::PERIOD;
		$this->assertTrue( $method->verify( self::USER, $totp->code( $setup['secret'], $totp->step( $this->now ) ) ) );
	}

	public function test_totp_pending_setup_expires(): void {
		$totp   = new Totp();
		$method = $this->totp_method();
		$setup  = $method->begin_setup( self::USER, 'jane@example.com' );

		$this->now += 16 * MINUTE_IN_SECONDS;

		$this->assertFalse( $method->confirm_setup( self::USER, $totp->code( $setup['secret'], $totp->step( $this->now ) ) ) );
	}

	public function test_totp_secret_unreadable_after_key_change(): void {
		$totp  = new Totp();
		$setup = $this->totp_method()->begin_setup( self::USER, 'jane@example.com' );
		$this->totp_method()->confirm_setup( self::USER, $totp->code( $setup['secret'], $totp->step( $this->now ) ) );

		$other = new TotpMethod( $this->state, $totp, new SecretBox( new KeyRing( 'rotated' ) ), $this->clock, 'Test Site' );

		// Still counts as set up (so login still asks for a code), but no code works.
		$this->assertTrue( $other->is_configured( self::USER ) );
		$this->assertFalse( $other->is_readable( self::USER ) );
		$this->assertFalse( $other->verify( self::USER, $totp->code( $setup['secret'], $totp->step( $this->now + 30 ) ) ) );
		$this->assertTrue( $this->totp_method()->is_readable( self::USER ) );
	}

	private function totp_method(): TotpMethod {
		return new TotpMethod( $this->state, new Totp(), new SecretBox( new KeyRing( 'test-key' ) ), $this->clock, 'Test Site' );
	}

	private function email_method( ?string &$sent ): EmailMethod {
		$mailer = $this->createMock( CodeMailer::class );
		$mailer->method( 'send' )->willReturnCallback(
			function ( string $email, string $code ) use ( &$sent ): bool {
				$sent = $code;
				return true;
			}
		);

		return new EmailMethod( $this->state, new KeyRing( 'test-key' ), $this->clock, $mailer );
	}
}
