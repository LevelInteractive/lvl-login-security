<?php
/**
 * Activity log event definitions.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\ActivityLog;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Event IDs (3700–3749, unused by WP Activity Log) and their definitions in
 * WP Activity Log's format: [ID, severity, description, message, metadata,
 * links, object, event type]. Placeholders like %LockedIp% are filled from the
 * event data.
 */
class Events {

	public const LOCKED_OUT              = 3700;
	public const BLOCKED_PERMANENTLY     = 3701;
	public const UNLOCKED                = 3702;
	public const WHITELIST_ADDED         = 3703;
	public const WHITELIST_REMOVED       = 3704;
	public const WHITELIST_NOTE_CHANGED  = 3705;
	public const SETTING_CHANGED         = 3706;
	public const TWO_FACTOR_REQUIRED_OFF = 3707;
	public const XMLRPC_TURNED_ON        = 3708;
	public const METHOD_SET              = 3709;
	public const TWO_FACTOR_DISABLED     = 3710;
	public const BACKUP_CODES_REGENERATE = 3711;
	public const DEVICES_FORGOTTEN       = 3712;
	public const WRONG_CODE              = 3713;
	public const TOO_MANY_CODES          = 3714;
	public const BACKUP_CODE_USED        = 3715;
	public const TRUSTED_DEVICE          = 3716;
	public const SSO_BYPASS              = 3717;
	public const LOGIN_BLOCKED           = 3718;
	public const TWO_FACTOR_RESET        = 3719;
	public const USER_UNBLOCKED          = 3720;

	/**
	 * Object key shown in WP Activity Log's "Object" column.
	 */
	public const OBJECT = 'lvl-login-security';

	/**
	 * Severities (WP Activity Log defines constants with these same values).
	 */
	private const CRITICAL = 'WSAL_CRITICAL';
	private const HIGH     = 'WSAL_HIGH';
	private const MEDIUM   = 'WSAL_MEDIUM';
	private const LOW      = 'WSAL_LOW';

	/**
	 * Object label.
	 */
	public function object_label(): string {
		return __( 'Login Security', 'lvl-login-security' );
	}

	/**
	 * All definitions, grouped for WP Activity Log's event settings.
	 *
	 * @return array<string, array<string, array<int, array<int, mixed>>>>
	 */
	public function groups(): array {
		return array(
			__( 'Level Login Security', 'lvl-login-security' ) => array(
				__( 'Lockouts', 'lvl-login-security' )   => $this->lockouts(),
				__( 'Whitelist', 'lvl-login-security' )  => $this->whitelist(),
				__( 'Settings', 'lvl-login-security' )   => $this->settings(),
				__( 'Two-factor', 'lvl-login-security' ) => $this->two_factor(),
			),
		);
	}

