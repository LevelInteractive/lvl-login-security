<?php
/**
 * Translatable strings used by the admin JavaScript.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Admin;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Script modules can't use wp.i18n, so strings are translated here and passed as data.
 * Placeholders use %s and are filled in by the JS.
 */
class Strings {

	/**
	 * All strings, keyed for the JS.
	 *
	 * @return array<string, string>
	 */
	public function all(): array {
		return array(
			'permanent'          => __( 'Permanent', 'lvl-login-security' ),
			'expired'            => __( 'Expired', 'lvl-login-security' ),
			'noLockouts'         => __( 'No lockouts to show.', 'lvl-login-security' ),
			'noWhitelist'        => __( 'No whitelisted IPs yet.', 'lvl-login-security' ),
			/* translators: 1: current page, 2: total pages. */
			'pageOf'             => __( 'Page %1$s of %2$s', 'lvl-login-security' ),
			'cancel'             => __( 'Cancel', 'lvl-login-security' ),
			'unlockTitle'        => __( 'Unlock this IP?', 'lvl-login-security' ),
			/* translators: %s: IP address. */
			'unlockBody'         => __( '%s will be able to try logging in again, and its failed attempt count is reset.', 'lvl-login-security' ),
			'unlockConfirm'      => __( 'Unlock', 'lvl-login-security' ),
			'permanentTitle'     => __( 'Block this IP permanently?', 'lvl-login-security' ),
			/* translators: %s: IP address. */
			'permanentBody'      => __( '%s will stay blocked from logging in until you unlock it.', 'lvl-login-security' ),
			'permanentConfirm'   => __( 'Make permanent', 'lvl-login-security' ),
			'whitelistTitle'     => __( 'Whitelist this IP?', 'lvl-login-security' ),
			/* translators: %s: IP address. */
			'whitelistBody'      => __( '%s will be unlocked and never locked out again.', 'lvl-login-security' ),
			'whitelistConfirm'   => __( 'Whitelist', 'lvl-login-security' ),
			'unwhitelistTitle'   => __( 'Remove from whitelist?', 'lvl-login-security' ),
			/* translators: %s: IP address or range. */
			'unwhitelistBody'    => __( '%s will be subject to lockouts again.', 'lvl-login-security' ),
			'unwhitelistConfirm' => __( 'Remove', 'lvl-login-security' ),
			/* translators: %s: IP address or range. */
			'unlocked'           => __( '%s unlocked.', 'lvl-login-security' ),
			/* translators: %s: IP address or range. */
			'madePermanent'      => __( '%s is now permanently blocked.', 'lvl-login-security' ),
			/* translators: %s: IP address or range. */
			'blocked'            => __( '%s permanently blocked.', 'lvl-login-security' ),
			/* translators: %s: IP address or range. */
			'whitelisted'        => __( '%s added to the whitelist.', 'lvl-login-security' ),
			/* translators: %s: IP address or range. */
			'unwhitelisted'      => __( '%s removed from the whitelist.', 'lvl-login-security' ),
			/* translators: %s: IP address or range. */
			'noteSaved'          => __( 'Note saved for %s.', 'lvl-login-security' ),
			'settingsSaved'      => __( 'Settings saved.', 'lvl-login-security' ),
			'genericError'       => __( 'Something went wrong. Please try again.', 'lvl-login-security' ),
		);
	}

	/**
	 * Strings for the two-factor page.
	 *
	 * @return array<string, string>
	 */
	public function two_factor(): array {
		return array(
			'cancel'            => __( 'Cancel', 'lvl-login-security' ),
			'genericError'      => __( 'Something went wrong. Please try again.', 'lvl-login-security' ),
			'qrLabel'           => __( 'QR code for your authenticator app', 'lvl-login-security' ),
			'emailSent'         => __( 'Code sent. Check your email.', 'lvl-login-security' ),
			'enabled'           => __( 'Two-factor is on.', 'lvl-login-security' ),
			'codesCopied'       => __( 'Backup codes copied.', 'lvl-login-security' ),
			'copyFailed'        => __( 'Couldn\'t copy. Select the codes and copy them instead.', 'lvl-login-security' ),
			/* translators: 1: site name, 2: username. */
			'fileHeading'       => __( 'Backup codes for %2$s on %1$s. Each code works once.', 'lvl-login-security' ),
			'regenerateTitle'   => __( 'Get new backup codes?', 'lvl-login-security' ),
			'regenerateBody'    => __( 'Your current backup codes will stop working.', 'lvl-login-security' ),
			'regenerateConfirm' => __( 'Get new codes', 'lvl-login-security' ),
			'forgetTitle'       => __( 'Forget all devices?', 'lvl-login-security' ),
			'forgetBody'        => __( 'Every browser will ask for a code at the next login, including this one.', 'lvl-login-security' ),
			'forgetConfirm'     => __( 'Forget all', 'lvl-login-security' ),
			'disableTitle'      => __( 'Turn off two-factor?', 'lvl-login-security' ),
			'disableBody'       => __( 'Logging in will only need your password. Your backup codes and remembered devices are removed.', 'lvl-login-security' ),
			'disableConfirm'    => __( 'Turn off', 'lvl-login-security' ),
		);
	}
}
