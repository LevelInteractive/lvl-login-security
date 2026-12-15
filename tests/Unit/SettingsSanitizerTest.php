<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit;

use Level\LoginSecurity\Settings\SettingsSanitizer;
use PHPUnit\Framework\TestCase;

final class SettingsSanitizerTest extends TestCase {

	private SettingsSanitizer $sanitizer;

	protected function setUp(): void {
		$this->sanitizer = new SettingsSanitizer();
	}

	public function test_returns_defaults_for_empty_input(): void {
		$this->assertSame( SettingsSanitizer::DEFAULTS, $this->sanitizer->sanitize( array() ) );
	}

	public function test_clamps_numbers_to_bounds(): void {
		$clean = $this->sanitizer->sanitize(
			array(
				'max_attempts'     => 0,
				'attempt_window'   => 99999,
				'lockout_duration' => '-5',
			)
		);

		$this->assertSame( 1, $clean['max_attempts'] );
		$this->assertSame( 1440, $clean['attempt_window'] );
		$this->assertSame( 1, $clean['lockout_duration'] );
	}

	public function test_non_numeric_values_keep_current_value(): void {
		$clean = $this->sanitizer->sanitize(
			array( 'max_attempts' => 'abc' ),
			array( 'max_attempts' => 8 )
		);

		$this->assertSame( 8, $clean['max_attempts'] );
	}

	public function test_partial_input_keeps_other_current_values(): void {
		$current = array(
			'max_attempts'        => 3,
			'attempt_window'      => 30,
			'lockout_duration'    => 1440,
			'block_unknown_users' => true,
			'ip_source'           => 'HTTP_CF_CONNECTING_IP',
		);

		$clean = $this->sanitizer->sanitize( array( 'max_attempts' => '10' ), $current );

		$this->assertSame( array_merge( SettingsSanitizer::DEFAULTS, $current, array( 'max_attempts' => 10 ) ), $clean );
	}

	public function test_booleans(): void {
		$this->assertTrue( $this->sanitizer->sanitize( array( 'block_unknown_users' => '1' ) )['block_unknown_users'] );
		$this->assertTrue( $this->sanitizer->sanitize( array( 'block_unknown_users' => true ) )['block_unknown_users'] );
		$this->assertFalse( $this->sanitizer->sanitize( array( 'block_unknown_users' => 'nope' ) )['block_unknown_users'] );
		$this->assertFalse( $this->sanitizer->sanitize( array( 'block_unknown_users' => '0' ) )['block_unknown_users'] );
	}

	public function test_rejects_unknown_ip_source(): void {
		$clean = $this->sanitizer->sanitize( array( 'ip_source' => 'HTTP_X_EVIL' ) );

		$this->assertSame( 'REMOTE_ADDR', $clean['ip_source'] );
	}

	public function test_two_factor_choices_and_bounds(): void {
		$clean = $this->sanitizer->sanitize(
			array(
				'two_factor_after_grace'   => 'block_login',
				'two_factor_grace_period'  => -1,
				'two_factor_remember_days' => 999,
			)
		);

		$this->assertSame( 'block_login', $clean['two_factor_after_grace'] );
		$this->assertSame( 0, $clean['two_factor_grace_period'] );
		$this->assertSame( 365, $clean['two_factor_remember_days'] );
		$this->assertSame( 'block_dashboard', $this->sanitizer->sanitize( array( 'two_factor_after_grace' => 'nope' ) )['two_factor_after_grace'] );
	}

	public function test_keeps_at_least_one_code_method(): void {
		$clean = $this->sanitizer->sanitize(
			array(
				'two_factor_totp'  => false,
				'two_factor_email' => false,
			)
		);

		$this->assertTrue( $clean['two_factor_totp'] );
		$this->assertFalse( $clean['two_factor_email'] );
	}

	public function test_drops_unknown_keys(): void {
		$clean = $this->sanitizer->sanitize( array( 'injected' => 'x' ) );

		$this->assertArrayNotHasKey( 'injected', $clean );
	}
}
