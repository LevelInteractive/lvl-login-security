<?php
/**
 * Sends one-time codes by email.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor\Methods;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Plain-text email through wp_mail(), so SMTP plugins apply.
 */
class CodeMailer {

	/**
	 * Send a code.
	 *
	 * @param string $email   Recipient.
	 * @param string $code    One-time code.
	 * @param int    $minutes Minutes until the code expires.
	 */
	public function send( string $email, string $code, int $minutes ): bool {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: 1: site name, 2: code. */
			__( '[%1$s] Your login code: %2$s', 'lvl-login-security' ),
			$site,
			$code
		);

		$message = sprintf(
			/* translators: 1: code, 2: minutes until it expires, 3: site URL. */
			__( "Your login code is: %1\$s\n\nIt expires in %2\$d minutes and can only be used once.\n\nIf you didn't just try to log in to %3\$s, someone may know your password. Change it as soon as possible.", 'lvl-login-security' ),
			$code,
			$minutes,
			home_url( '/' )
		);

		return wp_mail( $email, $subject, $message );
	}
}
