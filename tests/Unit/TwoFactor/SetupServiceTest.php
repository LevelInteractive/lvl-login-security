<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\TwoFactor;

use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\Support\ValidationException;
use Level\LoginSecurity\TwoFactor\Crypto\KeyRing;
use Level\LoginSecurity\TwoFactor\Crypto\SecretBox;
use Level\LoginSecurity\TwoFactor\Methods\BackupCodes;
use Level\LoginSecurity\TwoFactor\Methods\CodeMailer;
use Level\LoginSecurity\TwoFactor\Methods\EmailMethod;
use Level\LoginSecurity\TwoFactor\Methods\TotpMethod;
use Level\LoginSecurity\TwoFactor\Policy;
use Level\LoginSecurity\TwoFactor\SetupService;
use Level\LoginSecurity\TwoFactor\Totp\Totp;
use Level\LoginSecurity\TwoFactor\TrustedDevices;
use Level\LoginSecurity\TwoFactor\UserState;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use WP_User;

final class SetupServiceTest extends TestCase {

	private const NOW = 1_700_000_000;

	private InMemoryUserState $state;
	private Settings&MockObject $settings;
	private SetupService $service;
	private ?string $sent = null;
	private bool $required = true;

	/**
	 * Enabled methods.
	 *
	 * @var array<string, bool>
	 */
	private array $methods = array(
		'totp'         => true,
		'email'        => true,
		'backup_codes' => true,
	);

	protected function setUp(): void {
		$this->state    = new InMemoryUserState();
		$this->settings = $this->createMock( Settings::class );
		$this->settings->method( 'two_factor_required' )->willReturnCallback( fn (): bool => $this->required );
		$this->settings->method( 'two_factor_grace_seconds' )->willReturn( DAY_IN_SECONDS );
		$this->settings->method( 'two_factor_method_enabled' )->willReturnCallback( fn ( string $m ): bool => $this->methods[ $m ] );

		$clock = $this->createMock( Clock::class );
		$clock->method( 'now' )->willReturn( self::NOW );

		$mailer = $this->createMock( CodeMailer::class );
		$mailer->method( 'send' )->willReturnCallback(
			function ( string $email, string $code ): bool {
				$this->sent = $code;
				return true;
			}
		);

		$keys    = new KeyRing( 'test' );
		$totp    = new TotpMethod( $this->state, new Totp(), new SecretBox( $keys ), $clock, 'Site' );
		$email   = new EmailMethod( $this->state, $keys, $clock, $mailer );
		$backup  = new BackupCodes( $this->state, array( 'cost' => 4 ) );
		$devices = new TrustedDevices( $this->state, $keys, $this->settings, $clock );
		$policy  = new Policy( $this->settings, $this->state, $totp, $clock );

		$this->service = new SetupService( $this->settings, $policy, $this->state, $totp, $email, $backup, $devices );
	}

	public function test_first_setup_returns_backup_codes_once_and_clears_unblock(): void {
		$user = $this->editor();
		$this->state->set( 1, UserState::UNBLOCKED, true );

		$codes = $this->service->confirm_totp( $user, $this->current_code( $this->service->begin_totp( $user )['secret'] ) );

		$this->assertCount( 10, $codes );
		$this->assertNull( $this->state->get( 1, UserState::UNBLOCKED ) );
		$this->assertSame( 'configured', $this->service->status( $user )['state'] );

		// Switching to email keeps the existing backup codes.
		$this->service->send_email_code( $user );
		$this->assertSame( array(), $this->service->confirm_email( $user, (string) $this->sent ) );
	}

	public function test_switching_to_email_removes_the_authenticator_secret(): void {
		$user = $this->editor();
		$this->service->confirm_totp( $user, $this->current_code( $this->service->begin_totp( $user )['secret'] ) );

		$this->service->send_email_code( $user );
		$this->service->confirm_email( $user, (string) $this->sent );

		$this->assertSame( 'email', $this->service->status( $user )['method'] );
		$this->assertNull( $this->state->get( 1, UserState::TOTP_SECRET ) );
	}

	public function test_wrong_code_is_rejected(): void {
		$user   = $this->editor();
		$secret = $this->service->begin_totp( $user )['secret'];
		$wrong  = '000000' === $this->current_code( $secret ) ? '111111' : '000000';

		$this->assertValidationError( 'invalid_code', fn () => $this->service->confirm_totp( $user, $wrong ) );
	}

	public function test_disabled_method_is_refused(): void {
		$this->methods['totp'] = false;

		$this->assertValidationError( 'method_disabled', fn () => $this->service->begin_totp( $this->editor() ) );
	}

	public function test_backup_codes_need_a_method_first(): void {
		$this->assertValidationError( 'not_configured', fn () => $this->service->regenerate_backup_codes( $this->editor() ) );
	}

	public function test_required_users_cannot_turn_it_off(): void {
		$this->assertValidationError( 'required', fn () => $this->service->disable( $this->editor() ) );

		$this->required = false;
		$this->service->disable( $this->editor() );

		$this->assertSame( 'not_required', $this->service->status( $this->editor() )['state'] );
	}

	private function editor(): WP_User {
		return new WP_User( 1, 'editor', 'editor@example.com', array( 'edit_others_posts' ) );
	}

	private function current_code( string $secret ): string {
		$totp = new Totp();

		return $totp->code( $secret, $totp->step( self::NOW ) );
	}

	private function assertValidationError( string $code, callable $action ): void {
		try {
			$action();
			$this->fail( "Expected ValidationException {$code}" );
		} catch ( ValidationException $e ) {
			$this->assertSame( $code, $e->error_code );
		}
	}
}
