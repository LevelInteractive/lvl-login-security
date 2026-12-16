<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\TwoFactor;

use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Settings\SettingsSanitizer;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\TwoFactor\Methods\TotpMethod;
use Level\LoginSecurity\TwoFactor\Policy;
use Level\LoginSecurity\TwoFactor\TwoFactorState;
use Level\LoginSecurity\TwoFactor\UserState;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use WP_User;

final class PolicyTest extends TestCase {

	private const NOW = 1_700_000_000;

	private InMemoryUserState $state;
	private Settings&MockObject $settings;
	private TotpMethod&MockObject $totp;
	private bool $required = true;
	private int $grace     = 3 * DAY_IN_SECONDS;
	private string $after  = SettingsSanitizer::AFTER_GRACE_BLOCK_DASHBOARD;
	private Policy $policy;

	protected function setUp(): void {
		$this->state    = new InMemoryUserState();
		$this->settings = $this->createMock( Settings::class );
		$this->totp     = $this->createMock( TotpMethod::class );

		$this->settings->method( 'two_factor_required' )->willReturnCallback( fn (): bool => $this->required );
		$this->settings->method( 'two_factor_grace_seconds' )->willReturnCallback( fn (): int => $this->grace );
		$this->settings->method( 'two_factor_after_grace' )->willReturnCallback( fn (): string => $this->after );

		$clock = $this->createMock( Clock::class );
		$clock->method( 'now' )->willReturn( self::NOW );

		$this->policy = new Policy( $this->settings, $this->state, $this->totp, $clock );
	}

	public function test_editors_are_required_authors_are_not(): void {
		$this->assertTrue( $this->policy->is_required( $this->editor() ) );
		$this->assertFalse( $this->policy->is_required( new WP_User( 2, 'author', 'a@example.com', array( 'edit_posts' ) ) ) );
	}

	public function test_nothing_is_required_when_turned_off(): void {
		$this->required = false;

		$this->assertSame( TwoFactorState::NotRequired, $this->policy->state( $this->editor() ) );
	}

	public function test_configured_wins_over_everything(): void {
		$this->state->set( 1, UserState::METHOD, 'email' );

		$this->assertSame( TwoFactorState::Configured, $this->policy->state( $this->editor() ) );
	}

	public function test_totp_without_stored_secret_is_not_configured(): void {
		$this->state->set( 1, UserState::METHOD, 'totp' );
		$this->totp->method( 'is_configured' )->willReturn( false );

		$this->assertFalse( $this->policy->is_configured( $this->editor() ) );
	}

	public function test_totp_with_stored_secret_is_configured_even_if_unreadable(): void {
		$this->state->set( 1, UserState::METHOD, 'totp' );
		$this->totp->method( 'is_configured' )->willReturn( true );
		$this->totp->method( 'is_readable' )->willReturn( false );

		$this->assertSame( TwoFactorState::Configured, $this->policy->state( $this->editor() ) );
	}

	public function test_grace_before_and_after_the_clock_starts(): void {
		$this->assertSame( TwoFactorState::Grace, $this->policy->state( $this->editor() ), 'not started yet' );

		$this->policy->start_grace( $this->editor() );

		$this->assertSame( self::NOW + $this->grace, $this->policy->grace_deadline( $this->editor() ) );
		$this->assertSame( TwoFactorState::Grace, $this->policy->state( $this->editor() ) );
	}

	public function test_start_grace_does_not_restart_a_running_clock(): void {
		$this->state->set( 1, UserState::GRACE_STARTED, self::NOW - 100 );

		$this->policy->start_grace( $this->editor() );

		$this->assertSame( self::NOW - 100, $this->state->get( 1, UserState::GRACE_STARTED ) );
	}

	public function test_expired_grace_blocks_dashboard_or_login(): void {
		$this->state->set( 1, UserState::GRACE_STARTED, self::NOW - $this->grace - 1 );

		$this->assertSame( TwoFactorState::SetupRequired, $this->policy->state( $this->editor() ) );

		$this->after = SettingsSanitizer::AFTER_GRACE_BLOCK_LOGIN;

		$this->assertSame( TwoFactorState::Blocked, $this->policy->state( $this->editor() ) );
	}

	public function test_no_grace_period_applies_immediately(): void {
		$this->grace = 0;

		$this->assertSame( TwoFactorState::SetupRequired, $this->policy->state( $this->editor() ) );

		// Blocking login with no grace period would leave no way to set up, so setup is required instead.
		$this->after = SettingsSanitizer::AFTER_GRACE_BLOCK_LOGIN;

		$this->assertSame( TwoFactorState::SetupRequired, $this->policy->state( $this->editor() ) );
	}

	public function test_unblocked_user_must_set_up_right_away(): void {
		$this->after = SettingsSanitizer::AFTER_GRACE_BLOCK_LOGIN;
		$this->state->set( 1, UserState::GRACE_STARTED, self::NOW - $this->grace - 1 );

		$this->policy->unblock( 1 );

		$this->assertSame( TwoFactorState::SetupRequired, $this->policy->state( $this->editor() ) );
		$this->assertTrue( TwoFactorState::SetupRequired->must_set_up_now() );
	}

	private function editor(): WP_User {
		return new WP_User( 1, 'editor', 'editor@example.com', array( 'edit_posts', 'edit_others_posts' ) );
	}
}
