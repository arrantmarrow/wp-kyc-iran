<?php
namespace WPKYC;

/**
 * Authenticated encryption (libsodium secretbox) + blind index (HMAC).
 *
 * The key comes from the WPKYC_KEY constant in wp-config.php (recommended:
 * 64 hex chars) or, if absent, is derived from the WordPress salts. It is
 * never stored in the database.
 */
final class Crypto {

	private static function secret(): string {
		if ( defined( 'WPKYC_KEY' ) && WPKYC_KEY ) {
			return (string) WPKYC_KEY;
		}
		$s = '';
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY' ) as $c ) {
			if ( defined( $c ) ) {
				$s .= constant( $c );
			}
		}
		if ( strlen( $s ) < 32 ) {
			throw new \RuntimeException( 'WPKYC: define WPKYC_KEY in wp-config.php.' );
		}
		return $s;
	}

	private static function enc_key(): string {
		return hash( 'sha256', 'wpkyc-enc|' . self::secret(), true );
	}

	/** Returns nonce||ciphertext (raw bytes). */
	public static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return $nonce . sodium_crypto_secretbox( $plain, $nonce, self::enc_key() );
	}

	public static function decrypt( string $blob ): ?string {
		if ( strlen( $blob ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$nonce = substr( $blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( substr( $blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::enc_key() );
		return false === $plain ? null : $plain;
	}

	public static function encrypt_text( string $plain ): string {
		return base64_encode( self::encrypt( $plain ) );
	}

	public static function decrypt_text( string $b64 ): ?string {
		$raw = base64_decode( $b64, true );
		return false === $raw ? null : self::decrypt( $raw );
	}

	/** Deterministic keyed hash so we can check duplicates without storing plaintext. */
	public static function blind_index( string $value ): string {
		return hash_hmac( 'sha256', $value, 'wpkyc-idx|' . self::secret() );
	}
}
