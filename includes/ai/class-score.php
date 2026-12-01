<?php
/**
 * Fixed checks for a suggested title or description. They tell whether the text follows the rules; they do not
 * predict rankings or clicks.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Score {

	/**
	 * @param string $kind   title|desc
	 * @param string $text   What searchers would see.
	 * @param array  $facts  kw, source (page text), dups (int|null), other (title to compare a description with).
	 * @return array{passed:int,total:int,checks:array[]}
	 */
	public static function check( $kind, $text, array $facts ) {
		$text  = trim( (string) $text );
		$len   = mb_strlen( $text );
		$out   = array();
		$add   = static function ( $id, $ok, $label ) use ( &$out ) {
			$out[] = array( 'id' => $id, 'ok' => (bool) $ok, 'label' => $label );
		};
		$title = 'title' === $kind;
		list( $min, $max ) = $title ? array( 30, 65 ) : array( 110, 160 );
		/* translators: 1: characters, 2: smallest, 3: largest */
		$add( 'length', $len >= $min && $len <= $max, sprintf( __( 'Length %1$d characters (%2$d to %3$d)', 'seo-suite' ), $len, $min, $max ) );

		$kw = trim( isset( $facts['kw'] ) ? (string) $facts['kw'] : '' );
		if ( '' !== $kw ) {
			$at = mb_stripos( $text, $kw );
			$add( 'keyphrase', false !== $at, __( 'Contains the focus keyphrase', 'seo-suite' ) );
			if ( $title ) {
				$add( 'early', false !== $at && $at <= 25, __( 'Keyphrase near the start', 'seo-suite' ) );
			}
		}
		if ( isset( $facts['dups'] ) ) {
			$add( 'unique', 0 === (int) $facts['dups'], __( 'Not used on another page', 'seo-suite' ) );
		}
		if ( ! $title && ! empty( $facts['other'] ) ) {
			$add( 'differs', 0 !== strcasecmp( $text, (string) $facts['other'] ), __( 'Differs from the title', 'seo-suite' ) );
		}

		$words = array();
		preg_match_all( '/[\p{L}\p{M}\p{N}]{4,}/u', mb_strtolower( $text ), $m );
		foreach ( $m[0] as $w ) {
			$words[ $w ] = ( isset( $words[ $w ] ) ? $words[ $w ] : 0 ) + 1;
		}
		$add( 'repeat', ! $words || max( $words ) <= ( $title ? 2 : 3 ), __( 'No word is repeated too often', 'seo-suite' ) );
		preg_match_all( '/\b[A-Z]{5,}\b/', $text, $caps );
		$loud = count( $caps[0] ) > 1 || preg_match( '/!!|\?\?/', $text ) || preg_match( "/you won.t believe|shocking|must.see|guaranteed|no\\.? ?1\\b|#1\\b|\\bbest (price )?ever\\b/i", $text );
		$add( 'calm', ! $loud, __( 'No shouting, clickbait or unproven claims', 'seo-suite' ) );

		if ( isset( $facts['source'] ) ) {
			$known = array_flip( Guard::numbers( $facts['source'] ) );
			$bad   = array();
			foreach ( Guard::numbers( $text ) as $n ) {
				if ( ! isset( $known[ $n ] ) ) {
					$bad[] = $n;
				}
			}
			/* translators: %s: numbers */
			$add( 'figures', ! $bad, $bad ? sprintf( __( 'Figures that are not on the page: %s', 'seo-suite' ), implode( ', ', $bad ) ) : __( 'Every figure is on the page', 'seo-suite' ) );
		}
		$passed = 0;
		foreach ( $out as $c ) {
			$passed += $c['ok'] ? 1 : 0;
		}
		return array( 'passed' => $passed, 'total' => count( $out ), 'checks' => $out );
	}

	/** Better first: figures that are not on the page weigh most, then the share of passed checks. */
	public static function better( array $a, array $b ) {
		$v = static function ( array $s ) {
			$n = $s['total'] ? $s['passed'] / $s['total'] : 0;
			foreach ( $s['checks'] as $c ) {
				if ( 'figures' === $c['id'] && ! $c['ok'] ) {
					$n -= 1;
				}
			}
			return $n;
		};
		return $v( $b ) <=> $v( $a );
	}
}
