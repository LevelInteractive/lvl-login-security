<?php
/**
 * Purpose-specific keys.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor\Crypto;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Derives a separate 32-byte key for each purpose (encryption, code hashing,
 * device tokens) from one master secret.
 *
 * The master secret comes from wp-config.php (LVL_LOGIN_SECURITY_2FA_KEY, or the
 * AUTH salts), never from the database, so a database leak alone doesn't expose
 * authenticator secrets. Changing it makes stored authenticator secrets unreadable:
 * those users are still asked for a code and must use a backup code (then set up
 * their app again) or be reset by an administrator.
 */
class KeyRing {

	/**
	 * Constructor.
	 *
	 * @param string $master Master secret.
	 */
	public function __construct( #[\SensitiveParameter] private readonly string $master ) {}

	/**
	 * Build from wp-config.php.
	 */
	public static function from_config(): self {
		$master = defined( 'LVL_LOGIN_SECURITY_2FA_KEY' ) && '' !== (string) LVL_LOGIN_SECURITY_2FA_KEY
			? (string) LVL_LOGIN_SECURITY_2FA_KEY
			: wp_salt( 'auth' );

		return new self( $master );
	}

	/**
	 * A 32-byte binary key for one purpose.
	 *
	 * @param string $purpose Purpose label, e.g. "secretbox".
	 */
	public function key( string $purpose ): string {
		return hash_hmac( 'sha256', 'lvl-login-security|' . $purpose, $this->master, true );
	}

	/**
	 * Keyed hash (hex) of a value, for storing short-lived codes and tokens.
	 *
	 * @param string $purpose Purpose label.
	 * @param string $value   Value to hash.
	 */
	public function hash( string $purpose, string $value ): string {
		return hash_hmac( 'sha256', $value, $this->key( $purpose ) );
	}
}
