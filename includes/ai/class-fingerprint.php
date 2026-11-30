<?php
/**
 * Cheap, deterministic "did this page really change?" check. No AI involved.
 *
 * A fingerprint keeps a hash of the readable text plus a small sketch of its words,
 * so typo fixes, formatting and stock updates can be told apart from a rewrite.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Fingerprint {

	const SKETCH = 96;

	/** Readable text of a post: body plus page-builder and custom-field text. */
	public static function text( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}
		$extra = (string) apply_filters( 'seo_suite_extra_content', '', $post );
		return trim( Text::plain( $post->post_content ) . ( '' !== trim( $extra ) ? ' ' . Text::plain( $extra ) : '' ) );
	}

	/** @return array{t:string,h:string,n:int,w:int[]} */
	public static function of( $post ) {
		$post = get_post( $post );
		return self::make( $post ? (string) $post->post_title : '', $post ? self::text( $post ) . ' ' . Text::plain( $post->post_excerpt ) : '' );
	}

	public static function make( $title, $text ) {
		$title = self::normal( wp_strip_all_tags( $title ) );
		$text  = self::normal( $text );
		$words = '' === $text ? array() : explode( ' ', $text );
		$count = count( $words );
		// Word pairs, so reordering a page counts as a change.
		$set = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$set[ crc32( $words[ $i ] . ( isset( $words[ $i + 1 ] ) ? ' ' . $words[ $i + 1 ] : '' ) ) ] = true;
		}
		$hashes = array_keys( $set );
		sort( $hashes );
		return array(
			't' => $title,
			'h' => md5( $text ),
			'n' => $count,
			'w' => array_slice( $hashes, 0, self::SKETCH ),
		);
	}

	private static function normal( $s ) {
		return trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower( (string) $s ) ) );
	}

	/**
	 * Compare two fingerprints.
	 *
	 * @return string none|minor|major
	 */
	public static function compare( $a, $b ) {
		if ( ! is_array( $a ) || ! is_array( $b ) || ! isset( $a['h'], $b['h'] ) ) {
			return 'none';
		}
		if ( $a['h'] === $b['h'] && $a['t'] === $b['t'] ) {
			return 'none';
		}
		if ( $a['t'] !== $b['t'] && self::overlap( explode( ' ', $a['t'] ), explode( ' ', $b['t'] ) ) < 0.5 ) {
			return 'major';
		}
		if ( $a['h'] === $b['h'] ) {
			return 'minor';
		}
		$big = max( $a['n'], $b['n'] );
		$dif = abs( $a['n'] - $b['n'] );
		if ( $dif >= 15 && $dif > 0.2 * $big ) {
			return 'major';
		}
		return self::similarity( $a, $b ) < self::floor( $big ) ? 'major' : 'minor';
	}

	/** One changed word touches two word pairs, so short texts need a lower bar. */
	private static function floor( $words ) {
		return $words < 12 ? 0.3 : ( $words < 40 ? 0.6 : 0.75 );
	}

	/** Estimated share of word pairs two pages have in common (0 to 1). */
	public static function similarity( array $a, array $b ) {
		$merged = array_unique( array_merge( $a['w'], $b['w'] ) );
		if ( ! $merged ) {
			return 1.0;
		}
		sort( $merged );
		$merged = array_slice( $merged, 0, self::SKETCH );
		$both   = array_intersect( $merged, $a['w'], $b['w'] );
		return count( $both ) / count( $merged );
	}

	private static function overlap( array $a, array $b ) {
		$all = array_unique( array_merge( $a, $b ) );
		return $all ? count( array_intersect( array_unique( $a ), $b ) ) / count( $all ) : 1.0;
	}
}
