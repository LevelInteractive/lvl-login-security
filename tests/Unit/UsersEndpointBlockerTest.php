<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit;

use Level\LoginSecurity\Auth\UsersEndpointBlocker;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Settings\SettingsSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UsersEndpointBlockerTest extends TestCase {

	private UsersEndpointBlocker $blocker;

	protected function setUp(): void {
		$GLOBALS['lvl_login_security_test_current_user_caps'] = array();

		$this->blocker = new UsersEndpointBlocker( new Settings( new SettingsSanitizer() ) );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['lvl_login_security_test_current_user_caps'] );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function users_routes(): array {
		return array(
			'collection'  => array( '/wp/v2/users' ),
			'single user' => array( '/wp/v2/users/(?P<id>[\d]+)' ),
			'me'          => array( '/wp/v2/users/me' ),
		);
	}

	#[DataProvider( 'users_routes' )]
	public function test_blocks_visitors( string $route ): void {
		$result = $this->blocker->block( null, null, $route );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'rest_forbidden', $result->get_error_code() );
		$this->assertSame( array( 'status' => 403 ), $result->get_error_data() );
	}

	#[DataProvider( 'users_routes' )]
	public function test_allows_users_who_can_edit_posts( string $route ): void {
		$GLOBALS['lvl_login_security_test_current_user_caps'] = array( 'edit_posts' );

		$this->assertNull( $this->blocker->block( null, null, $route ) );
	}

	public function test_leaves_other_routes_alone(): void {
		$this->assertNull( $this->blocker->block( null, null, '/wp/v2/posts' ) );
		$this->assertNull( $this->blocker->block( null, null, '/wp/v2/users-directory' ) );
		$this->assertSame( 'handled', $this->blocker->block( 'handled', null, '/wp/v2/posts' ) );
	}
}
