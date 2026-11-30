<?php
/**
 * Keeps AI text honest: untrusted text stays inside its frame, and figures the data does not contain are removed.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Guard {

	/** Text from a page or another website, safe to put between data tags. */
	public static function data( $s, $max = 2000 ) {
		$s = wp_strip_all_tags( (string) $s );
		return trim( mb_substr( str_replace( array( '<', '>' ), array( '‹', '›' ), $s ), 0, $max ) );
	}

	/** Numbers as they are compared: 1,200.50 and 1200.5 are the same. @return string[] */
	public static function numbers( $s ) {
		$s = strtr( (string) $s, array( '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9' ) );
		preg_match_all( '/\d+(?:[.,]\d+)*/', $s, $m );
		$out = array();
		foreach ( $m[0] as $n ) {
			$n = preg_replace( '/,(?=\d{3}(?:\D|$))/', '', $n );
			$n = str_replace( ',', '.', $n );
			if ( 1 === substr_count( $n, '.' ) ) {
				$n = rtrim( rtrim( $n, '0' ), '.' );
			}
			$n               = ltrim( $n, '0' );
			$n               = '' === $n || '.' === $n[0] ? '0' . $n : $n;
			$out[ 'n' . $n ] = $n;
		}
		return array_values( $out );
	}

	/** Sentences with a figure that is not in the source are dropped. */
	public static function figures( $text, $source ) {
		$known = array_flip( self::numbers( $source ) );
		$keep  = array();
		foreach ( preg_split( '/(?<=[.!?।])\s+/u', trim( wp_strip_all_tags( (string) $text ) ) ) as $s ) {
			foreach ( self::numbers( $s ) as $n ) {
				if ( ! isset( $known[ $n ] ) ) {
					continue 2;
				}
			}
			$keep[] = $s;
		}
		return trim( implode( ' ', $keep ) );
	}
}
