<?php
/**
 * Small text helpers shared by front end, analysis and importers.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Text {

	/** Strip shortcodes/tags/entities and collapse whitespace. */
	public static function plain( $html ) {
		$html = strip_shortcodes( (string) $html );
		$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', ' ', $html );
		$html = wp_strip_all_tags( $html );
		$html = html_entity_decode( $html, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $html ) );
	}

	public static function word_count( $text ) {
		$text = self::plain( $text );
		if ( '' === $text ) {
			return 0;
		}
		return preg_match_all( '/[\p{L}\p{N}\'’-]+/u', $text, $m );
	}

	public static function truncate( $text, $length ) {
		$text = self::plain( $text );
		if ( mb_strlen( $text ) <= $length ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $length );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > $length * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " ,.;:-" ) . '…';
	}

	/** Clean a title/description template or value coming from user input. */
	public static function template( $value ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) );
	}

	/** Reading time in whole minutes (min 1), 200 wpm. */
	public static function reading_minutes( $text ) {
		return max( 1, (int) ceil( self::word_count( $text ) / 200 ) );
	}
}
