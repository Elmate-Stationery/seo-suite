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
	const SLOTS = array( 'anthropic', 'openai', 'gemini', 'deepseek', 'mistral', 'xai', 'openrouter', 'gsc' );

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
		return self::decrypt( (string) $all[ $provider ] );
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

	public static function set( $provider, $key ) {
		if ( ! in_array( $provider, self::SLOTS, true ) ) {
			return;
		}
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		$key = trim( (string) $key );
		if ( '' === $key ) {
			unset( $all[ $provider ] );
		} else {
			$all[ $provider ] = self::encrypt( $key );
		}
		update_option( self::OPTION, $all, false );
	}

	private static function secret() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|seo-suite-ai', true );
	}

	private static function encrypt( $plain ) {
		if ( function_exists( 'openssl_encrypt' ) && function_exists( 'random_bytes' ) ) {
			try {
				$iv  = random_bytes( 12 );
				$tag = '';
				$ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, $iv, $tag );
				if ( false !== $ct && 16 === strlen( $tag ) ) {
					return 'v1:' . base64_encode( $iv . $tag . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				}
			} catch ( \Exception $e ) {
				// Fall through to the plain encoding below.
			}
		}
		return 'v0:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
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
