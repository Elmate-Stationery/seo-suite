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
		// A closing block ends a word: "<h1>Red</h1><p>Oak" is two words.
		$html = preg_replace( '#<(/?(?:address|article|aside|blockquote|br|caption|dd|details|div|dl|dt|figcaption|figure|footer|form|h[1-6]|header|hr|li|main|nav|ol|option|p|pre|section|summary|table|tbody|td|tfoot|th|thead|tr|ul)\b)#i', ' <$1', $html );
		$html = wp_strip_all_tags( $html );
		$html = html_entity_decode( $html, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $html ) );
	}

	public static function word_count( $text ) {
		$text = self::plain( $text );
		if ( '' === $text ) {
			return 0;
		}
		return self::count_words( $text );
	}

	/**
	 * Words in plain text. Vowel signs belong to their letter (Bengali, Hindi, Arabic …); Chinese and Japanese are
	 * counted per character, and scripts written without spaces (Thai, Lao, Khmer, Burmese) by average word length.
	 */
	public static function count_words( $text ) {
		$n     = 0;
		$text  = (string) $text;
		$cjk   = (int) preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $text );
		$dense = (int) preg_match_all( '/[\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $text );
		if ( $cjk ) {
			$text = preg_replace( '/[\p{Han}\p{Hiragana}\p{Katakana}ー]+/u', ' ', $text );
			$n   += $cjk;
		}
		if ( $dense ) {
			$text = preg_replace( '/[\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]+/u', ' ', $text );
			$n   += max( 1, (int) round( $dense / 5 ) );
		}
		return $n + (int) preg_match_all( '/[\p{L}\p{N}][\p{L}\p{M}\p{N}\'’\x{200c}\x{200d}-]*/u', $text );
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
