<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\TwoFactor;

use Level\LoginSecurity\TwoFactor\WpEngineSignOn;
use PHPUnit\Framework\TestCase;
use wpengine\sign_on_plugin\SignOnUserProvider;
use wpengine\sign_on_plugin\UserRequestIdHelper;
use WP_User;

require_once __DIR__ . '/WpEngineStubs.php';

final class WpEngineSignOnTest extends TestCase {

	private WpEngineSignOn $detector;
	private WP_User $user;

	protected function setUp(): void {
		$this->detector = new WpEngineSignOn();
		$this->user     = new WP_User( 5, 'admin', 'admin@example.com' );

		UserRequestIdHelper::$matches   = false;
		UserRequestIdHelper::$throws    = false;
		UserRequestIdHelper::$last_args = array();

		$_REQUEST = array(
			'nonce'        => 'x',
			'install_name' => 'y',
		);
	}

	protected function tearDown(): void {
		$_REQUEST = array();
		unset( $GLOBALS['lvl_login_security_test_user_meta'] );
	}

	public function test_password_login_with_spoofed_parameters_is_not_a_sign_on(): void {
		// POST /wp-login.php?nonce=x&install_name=y with a username and password.
		$this->assertFalse( $this->detector->is_sign_on( $this->user ) );
	}

	public function test_login_fired_from_wp_engine_sign_on_is_a_sign_on(): void {
		$provider = new SignOnUserProvider();

		$this->assertTrue( $provider->login_user( fn (): bool => $this->detector->is_sign_on( $this->user ) ) );
	}

	public function test_sign_on_needs_its_request_parameters(): void {
		$_REQUEST = array();
		$provider = new SignOnUserProvider();

		$this->assertFalse( $provider->login_user( fn (): bool => $this->detector->is_sign_on( $this->user ) ) );
	}

	public function test_confirmed_request_id_is_a_sign_on(): void {
		$GLOBALS['lvl_login_security_test_user_meta'][5]['WPE_LOGGED_REQUEST_IDS'] = array( 'req-1' );
		UserRequestIdHelper::$matches = true;

		$this->assertTrue( $this->detector->is_sign_on( $this->user ) );
		$this->assertSame( array( 'admin@example.com', array( 'req-1' ) ), UserRequestIdHelper::$last_args );
	}

	public function test_request_id_helper_errors_fall_through_to_two_factor(): void {
		UserRequestIdHelper::$throws = true;

		$this->assertFalse( $this->detector->is_sign_on( $this->user ) );
	}
}
