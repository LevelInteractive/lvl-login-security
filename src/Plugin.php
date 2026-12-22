<?php
/**
 * Composition root.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity;

use Level\LoginSecurity\ActivityLog\ActivityLogSubscriber;
use Level\LoginSecurity\ActivityLog\Events;
use Level\LoginSecurity\ActivityLog\SettingsChanges;
use Level\LoginSecurity\ActivityLog\WsalLogger;
use Level\LoginSecurity\Admin\AdminPage;
use Level\LoginSecurity\Admin\ProfileTwoFactorLink;
use Level\LoginSecurity\Admin\ScriptModules;
use Level\LoginSecurity\Admin\TwoFactorPage;
use Level\LoginSecurity\Admin\UsersTwoFactorColumn;
use Level\LoginSecurity\Cli\TwoFactorCommand;
use Level\LoginSecurity\Auth\LockoutMessage;
use Level\LoginSecurity\Auth\LockoutScreen;
use Level\LoginSecurity\Auth\LoginGuard;
use Level\LoginSecurity\Auth\UsersEndpointBlocker;
use Level\LoginSecurity\Auth\XmlRpcBlocker;
use Level\LoginSecurity\Cron\Cleanup;
use Level\LoginSecurity\Database\Schema;
use Level\LoginSecurity\Lockout\AttemptRepository;
use Level\LoginSecurity\Lockout\LockoutRepository;
use Level\LoginSecurity\Lockout\LockoutService;
use Level\LoginSecurity\Lockout\LockoutStats;
use Level\LoginSecurity\Network\ClientIp;
use Level\LoginSecurity\Network\IpMatcher;
use Level\LoginSecurity\Network\IpResolver;
use Level\LoginSecurity\Rest\LockoutsController;
use Level\LoginSecurity\Rest\SettingsController;
use Level\LoginSecurity\Rest\StatsController;
use Level\LoginSecurity\Rest\TwoFactorController;
use Level\LoginSecurity\Rest\WhitelistController;
use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Settings\SettingsSanitizer;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\TwoFactor\ChallengeStore;
use Level\LoginSecurity\TwoFactor\CodeVerifier;
use Level\LoginSecurity\TwoFactor\Crypto\KeyRing;
use Level\LoginSecurity\TwoFactor\Crypto\SecretBox;
use Level\LoginSecurity\TwoFactor\Enforcer;
use Level\LoginSecurity\TwoFactor\LoginChallenge;
use Level\LoginSecurity\TwoFactor\Messages;
use Level\LoginSecurity\TwoFactor\Methods\BackupCodes;
use Level\LoginSecurity\TwoFactor\Methods\CodeMailer;
use Level\LoginSecurity\TwoFactor\Methods\EmailMethod;
use Level\LoginSecurity\TwoFactor\Methods\TotpMethod;
use Level\LoginSecurity\TwoFactor\PasswordChangeListener;
use Level\LoginSecurity\TwoFactor\Policy;
use Level\LoginSecurity\TwoFactor\SessionBypass;
use Level\LoginSecurity\TwoFactor\SessionTracker;
use Level\LoginSecurity\TwoFactor\SetupLink;
use Level\LoginSecurity\TwoFactor\SetupService;
use Level\LoginSecurity\TwoFactor\Totp\Totp;
use Level\LoginSecurity\TwoFactor\TrustedDevices;
use Level\LoginSecurity\TwoFactor\UserState;
use Level\LoginSecurity\TwoFactor\WpEngineSignOn;
use Level\LoginSecurity\Update\Updater;
use Level\LoginSecurity\Whitelist\WhitelistRepository;
use Level\LoginSecurity\Whitelist\WhitelistService;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Builds the object graph and registers each component's hooks.
 */
class Plugin {

