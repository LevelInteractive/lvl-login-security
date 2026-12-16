<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\TwoFactor;

use Level\LoginSecurity\TwoFactor\PasswordChangeListener;
use Level\LoginSecurity\TwoFactor\TrustedDevices;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use WP_User;

final class PasswordChangeListenerTest extends TestCase {

	private TrustedDevices&MockObject $devices;
	private PasswordChangeListener $listener;

	protected function setUp(): void {
		$this->devices  = $this->createMock( TrustedDevices::class );
		$this->listener = new PasswordChangeListener( $this->devices );
	}

	public function test_reset_or_direct_password_set_forgets_devices(): void {
		$this->devices->expects( $this->once() )->method( 'forget_all' )->with( 7 );

		$this->listener->on_password_set( 'new-password', 7 );
	}

	public function test_profile_update_with_new_password_forgets_devices(): void {
		$this->devices->expects( $this->once() )->method( 'forget_all' )->with( 7 );

		$this->listener->on_profile_update( 7, $this->old_user( '$old-hash' ), array( 'user_pass' => '$new-hash' ) );
	}

	public function test_profile_update_without_password_change_keeps_devices(): void {
		$this->devices->expects( $this->never() )->method( 'forget_all' );

		$this->listener->on_profile_update( 7, $this->old_user( '$same-hash' ), array( 'user_pass' => '$same-hash' ) );
		$this->listener->on_profile_update( 7, $this->old_user( '$same-hash' ), array( 'display_name' => 'Jane' ) );
		$this->listener->on_profile_update( 7, null, array( 'user_pass' => '$new-hash' ) );
	}

	public function test_invalid_user_id_is_ignored(): void {
		$this->devices->expects( $this->never() )->method( 'forget_all' );

		$this->listener->on_password_set( 'new-password', 0 );
	}

	private function old_user( string $hash ): WP_User {
		$user            = new WP_User( 7 );
		$user->user_pass = $hash;

		return $user;
	}
}
