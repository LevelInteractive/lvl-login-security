<?php
/**
 * Reports the plugin's activity to an activity log.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\ActivityLog;

use Level\LoginSecurity\Lockout\Lockout;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Whitelist\WhitelistEntry;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Listens to the plugin's own actions and logs them. WP Activity Log already
 * records logins, failed passwords and logouts, so those aren't repeated here.
 */
class ActivityLogSubscriber {

	/**
	 * Constructor.
	 *
	 * @param EventLogger     $logger   Activity log.
	 * @param Events          $events   Event definitions.
	 * @param SettingsChanges $settings Settings change descriptions.
	 */
	public function __construct(
		private readonly EventLogger $logger,
		private readonly Events $events,
		private readonly SettingsChanges $settings
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wsal_custom_alerts_register', array( $this, 'register_events' ) );
		add_filter( 'wsal_event_objects', array( $this, 'add_object' ) );

		$actions = array(
			'lvl_login_security_locked_out'             => array( 'locked_out', 1 ),
			'lvl_login_security_blocked_permanently'    => array( 'blocked_permanently', 1 ),
			'lvl_login_security_unlocked'               => array( 'unlocked', 1 ),
			'lvl_login_security_whitelist_added'        => array( 'whitelist_added', 1 ),
			'lvl_login_security_whitelist_removed'      => array( 'whitelist_removed', 1 ),
			'lvl_login_security_whitelist_note_updated' => array( 'whitelist_note_updated', 2 ),
			'update_option_' . Settings::OPTION         => array( 'settings_updated', 2 ),
			'lvl_login_security_2fa_method_set'         => array( 'method_set', 3 ),
			'lvl_login_security_2fa_disabled'           => array( 'two_factor_disabled', 2 ),
			'lvl_login_security_2fa_backup_codes_regenerated' => array( 'backup_codes_regenerated', 1 ),
			'lvl_login_security_2fa_devices_forgotten'  => array( 'devices_forgotten', 1 ),
			'lvl_login_security_2fa_failed'             => array( 'wrong_code', 2 ),
			'lvl_login_security_2fa_too_many_attempts'  => array( 'too_many_codes', 1 ),
			'lvl_login_security_2fa_backup_code_used'   => array( 'backup_code_used', 2 ),
			'lvl_login_security_2fa_trusted_device'     => array( 'trusted_device', 1 ),
			'lvl_login_security_2fa_bypassed'           => array( 'sso_bypass', 2 ),
			'lvl_login_security_2fa_login_blocked'      => array( 'login_blocked', 1 ),
			'lvl_login_security_2fa_reset'              => array( 'two_factor_reset', 1 ),
			'lvl_login_security_2fa_unblocked'          => array( 'user_unblocked', 1 ),
		);

		foreach ( $actions as $hook => [ $method, $args ] ) {
			add_action( $hook, array( $this, $method ), 10, $args );
		}
	}

	/**
	 * Register the event definitions (WP Activity Log builds its list lazily and fires this then).
	 */
	public function register_events(): void {
		$this->logger->register_events( $this->events->groups() );
	}

	/**
	 * Add the "Login Security" object to WP Activity Log's filters.
	 *
	 * @param array<string, string> $objects Objects.
	 * @return array<string, string>
	 */
	public function add_object( $objects ): array {
		$objects                   = is_array( $objects ) ? $objects : array();
		$objects[ Events::OBJECT ] = $this->events->object_label();

		return $objects;
	}

	/**
	 * Automatic lockout.
	 *
	 * @param Lockout $lockout Lockout.
	 */
	public function locked_out( $lockout ): void {
		if ( $lockout instanceof Lockout ) {
			$this->logger->log(
				Events::LOCKED_OUT,
				array(
					'LockedIp'          => $lockout->ip,
					'Attempts'          => (string) $lockout->attempts,
					'Reason'            => $lockout->reason->label(),
					'AttemptedUsername' => '' !== $lockout->username ? $lockout->username : '—',
				)
			);
		}
	}

	/**
	 * Permanent block.
	 *
	 * @param Lockout $lockout Lockout.
	 */
	public function blocked_permanently( $lockout ): void {
		if ( $lockout instanceof Lockout ) {
			$this->logger->log(
				Events::BLOCKED_PERMANENTLY,
				array(
					'LockedIp' => $lockout->ip,
					'Note'     => $this->or_dash( $lockout->note ),
				)
			);
		}
	}

