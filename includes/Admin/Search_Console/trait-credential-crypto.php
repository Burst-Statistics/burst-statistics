<?php
namespace Burst\Admin\Search_Console;

use Burst\Traits\Helper;

defined( 'ABSPATH' ) || die();

/**
 * Shared libsodium encryption for Search Console credential stores.
 */
trait Credential_Crypto {

	use Helper;

	/**
	 * Guards the weak-key fallback warning so it logs at most once per request.
	 */
	private static bool $key_fallback_warned = false;

	/**
	 * Encrypt a value with libsodium (authenticated). Output is base64( nonce . cipher ).
	 * Returns '' when the CSPRNG or libsodium fails, so the caller can fail closed.
	 */
	private function encrypt( string $plaintext ): string {
		try {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $this->key() );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes encrypted credential bytes for storage, not obfuscation.
			return base64_encode( $nonce . $cipher );
		} catch ( \Exception $e ) {
			self::error_log( 'GSC: token encryption failed: ' . $e->getMessage() );
			return '';
		}
	}

	/**
	 * Decrypt a value produced by encrypt(). Returns '' on any failure, which
	 * fails closed rather than throwing.
	 */
	private function decrypt( string $encoded ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes stored ciphertext, not obfuscation.
		$decoded = base64_decode( $encoded, true );
		if ( false === $decoded || strlen( $decoded ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		try {
			$nonce  = substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $this->key() );
			return false === $plain ? '' : $plain;
		} catch ( \Exception ) {
			return '';
		}
	}

	/**
	 * Derive the 32-byte encryption key from a secret kept outside the database
	 * where possible: a dedicated constant, else WordPress' AUTH_KEY (a wp-config
	 * constant on standard installs), else the auth salt as a last resort.
	 *
	 * @throws \SodiumException Throws SodiumException from sodium_crypto_generichash function.
	 */
	private function key(): string {
		if ( defined( 'BURST_GSC_ENCRYPTION_KEY' ) && '' !== (string) BURST_GSC_ENCRYPTION_KEY ) {
			$material = (string) BURST_GSC_ENCRYPTION_KEY;
		} elseif ( defined( 'AUTH_KEY' ) && '' !== (string) AUTH_KEY ) {
			$material = AUTH_KEY;
		} else {
			// wp_salt() persists its salt in the database, so it is weaker against a
			// DB compromise than a wp-config constant. Warn once and fall back.
			if ( ! self::$key_fallback_warned ) {
				self::$key_fallback_warned = true;
				self::error_log( 'GSC: AUTH_KEY is not defined; falling back to wp_salt for token encryption, which is weaker against a database compromise. Define AUTH_KEY or BURST_GSC_ENCRYPTION_KEY in wp-config.php.' );
			}
			$material = wp_salt( 'auth' );
		}
		return sodium_crypto_generichash( $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
