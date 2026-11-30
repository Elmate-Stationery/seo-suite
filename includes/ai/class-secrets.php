<?php
/**
 * API key storage. Keys never live in the exported settings option.
 *
 * Priority: constant in wp-config.php (SEO_SUITE_ANTHROPIC_KEY / SEO_SUITE_OPENAI_KEY),
 * then the encrypted value saved in the database.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Secrets {

	const OPTION    = 'seo_suite_ai_secrets';
	const PROVIDERS = array( 'anthropic', 'openai', 'gemini', 'deepseek', 'mistral', 'xai', 'openrouter' );

	/** Every secret the plugin can store: AI providers plus the Search Console service account. */
	const SLOTS = array( 'anthropic', 'openai', 'gemini', 'deepseek', 'mistral', 'xai', 'openrouter', 'gsc', 'dataforseo' );

	private static function constant_name( $provider ) {
		return 'SEO_SUITE_' . strtoupper( $provider ) . '_KEY';
	}

	private static function from_constant( $provider ) {
		$name = self::constant_name( $provider );
		if ( defined( $name ) && is_string( constant( $name ) ) ) {
			return trim( (string) constant( $name ) );
		}
		return '';
	}

	public static function get( $provider ) {
		if ( ! in_array( $provider, self::SLOTS, true ) ) {
			return '';
		}
		$const = self::from_constant( $provider );
		if ( '' !== $const ) {
			return $const;
		}
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) || empty( $all[ $provider ] ) ) {
			return '';
		}
		$plain = self::decrypt( (string) $all[ $provider ] );
		// Version 0.8.0 could fall back to plain base64. Encrypt such a key as soon as that is possible.
		if ( '' !== $plain && 0 === strpos( (string) $all[ $provider ], 'v0:' ) ) {
			$safe = self::encrypt( $plain );
			if ( '' !== $safe ) {
				$all[ $provider ] = $safe;
				update_option( self::OPTION, $all, false );
			}
		}
		return $plain;
	}

	public static function has( $provider ) {
		return '' !== self::get( $provider );
	}

	/** @return string constant|database|none */
	public static function source( $provider ) {
		if ( '' !== self::from_constant( $provider ) ) {
			return 'constant';
		}
		return '' !== self::get( $provider ) ? 'database' : 'none';
	}

	/** Last four characters only, for the settings screen. */
	public static function hint( $provider ) {
		$key = self::get( $provider );
		if ( 'gsc' === $provider ) {
			$j = json_decode( $key, true );
			return is_array( $j ) && ! empty( $j['client_email'] ) ? (string) $j['client_email'] : ( '' !== $key ? '••••' : '' );
		}
		return strlen( $key ) > 8 ? '••••' . substr( $key, -4 ) : ( '' !== $key ? '••••' : '' );
	}

	/**
	 * Save (or with an empty key, remove) a secret.
	 *
	 * @return true|\WP_Error Error when the server can't encrypt; nothing is stored then.
	 */
	public static function set( $provider, $key ) {
		if ( ! in_array( $provider, self::SLOTS, true ) ) {
			return new \WP_Error( 'seo_suite_ai_badslot', __( 'Unknown AI provider.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		$key = trim( (string) $key );
		if ( '' === $key ) {
			unset( $all[ $provider ] );
		} else {
			$safe = self::encrypt( $key );
			if ( '' === $safe ) {
				return new \WP_Error(
					'seo_suite_ai_noencrypt',
					sprintf( /* translators: %s: constant name */ __( 'This server cannot encrypt the key (the PHP OpenSSL extension is missing), so it was not saved. Add it to wp-config.php as the constant %s instead.', 'seo-suite' ), self::constant_name( $provider ) ),
					array( 'status' => 400 )
				);
			}
			$all[ $provider ] = $safe;
		}
		update_option( self::OPTION, $all, false );
		return true;
	}

	private static function secret() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|seo-suite-ai', true );
	}

	/** Encrypted value, or '' when this server can't encrypt. */
	private static function encrypt( $plain ) {
		/** Filter: return false to act as if the server had no usable encryption. */
		if ( apply_filters( 'seo_suite_ai_can_encrypt', function_exists( 'openssl_encrypt' ) && function_exists( 'random_bytes' ) ) && function_exists( 'openssl_encrypt' ) ) {
			try {
				$iv  = random_bytes( 12 );
				$tag = '';
				$ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, $iv, $tag );
				if ( false !== $ct && 16 === strlen( $tag ) ) {
					return 'v1:' . base64_encode( $iv . $tag . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				}
			} catch ( \Exception $e ) {
				return '';
			}
		}
		return '';
	}

	private static function decrypt( $stored ) {
		if ( 0 === strpos( $stored, 'v1:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			if ( false === $raw || strlen( $raw ) < 29 ) {
				return '';
			}
			$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
			return false === $plain ? '' : $plain;
		}
		if ( 0 === strpos( $stored, 'v0:' ) ) {
			$plain = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			return false === $plain ? '' : $plain;
		}
		return '';
	}
}