	/**
	 * Wire everything up. Called once on plugins_loaded.
	 */
	public function register(): void {
		global $wpdb;

		load_plugin_textdomain( 'lvl-login-security', false, dirname( LVL_LOGIN_SECURITY_BASENAME ) . '/languages' );

		$schema = new Schema( $wpdb );
		$schema->maybe_upgrade();

		$clock     = new Clock();
		$matcher   = new IpMatcher();
		$settings  = new Settings( new SettingsSanitizer() );
		$client_ip = new ClientIp( new IpResolver( $matcher, $_SERVER ), $settings );

		$lockouts  = new LockoutRepository( $wpdb, $schema, $clock );
		$attempts  = new AttemptRepository( $wpdb, $schema, $clock );
		$whitelist = new WhitelistService(
			new WhitelistRepository( $wpdb, $schema, $clock ),
			$lockouts,
			$attempts,
			$matcher,
			$clock
		);
		$service   = new LockoutService( $settings, $lockouts, $attempts, $whitelist, $matcher, $clock );
		$stats     = new LockoutStats( $lockouts, $whitelist, $client_ip, $clock );
		$message   = new LockoutMessage();

		$components = array(
			new LoginGuard( $service, $client_ip, $message ),
			new LockoutScreen( $service, $client_ip, $message ),
			new XmlRpcBlocker( $settings ),
			new UsersEndpointBlocker( $settings ),
			new ActivityLogSubscriber( new WsalLogger(), new Events(), new SettingsChanges() ),
			new Cleanup( $lockouts, $attempts, $clock ),
			new SettingsController( $settings ),
			new LockoutsController( $service, $lockouts, $client_ip, $clock ),
			new WhitelistController( $whitelist ),
			new StatsController( $stats ),
			new Updater( LVL_LOGIN_SECURITY_FILE, LVL_LOGIN_SECURITY_VERSION ),
		);

		$setup   = new SetupLink();
		$modules = new ScriptModules( LVL_LOGIN_SECURITY_URL, LVL_LOGIN_SECURITY_VERSION );

		if ( ! $this->two_factor_disabled() ) {
			array_push( $components, ...$this->two_factor_components( $settings, $service, $client_ip, $message, $setup, $modules, $clock ) );
		}

		if ( is_admin() ) {
			$components[] = new AdminPage(
				$settings,
				$stats,
				$client_ip,
				$setup,
				$modules,
				LVL_LOGIN_SECURITY_URL,
				LVL_LOGIN_SECURITY_PATH,
				LVL_LOGIN_SECURITY_VERSION,
				LVL_LOGIN_SECURITY_BASENAME
			);
		}

		foreach ( $components as $component ) {
			$component->register();
		}
	}

	/**
	 * Whether two-factor is switched off in wp-config.php (an emergency switch
	 * for when nobody can log in). Settings stay as they are.
	 */
	private function two_factor_disabled(): bool {
		return defined( 'LVL_LOGIN_SECURITY_DISABLE_2FA' ) && LVL_LOGIN_SECURITY_DISABLE_2FA;
	}

	/**
	 * Build the two-factor components.
	 *
	 * @param Settings       $settings  Plugin settings.
	 * @param LockoutService $lockouts  IP lockout rules.
	 * @param ClientIp       $client_ip Current client IP.
	 * @param LockoutMessage $message   Lockout text.
	 * @param SetupLink      $setup     Setup page link.
	 * @param ScriptModules  $modules   Script module loader.
	 * @param Clock          $clock     Time source.
	 * @return array<int, object> Components with a register() method.
	 */
	private function two_factor_components(
		Settings $settings,
		LockoutService $lockouts,
		ClientIp $client_ip,
		LockoutMessage $message,
		SetupLink $setup,
		ScriptModules $modules,
		Clock $clock
	): array {
		$state    = new UserState();
		$keys     = KeyRing::from_config();
		$totp     = new TotpMethod(
			$state,
			new Totp(),
			new SecretBox( $keys ),
			$clock,
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES )
		);
		$email    = new EmailMethod( $state, $keys, $clock, new CodeMailer() );
		$backup   = new BackupCodes( $state );
		$policy   = new Policy( $settings, $state, $totp, $clock );
		$tracker  = new SessionTracker();
		$bypass   = new SessionBypass( $state, $tracker, $clock, new WpEngineSignOn() );
		$devices  = new TrustedDevices( $state, $keys, $settings, $clock );
		$verifier = new CodeVerifier( $state, $totp, $email, $backup, $settings );
		$messages = new Messages();
		$service  = new SetupService( $settings, $policy, $state, $totp, $email, $backup, $devices );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'lvl-login-security 2fa', new TwoFactorCommand( $policy, $state ) );
		}

		$components = array(
			$tracker,
			$bypass,
			$messages,
			new LoginChallenge(
				$policy,
				new ChallengeStore( $state, $keys, $clock ),
				$verifier,
				$devices,
				$tracker,
				$bypass,
				$messages,
				$lockouts,
				$client_ip,
				$message,
				LVL_LOGIN_SECURITY_URL,
				LVL_LOGIN_SECURITY_PATH,
				LVL_LOGIN_SECURITY_VERSION
			),
			new Enforcer( $policy, $bypass, $setup, $messages, $clock ),
			new PasswordChangeListener( $devices ),
			new TwoFactorController( $service ),
		);

		if ( is_admin() ) {
			$components[] = new TwoFactorPage( $service, $modules, LVL_LOGIN_SECURITY_URL, LVL_LOGIN_SECURITY_PATH, LVL_LOGIN_SECURITY_VERSION );
			$components[] = new UsersTwoFactorColumn( $policy, $state );
			$components[] = new ProfileTwoFactorLink( $policy, $setup );
		}

		return $components;
	}
}
