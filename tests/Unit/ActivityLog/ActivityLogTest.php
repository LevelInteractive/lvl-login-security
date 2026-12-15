<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\ActivityLog;

use Level\LoginSecurity\ActivityLog\ActivityLogSubscriber;
use Level\LoginSecurity\ActivityLog\Events;
use Level\LoginSecurity\ActivityLog\SettingsChanges;
use Level\LoginSecurity\Lockout\Lockout;
use Level\LoginSecurity\Lockout\LockoutReason;
use Level\LoginSecurity\Settings\SettingsSanitizer;
use Level\LoginSecurity\Whitelist\WhitelistEntry;
use PHPUnit\Framework\TestCase;
use WP_User;

final class ActivityLogTest extends TestCase {

	private RecordingLogger $logger;
	private ActivityLogSubscriber $subscriber;

	protected function setUp(): void {
		$this->logger     = new RecordingLogger();
		$this->subscriber = new ActivityLogSubscriber( $this->logger, new Events(), new SettingsChanges() );
	}

	public function test_definitions_are_unique_and_in_the_reserved_range(): void {
		$this->subscriber->register_events();

		$ids = array();

		foreach ( $this->logger->groups as $subgroups ) {
			foreach ( $subgroups as $definitions ) {
				foreach ( $definitions as $definition ) {
					$this->assertCount( 8, $definition );
					$this->assertSame( Events::OBJECT, $definition[6] );
					$ids[] = $definition[0];
				}
			}
		}

		$this->assertCount( 21, $ids );
		$this->assertSame( $ids, array_unique( $ids ) );
		$this->assertGreaterThanOrEqual( 3700, min( $ids ) );
		$this->assertLessThanOrEqual( 3749, max( $ids ) );
	}

	public function test_lockout_event_data(): void {
		$this->subscriber->locked_out(
			new Lockout( 1, '203.0.113.9', 'admin', LockoutReason::FailedAttempts, 5, false, '', 1_700_000_000, 1_700_003_600 )
		);

		[ $id, $data ] = $this->logger->logged[0];

		$this->assertSame( Events::LOCKED_OUT, $id );
		$this->assertSame( '203.0.113.9', $data['LockedIp'] );
		$this->assertSame( '5', $data['Attempts'] );
		$this->assertSame( 'admin', $data['AttemptedUsername'] );
		$this->assertSame( LockoutReason::FailedAttempts->label(), $data['Reason'] );
	}

	public function test_whitelist_note_change_shows_dash_for_empty_notes(): void {
		$this->subscriber->whitelist_note_updated( new WhitelistEntry( 2, '198.51.100.0/24', 'Office', 1 ), '' );

		$this->assertSame(
			array(
				Events::WHITELIST_NOTE_CHANGED,
				array(
					'IpRange' => '198.51.100.0/24',
					'OldNote' => '—',
					'NewNote' => 'Office',
				),
			),
			$this->logger->logged[0]
		);
	}

	public function test_login_time_events_name_the_user_as_actor(): void {
		$user = new WP_User( 7, 'jane', 'jane@example.com', array(), array( 'editor' ) );

		$this->subscriber->backup_code_used( $user, 3 );
		$this->subscriber->method_set( $user, 'totp', '' );

		[ $id, $data ] = $this->logger->logged[0];

		$this->assertSame( Events::BACKUP_CODE_USED, $id );
		$this->assertSame( 'jane', $data['Username'] );
		$this->assertSame( 7, $data['CurrentUserID'] );
		$this->assertSame( array( 'editor' ), $data['CurrentUserRoles'] );
		$this->assertSame( '3', $data['CodesLeft'] );
		$this->assertSame( 'https://example.com/wp-admin/user-edit.php?user_id=7', $data['EditUserLink'] );

		$this->assertSame( 'Authenticator app', $this->logger->logged[1][1]['Method'] );
		$this->assertSame( 'None', $this->logger->logged[1][1]['PreviousMethod'] );
	}

	public function test_non_users_are_ignored(): void {
		$this->subscriber->trusted_device( null );
		$this->subscriber->locked_out( 'nope' );

		$this->assertSame( array(), $this->logger->logged );
	}

	public function test_settings_changes_one_event_per_changed_setting(): void {
		$old = SettingsSanitizer::DEFAULTS;
		$new = array_merge(
			$old,
			array(
				'max_attempts'            => 3,
				'lockout_duration'        => 1440,
				'two_factor_grace_period' => 48,
				'two_factor_after_grace'  => 'block_login',
			)
		);

		$this->subscriber->settings_updated( $old, $new );

		$this->assertCount( 4, $this->logger->logged );
		$this->assertSame(
			array(
				'Setting'  => 'Lockout duration',
				'OldValue' => '1 hour',
				'NewValue' => '1 day',
			),
			$this->logger->logged[1][1]
		);
		$this->assertSame( '3 days', $this->logger->logged[2][1]['OldValue'] );
		$this->assertSame( '2 days', $this->logger->logged[2][1]['NewValue'] );
		$this->assertSame( 'Block login', $this->logger->logged[3][1]['NewValue'] );
	}

	public function test_risky_settings_changes_get_critical_events(): void {
		$old = array_merge( SettingsSanitizer::DEFAULTS, array( 'two_factor_required' => true ) );
		$new = array_merge( $old, array( 'two_factor_required' => false, 'disable_xmlrpc' => false ) );

		$events = ( new SettingsChanges() )->events( $old, $new );

		$this->assertSame( array( Events::XMLRPC_TURNED_ON, Events::TWO_FACTOR_REQUIRED_OFF ), array_column( $events, 0 ) );

		// Turning them back on is an ordinary change.
		$back = ( new SettingsChanges() )->events( $new, $old );
		$this->assertSame( array( Events::SETTING_CHANGED, Events::SETTING_CHANGED ), array_column( $back, 0 ) );
		$this->assertSame( 'On', $back[0][1]['NewValue'] );
	}

	public function test_unchanged_or_missing_old_settings(): void {
		$changes = new SettingsChanges();

		$this->assertSame( array(), $changes->events( SettingsSanitizer::DEFAULTS, SettingsSanitizer::DEFAULTS ) );
		$this->assertSame( array(), $changes->events( false, SettingsSanitizer::DEFAULTS ) );
	}
}