	/**
	 * Lockout events.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function lockouts(): array {
		return array(
			$this->event(
				self::LOCKED_OUT,
				self::HIGH,
				__( 'IP address locked out', 'lvl-login-security' ),
				__( 'Locked out the IP address %LockedIp% after %Attempts% failed login attempts.', 'lvl-login-security' ),
				array(
					__( 'Reason', 'lvl-login-security' ) => '%Reason%',
					__( 'Username tried', 'lvl-login-security' ) => '%AttemptedUsername%',
				),
				'blocked'
			),
			$this->event(
				self::BLOCKED_PERMANENTLY,
				self::HIGH,
				__( 'IP address permanently blocked', 'lvl-login-security' ),
				__( 'Permanently blocked the IP address or range %LockedIp%.', 'lvl-login-security' ),
				array( __( 'Note', 'lvl-login-security' ) => '%Note%' ),
				'blocked'
			),
			$this->event(
				self::UNLOCKED,
				self::MEDIUM,
				__( 'IP address unlocked', 'lvl-login-security' ),
				__( 'Unlocked the IP address or range %LockedIp%.', 'lvl-login-security' ),
				array( __( 'Lockout type', 'lvl-login-security' ) => '%LockoutType%' ),
				'unblocked'
			),
		);
	}

	/**
	 * Whitelist events.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function whitelist(): array {
		return array(
			$this->event(
				self::WHITELIST_ADDED,
				self::HIGH,
				__( 'IP address added to the whitelist', 'lvl-login-security' ),
				__( 'Added %IpRange% to the whitelist. It can no longer be locked out.', 'lvl-login-security' ),
				array( __( 'Note', 'lvl-login-security' ) => '%Note%' ),
				'added'
			),
			$this->event(
				self::WHITELIST_REMOVED,
				self::MEDIUM,
				__( 'IP address removed from the whitelist', 'lvl-login-security' ),
				__( 'Removed %IpRange% from the whitelist.', 'lvl-login-security' ),
				array( __( 'Note', 'lvl-login-security' ) => '%Note%' ),
				'removed'
			),
			$this->event(
				self::WHITELIST_NOTE_CHANGED,
				self::LOW,
				__( 'Whitelist note changed', 'lvl-login-security' ),
				__( 'Changed the whitelist note for %IpRange%.', 'lvl-login-security' ),
				array(
					__( 'Previous note', 'lvl-login-security' ) => '%OldNote%',
					__( 'New note', 'lvl-login-security' ) => '%NewNote%',
				),
				'modified'
			),
		);
	}

	/**
	 * Settings events.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function settings(): array {
		return array(
			$this->event(
				self::SETTING_CHANGED,
				self::MEDIUM,
				__( 'Login Security setting changed', 'lvl-login-security' ),
				__( 'Changed the Login Security setting %Setting%.', 'lvl-login-security' ),
				array(
					__( 'Previous value', 'lvl-login-security' ) => '%OldValue%',
					__( 'New value', 'lvl-login-security' )      => '%NewValue%',
				),
				'modified'
			),
			$this->event(
				self::TWO_FACTOR_REQUIRED_OFF,
				self::CRITICAL,
				__( 'Two-factor requirement turned off', 'lvl-login-security' ),
				__( 'Turned off the requirement for editors and above to use two-factor authentication.', 'lvl-login-security' ),
				array(),
				'disabled'
			),
			$this->event(
				self::XMLRPC_TURNED_ON,
				self::CRITICAL,
				__( 'XML-RPC turned back on', 'lvl-login-security' ),
				__( 'Turned XML-RPC back on. Level Login Security no longer blocks it.', 'lvl-login-security' ),
				array(),
				'enabled'
			),
		);
	}

	/**
	 * Two-factor events.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function two_factor(): array {
		return array(
			$this->event(
				self::METHOD_SET,
				self::MEDIUM,
				__( 'User set up two-factor authentication', 'lvl-login-security' ),
				__( 'Set up two-factor authentication using %Method%.', 'lvl-login-security' ),
				array( __( 'Previous method', 'lvl-login-security' ) => '%PreviousMethod%' ),
				'enabled',
				true
			),
			$this->event(
				self::TWO_FACTOR_DISABLED,
				self::HIGH,
				__( 'User turned off two-factor authentication', 'lvl-login-security' ),
				__( 'Turned off two-factor authentication.', 'lvl-login-security' ),
				array( __( 'Previous method', 'lvl-login-security' ) => '%PreviousMethod%' ),
				'disabled',
				true
			),
			$this->event(
				self::BACKUP_CODES_REGENERATE,
				self::LOW,
				__( 'User generated new backup codes', 'lvl-login-security' ),
				__( 'Generated new two-factor backup codes. The previous codes no longer work.', 'lvl-login-security' ),
				array(),
				'modified',
				true
			),
			$this->event(
				self::DEVICES_FORGOTTEN,
				self::LOW,
				__( 'User forgot remembered devices', 'lvl-login-security' ),
				__( 'Forgot all remembered devices. Every browser will ask for a two-factor code at the next login.', 'lvl-login-security' ),
				array(),
				'removed',
				true
			),
			$this->event(
				self::WRONG_CODE,
				self::MEDIUM,
				__( 'Wrong two-factor code entered', 'lvl-login-security' ),
				__( 'Entered a wrong two-factor code.', 'lvl-login-security' ),
				array( __( 'Method', 'lvl-login-security' ) => '%Method%' ),
				'failed-login',
				true
			),
			$this->event(
				self::TOO_MANY_CODES,
				self::HIGH,
				__( 'Too many wrong two-factor codes', 'lvl-login-security' ),
				__( 'Entered too many wrong two-factor codes and was sent back to the password form.', 'lvl-login-security' ),
				array(),
				'failed-login',
				true
			),
			$this->event(
				self::BACKUP_CODE_USED,
				self::MEDIUM,
				__( 'User logged in with a backup code', 'lvl-login-security' ),
				__( 'Used a two-factor backup code to log in.', 'lvl-login-security' ),
				array( __( 'Backup codes left', 'lvl-login-security' ) => '%CodesLeft%' ),
				'login',
				true
			),
			$this->event(
				self::TRUSTED_DEVICE,
				self::LOW,
				__( 'Two-factor skipped on a remembered device', 'lvl-login-security' ),
				__( 'Logged in without a two-factor code from a remembered device.', 'lvl-login-security' ),
				array(),
				'login',
				true
			),
			$this->event(
				self::SSO_BYPASS,
				self::LOW,
				__( 'Two-factor skipped for single sign-on', 'lvl-login-security' ),
				__( 'Logged in through %Source% without a two-factor code.', 'lvl-login-security' ),
				array(),
				'login',
				true
			),
			$this->event(
				self::LOGIN_BLOCKED,
				self::HIGH,
				__( 'Login refused: two-factor not set up in time', 'lvl-login-security' ),
				__( 'Was refused access because two-factor authentication wasn\'t set up before the grace period ended.', 'lvl-login-security' ),
				array(),
				'blocked',
				true
			),
			$this->event(
				self::TWO_FACTOR_RESET,
				self::HIGH,
				__( 'Two-factor reset for a user', 'lvl-login-security' ),
				__( 'Reset two-factor authentication for the user %TargetUsername%. They must set it up again.', 'lvl-login-security' ),
				array(),
				'modified',
				true
			),
			$this->event(
				self::USER_UNBLOCKED,
				self::MEDIUM,
				__( 'User unblocked for two-factor setup', 'lvl-login-security' ),
				__( 'Unblocked the user %TargetUsername%. They can log in and must set up two-factor first.', 'lvl-login-security' ),
				array(),
				'unblocked',
				true
			),
		);
	}

	/**
	 * Build one definition.
	 *
	 * @param int                   $id        Event ID.
	 * @param string                $severity  Severity.
	 * @param string                $desc      Short description (event settings list).
	 * @param string                $message   Log message.
	 * @param array<string, string> $metadata  Label => placeholder.
	 * @param string                $type      Event type.
	 * @param bool                  $user_link Whether to link to the user's profile.
	 * @return array<int, mixed>
	 */
	private function event( int $id, string $severity, string $desc, string $message, array $metadata, string $type, bool $user_link = false ): array {
		$links = $user_link ? array( __( 'User profile page', 'lvl-login-security' ) => '%EditUserLink%' ) : array();

		return array( $id, $severity, $desc, $message, $metadata, $links, self::OBJECT, $type );
	}
}