	/**
	 * Lockout lifted.
	 *
	 * @param Lockout $lockout Lockout.
	 */
	public function unlocked( $lockout ): void {
		if ( $lockout instanceof Lockout ) {
			$this->logger->log(
				Events::UNLOCKED,
				array(
					'LockedIp'    => $lockout->ip,
					'LockoutType' => $lockout->is_permanent ? __( 'Permanent block', 'lvl-login-security' ) : __( 'Temporary lockout', 'lvl-login-security' ),
				)
			);
		}
	}

	/**
	 * Whitelist entry added.
	 *
	 * @param WhitelistEntry $entry Entry.
	 */
	public function whitelist_added( $entry ): void {
		if ( $entry instanceof WhitelistEntry ) {
			$this->logger->log( Events::WHITELIST_ADDED, $this->whitelist_data( $entry ) );
		}
	}

	/**
	 * Whitelist entry removed.
	 *
	 * @param WhitelistEntry $entry Entry.
	 */
	public function whitelist_removed( $entry ): void {
		if ( $entry instanceof WhitelistEntry ) {
			$this->logger->log( Events::WHITELIST_REMOVED, $this->whitelist_data( $entry ) );
		}
	}

	/**
	 * Whitelist note changed.
	 *
	 * @param WhitelistEntry $entry    Entry with the new note.
	 * @param string         $old_note Previous note.
	 */
	public function whitelist_note_updated( $entry, $old_note = '' ): void {
		if ( $entry instanceof WhitelistEntry ) {
			$this->logger->log(
				Events::WHITELIST_NOTE_CHANGED,
				array(
					'IpRange' => $entry->ip_range,
					'OldNote' => $this->or_dash( (string) $old_note ),
					'NewNote' => $this->or_dash( $entry->note ),
				)
			);
		}
	}

	/**
	 * Settings saved.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $new_value New value.
	 */
	public function settings_updated( $old_value, $new_value ): void {
		foreach ( $this->settings->events( $old_value, $new_value ) as [ $event_id, $data ] ) {
			$this->logger->log( $event_id, $data );
		}
	}

	/**
	 * Method set up or switched.
	 *
	 * @param \WP_User $user     User.
	 * @param string   $method   New method.
	 * @param string   $previous Previous method.
	 */
	public function method_set( $user, $method = '', $previous = '' ): void {
		$this->log_for_user(
			Events::METHOD_SET,
			$user,
			array(
				'Method'         => $this->method_label( (string) $method ),
				'PreviousMethod' => $this->method_label( (string) $previous ),
			)
		);
	}

	/**
	 * Two-factor turned off by the user.
	 *
	 * @param \WP_User $user     User.
	 * @param string   $previous Previous method.
	 */
	public function two_factor_disabled( $user, $previous = '' ): void {
		$this->log_for_user( Events::TWO_FACTOR_DISABLED, $user, array( 'PreviousMethod' => $this->method_label( (string) $previous ) ) );
	}

	/**
	 * Backup codes replaced.
	 *
	 * @param \WP_User $user User.
	 */
	public function backup_codes_regenerated( $user ): void {
		$this->log_for_user( Events::BACKUP_CODES_REGENERATE, $user );
	}

	/**
	 * Remembered devices forgotten.
	 *
	 * @param \WP_User $user User.
	 */
	public function devices_forgotten( $user ): void {
		$this->log_for_user( Events::DEVICES_FORGOTTEN, $user );
	}

	/**
	 * Wrong code at login.
	 *
	 * @param \WP_User $user   User.
	 * @param string   $method Method used.
	 */
	public function wrong_code( $user, $method = '' ): void {
		$this->log_for_user( Events::WRONG_CODE, $user, array( 'Method' => $this->method_label( (string) $method ) ) );
	}

	/**
	 * Too many wrong codes.
	 *
	 * @param \WP_User $user User.
	 */
	public function too_many_codes( $user ): void {
		$this->log_for_user( Events::TOO_MANY_CODES, $user );
	}

