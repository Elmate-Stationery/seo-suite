<?php
/**
 * Prominent word extraction and related-content lookup (powers internal link suggestions).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Indexables;

use SEO_Suite\Database;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Prominent_Words {

	const VERSION = 2;

	private static function stopwords() {
		static $w = null;
		if ( null === $w ) {
			$w = array_flip( explode( ' ', 'a about above after again against all also am an and any are aren t as at be because been before being below between both but by can cannot could did do does doing down during each few for from further had has have having he her here hers herself him himself his how i if in into is it its itself just let me more most my myself no nor not of off on once only or other our ours ourselves out over own same she should so some such than that the their theirs them themselves then there these they this those through to too under until up very was we were what when where which while who whom why will with would you your yours yourself yourselves get got make made one two new use used using like way may might must many much even still well back see say said says need want take also however therefore thus yet can will shall via per etc' ) );
		}
		return $w;
	}

	/** Light English stemmer, good enough to group plurals and common suffixes. */
	public static function stem( $word ) {
		$w = mb_strtolower( $word );
		if ( mb_strlen( $w ) <= 4 ) {
			return $w;
		}
		$rules = array(
			'/ies$/u' => 'y',
			'/(?<=[^aeiou])ing$/u' => '',
			'/(?<=[^aeiou])ed$/u'  => '',
			'/ly$/u'  => '',
			'/(?<=[^s])es$/u' => '',
			'/(?<=[^su])s$/u' => '',
		);
		foreach ( $rules as $pattern => $replacement ) {
			$new = preg_replace( $pattern, $replacement, $w, 1, $count );
			if ( $count && mb_strlen( $new ) >= 3 ) {
				return $new;
			}
		}
		return $w;
	}

	/**
	 * @return array<string,float> stem => weight, highest first.
	 */
	public static function compute( $text, $title = '', $limit = 20 ) {
		$stop  = self::stopwords();
		$freq  = array();
		$parts = array( array( Text::plain( $text ), 1 ), array( Text::plain( $title ), 3 ) );

		foreach ( $parts as $part ) {
			if ( '' === $part[0] ) {
				continue;
			}
			preg_match_all( '/\p{L}[\p{L}\p{M}]{2,}/u', mb_strtolower( $part[0] ), $m );
			foreach ( $m[0] as $word ) {
				if ( isset( $stop[ $word ] ) ) {
					continue;
				}
				$stem = self::stem( $word );
				$freq[ $stem ] = ( isset( $freq[ $stem ] ) ? $freq[ $stem ] : 0 ) + $part[1];
			}
		}
		arsort( $freq );
		$freq = array_slice( $freq, 0, $limit, true );
		$max  = $freq ? max( $freq ) : 1;
		foreach ( $freq as $k => $v ) {
			$freq[ $k ] = round( $v / $max, 4 );
		}
		return $freq;
	}

	public static function store( $indexable_id, array $words ) {
		global $wpdb;
		$t = Database::table( 'prominent_words' );
		$wpdb->delete( $t, array( 'indexable_id' => (int) $indexable_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $words as $stem => $weight ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t,
				array(
					'indexable_id' => (int) $indexable_id,
					'stem'         => mb_substr( (string) $stem, 0, 191 ),
					'weight'       => $weight,
				)
			);
		}
	}

	/**
	 * Related published posts by shared prominent words.
	 *
	 * @param array<string,float> $words   Stems of the current content.
	 * @param int                 $exclude Post id to leave out.
	 * @return array<int,array{id:int,title:string,url:string,score:float}>
	 */
	public static function related( array $words, $exclude = 0, $limit = 8 ) {
		global $wpdb;
		if ( ! $words ) {
			return array();
		}
		$pw = Database::table( 'prominent_words' );
		$ix = Database::table( 'indexables' );

		$stems        = array_map( 'strval', array_keys( $words ) );
		$placeholders = implode( ',', array_fill( 0, count( $stems ), '%s' ) );
		$args         = array_merge( $stems, array( (int) $exclude, (int) $limit ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$sql  = "SELECT i.object_id AS id, SUM(p.weight) AS score FROM `{$pw}` p
			INNER JOIN `{$ix}` i ON i.id = p.indexable_id
			WHERE p.stem IN ({$placeholders}) AND i.object_type = 'post' AND i.post_status = 'publish' AND i.is_public = 1 AND i.object_id <> %d
			GROUP BY i.object_id ORDER BY score DESC LIMIT %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
		// phpcs:enable

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'id'    => (int) $row->id,
				'title' => wp_strip_all_tags( get_the_title( (int) $row->id ) ),
				'url'   => get_permalink( (int) $row->id ),
				'score' => (float) $row->score,
			);
		}
		return $out;
	}
}
