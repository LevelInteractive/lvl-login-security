<?php
/**
 * Authenticated encryption for secrets stored in the database.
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
 * Encrypts with libsodium secretbox (XSalsa20-Poly1305). WordPress bundles sodium_compat, so it
 * works even where the sodium extension is missing.
 */
class SecretBox {

	/**
	 * Prefix identifying the format, so it can change later.
	 */
	private const PREFIX = 'v1:';

	/**
	 * Constructor.
	 *
	 * @param KeyRing $keys Key derivation.
	 */
	public function __construct( private readonly KeyRing $keys ) {}

	/**
	 * Encrypt a value.
	 *
	 * @param string $plaintext Secret.
	 */
	public function encrypt( #[\SensitiveParameter] string $plaintext ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $this->keys->key( 'secretbox' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a value, or null when it is malformed, tampered with, or was
	 * encrypted with a different key.
	 *
	 * @param string $payload Output of encrypt().
	 */
	public function decrypt( string $payload ): ?string {
		if ( ! str_starts_with( $payload, self::PREFIX ) ) {
			return null;
		}

		$raw = base64_decode( substr( $payload, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$nonce     = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$encrypted = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		try {
			$plaintext = sodium_crypto_secretbox_open( $encrypted, $nonce, $this->keys->key( 'secretbox' ) );
		} catch ( \SodiumException ) {
			return null;
		}

		return false === $plaintext ? null : $plaintext;
	}
}