	/**
	 * Backup code used to log in.
	 *
	 * @param \WP_User $user      User.
	 * @param int      $remaining Codes left.
	 */
	public function backup_code_used( $user, $remaining = 0 ): void {
		$this->log_for_user( Events::BACKUP_CODE_USED, $user, array( 'CodesLeft' => (string) (int) $remaining ) );
	}

	/**
	 * Code skipped on a remembered device.
	 *
	 * @param \WP_User $user User.
	 */
	public function trusted_device( $user ): void {
		$this->log_for_user( Events::TRUSTED_DEVICE, $user );
	}

	/**
	 * Code skipped for single sign-on.
	 *
	 * @param \WP_User $user   User.
	 * @param string   $source Single sign-on name.
	 */
	public function sso_bypass( $user, $source = '' ): void {
		$this->log_for_user( Events::SSO_BYPASS, $user, array( 'Source' => (string) $source ) );
	}

	/**
	 * Refused for missing the grace period.
	 *
	 * @param \WP_User $user User.
	 */
	public function login_blocked( $user ): void {
		$this->log_for_user( Events::LOGIN_BLOCKED, $user );
	}

	/**
	 * Administrator reset a user's two-factor.
	 *
	 * @param int $user_id Target user ID.
	 */
	public function two_factor_reset( $user_id ): void {
		$this->log_about_user( Events::TWO_FACTOR_RESET, (int) $user_id );
	}

	/**
	 * Administrator unblocked a user.
	 *
	 * @param int $user_id Target user ID.
	 */
	public function user_unblocked( $user_id ): void {
		$this->log_about_user( Events::USER_UNBLOCKED, (int) $user_id );
	}

	/**
	 * Log an event the user did themselves (they may not be logged in yet).
	 *
	 * @param int                   $event_id Event ID.
	 * @param mixed                 $user     User.
	 * @param array<string, string> $data     Extra data.
	 */
	private function log_for_user( int $event_id, $user, array $data = array() ): void {
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$this->logger->log(
			$event_id,
			array_merge(
				array(
					'Username'         => (string) $user->user_login,
					'CurrentUserID'    => $user->ID,
					'CurrentUserRoles' => array_values( (array) $user->roles ),
					'EditUserLink'     => $this->profile_url( $user->ID ),
				),
				$data
			)
		);
	}

	/**
	 * Log an event done to a user by someone else (an administrator or WP-CLI).
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  Target user ID.
	 */
	private function log_about_user( int $event_id, int $user_id ): void {
		$user = get_userdata( $user_id );

		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$data = array(
			'TargetUsername' => (string) $user->user_login,
			'EditUserLink'   => $this->profile_url( $user->ID ),
		);

		if ( defined( 'WP_CLI' ) && WP_CLI && 0 === get_current_user_id() ) {
			$data['Username'] = 'WP-CLI';
		}

		$this->logger->log( $event_id, $data );
	}

	/**
	 * Event data shared by whitelist events.
	 *
	 * @param WhitelistEntry $entry Entry.
	 * @return array<string, string>
	 */
	private function whitelist_data( WhitelistEntry $entry ): array {
		return array(
			'IpRange' => $entry->ip_range,
			'Note'    => $this->or_dash( $entry->note ),
		);
	}

	/**
	 * Readable method name.
	 *
	 * @param string $method "totp", "email", "backup" or "".
	 */
	private function method_label( string $method ): string {
		return match ( $method ) {
			'totp'   => __( 'Authenticator app', 'lvl-login-security' ),
			'email'  => __( 'Email', 'lvl-login-security' ),
			'backup' => __( 'Backup code', 'lvl-login-security' ),
			default  => __( 'None', 'lvl-login-security' ),
		};
	}

	/**
	 * A user's profile screen. Built directly because get_edit_user_link()
	 * returns nothing while nobody is logged in (during login).
	 *
	 * @param int $user_id User ID.
	 */
	private function profile_url( int $user_id ): string {
		return add_query_arg( 'user_id', $user_id, self_admin_url( 'user-edit.php' ) );
	}

	/**
	 * A dash for empty values, so the log doesn't show a blank.
	 *
	 * @param string $value Value.
	 */
	private function or_dash( string $value ): string {
		return '' !== $value ? $value : '—';
	}
}
