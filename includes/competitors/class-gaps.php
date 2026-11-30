<?php
/**
 * Compares what competitors cover with what we cover. Plain counting, no AI.
 * "Missing" always means: not found in the pages that were read.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Competitors;

use SEO_Suite\Evidence\Opportunities;

defined( 'ABSPATH' ) || exit;

final class Gaps {

	const MAX = 60;

	public static function refresh() {
		$since = Store::now();
		$comps = array();
		foreach ( Store::all( 'active' ) as $c ) {
			$comps[ $c['id'] ] = $c;
		}
		if ( $comps && self::own_count() ) {
			self::create( $comps );
			self::improve( $comps );
			self::watch( $comps );
			self::prices( $comps );
		}
		self::merge();
		Opportunities::expire( 'competitor', $since );
	}

	private static function own_count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT url_id) FROM `' . Store::t( 'comp_terms' ) . '` WHERE comp_id = 0' ); // phpcs:ignore WordPress.DB
	}

	private static function in( array $ids ) {
		return implode( ',', array_map( 'intval', $ids ) );
	}

	/** Our words: a phrase counts as covered when every word of it is in one of our titles or headings together. */
	private static function covered( $term ) {
		static $own = null;
		if ( null === $own || defined( 'SEO_SUITE_TESTS' ) ) {
			global $wpdb;
			$own = array();
			// phpcs:ignore WordPress.DB
			foreach ( (array) $wpdb->get_results( 'SELECT url_id, term FROM `' . Store::t( 'comp_terms' ) . '` WHERE comp_id = 0 AND loc & ' . Keywords::STRONG . " AND term NOT LIKE '% %'", ARRAY_A ) as $r ) {
				$own[ $r['term'] ][ $r['url_id'] ] = true;
			}
		}
		$hit = null;
		foreach ( explode( ' ', $term ) as $w ) {
			$s   = Keywords::singular( $w );
			$ids = ( isset( $own[ $w ] ) ? $own[ $w ] : array() ) + ( isset( $own[ $s ] ) ? $own[ $s ] : array() );
			$hit = null === $hit ? $ids : array_intersect_key( $hit, $ids );
			if ( ! $hit ) {
				return array();
			}
		}
		return array_keys( (array) $hit );
	}

	private static function examples( $term, array $comps, $n = 5 ) {
		$out = array();
		foreach ( Keywords::pages( $term, 0, 40 ) as $p ) {
			if ( isset( $comps[ $p['comp'] ] ) ) {
				$out[] = array( 'competitor' => $comps[ $p['comp'] ]['name'], 'url' => $p['url'], 'title' => $p['title'], 'where' => $p['where'], 'words' => $p['words'] );
			}
			if ( count( $out ) >= $n ) {
				break;
			}
		}
		return $out;
	}

	/** Subjects several competitor pages are about and none of ours is. */
	private static function create( array $comps ) {
		global $wpdb;
		$t = Store::t( 'comp_terms' );
		$x = Store::t( 'comp_urls' );
		// phpcs:ignore WordPress.DB
		$rows = (array) $wpdb->get_results( "SELECT k.term, COUNT(*) n, COUNT(DISTINCT k.comp_id) c FROM `{$t}` k INNER JOIN `{$x}` x ON x.id = k.url_id AND x.state = 'live' WHERE k.comp_id IN (" . self::in( array_keys( $comps ) ) . ") AND k.loc & 3 AND k.term LIKE '% %' GROUP BY k.term HAVING n >= 2 ORDER BY c DESC, n DESC LIMIT 1500", ARRAY_A );
		$v    = Keywords::vocabulary();
		$done = array();
		foreach ( $rows as $r ) {
			$term = $r['term'];
			if ( isset( $v['phrase'][ $term ] ) && self::has( $term ) ) {
				continue;
			}
			// About our business: shares a word with what we already target.
			$near = 0;
			foreach ( explode( ' ', $term ) as $w ) {
				$near += isset( $v['word'][ $w ] ) || isset( $v['word'][ Keywords::singular( $w ) ] ) ? 1 : 0;
			}
			if ( ! $near || self::covered( $term ) || self::has( $term ) ) {
				continue;
			}
			foreach ( $done as $d ) {
				if ( false !== strpos( ' ' . $d . ' ', ' ' . $term . ' ' ) || false !== strpos( ' ' . $term . ' ', ' ' . $d . ' ' ) ) {
					continue 2;
				}
			}
			$done[] = $term;
			$ex     = self::examples( $term, $comps );
			$prio   = 1;
			foreach ( $ex as $e ) {
				foreach ( $comps as $c ) {
					$prio = $c['name'] === $e['competitor'] ? max( $prio, $c['priority'] ) : $prio;
				}
			}
			$data = Keywords::own_data( $term );
			Opportunities::add(
				'competitor',
				'create',
				$term,
				array(
					'key'      => $term,
					'score'    => 10 * $r['c'] + min( 10, $r['n'] ) + 3 * $prio + ( $data ? min( 30, $data['impressions'] / 20 ) : 0 ),
					'evidence' => array( 'pages' => (int) $r['n'], 'competitors' => (int) $r['c'], 'examples' => $ex, 'intent' => Keywords::intent( $term ), 'gsc' => $data, 'why' => __( 'Competitors have pages about this. It was not found in the titles and headings of our published pages.', 'seo-suite' ) ),
				)
			);
			if ( count( $done ) >= self::MAX ) {
				break;
			}
		}
	}

	private static function has( $term ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM `' . Store::t( 'comp_terms' ) . '` WHERE comp_id = 0 AND term = %s AND loc & ' . Keywords::STRONG . ' LIMIT 1', $term ) ); // phpcs:ignore WordPress.DB
	}

	/** Parts of a subject that matching competitor pages treat in their headings and our page does not mention. */
	private static function improve( array $comps ) {
		global $wpdb;
		$t   = Store::t( 'comp_terms' );
		$in  = self::in( array_keys( $comps ) );
		$ids = (array) $wpdb->get_col( "SELECT DISTINCT url_id FROM `{$t}` WHERE comp_id = 0 ORDER BY url_id DESC LIMIT 1500" ); // phpcs:ignore WordPress.DB
		$n   = 0;
		foreach ( $ids as $id ) {
			$kw = Keywords::norm( \SEO_Suite\Meta::post( (int) $id, 'focuskw' ) );
			$kw = '' !== $kw ? $kw : Keywords::norm( wp_strip_all_tags( get_the_title( (int) $id ) ) );
			if ( '' === $kw || false === strpos( $kw, ' ' ) || str_word_count( $kw ) > 5 ) {
				continue;
			}
			// phpcs:disable WordPress.DB
			$pages = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT url_id FROM `{$t}` WHERE comp_id IN ({$in}) AND term = %s AND loc & 19 LIMIT 30", mb_substr( $kw, 0, 120 ) ) );
			if ( count( $pages ) < 2 ) {
				continue;
			}
			$p    = self::in( $pages );
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.term, COUNT(DISTINCT k.url_id) n FROM `{$t}` k WHERE k.url_id IN ({$p}) AND k.comp_id > 0 AND k.loc & 4 AND k.term LIKE %s AND NOT EXISTS ( SELECT 1 FROM `{$t}` o WHERE o.comp_id = 0 AND o.url_id = %d AND o.term = k.term ) GROUP BY k.term HAVING n >= 2 ORDER BY n DESC LIMIT 60", '% %', $id ), ARRAY_A );
			// phpcs:enable
			if ( ! $rows ) {
				continue;
			}
			$text = ' ' . Products::plain( \SEO_Suite\AI\Fingerprint::text( (int) $id ) ) . ' ';
			$miss = array();
			foreach ( $rows as $r ) {
				if ( false !== strpos( $text, ' ' . $r['term'] ) ) {
					continue;
				}
				foreach ( $miss as $m ) {
					if ( false !== strpos( $m['term'], $r['term'] ) || false !== strpos( $r['term'], $m['term'] ) ) {
						continue 2;
					}
				}
				$miss[] = array( 'term' => $r['term'], 'pages' => (int) $r['n'] );
			}
			if ( count( $miss ) < 3 ) {
				continue;
			}
			$miss = array_slice( $miss, 0, 12 );
			$data = Keywords::own_data( $kw );
			Opportunities::add(
				'competitor',
				'improve',
				wp_strip_all_tags( get_the_title( (int) $id ) ),
				array(
					'type'     => 'post',
					'id'       => (int) $id,
					'key'      => 'topics',
					'score'    => 8 + 2 * count( $miss ) + count( $pages ) + ( $data ? min( 30, $data['impressions'] / 20 ) : 0 ),
					'evidence' => array( 'keyword' => $kw, 'missing' => $miss, 'examples' => self::examples( $kw, $comps ), 'gsc' => $data, 'why' => __( 'Headings several competitor pages share on this subject. Our page does not mention them.', 'seo-suite' ) ),
				)
			);
			if ( ++$n >= self::MAX ) {
				break;
			}
		}
	}

	/** Two of our pages aim at the same phrase. */
	private static function merge() {
		global $wpdb;
		$x    = \SEO_Suite\Database::table( 'indexables' );
		$sets = array();
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( "SELECT object_id, primary_focus_keyword kw FROM `{$x}` WHERE object_type = 'post' AND post_status = 'publish' AND primary_focus_keyword <> '' LIMIT 20000", ARRAY_A ) as $r ) {
			$sets[ Keywords::norm( $r['kw'] ) ][] = (int) $r['object_id'];
		}
		foreach ( $sets as $kw => $ids ) {
			$ids = array_values( array_unique( $ids ) );
			if ( '' === (string) $kw || count( $ids ) < 2 ) {
				continue;
			}
			sort( $ids );
			$data = Keywords::own_data( $kw );
			$list = array();
			foreach ( array_slice( $ids, 0, 6 ) as $i ) {
				$list[] = array( 'id' => $i, 'title' => wp_strip_all_tags( get_the_title( $i ) ), 'url' => (string) get_permalink( $i ), 'edit' => (string) get_edit_post_link( $i, 'raw' ) );
			}
			Opportunities::add( 'competitor', 'merge', (string) $kw, array( 'key' => $kw . implode( ',', $ids ), 'score' => 6 + 2 * count( $ids ) + ( $data ? min( 30, $data['impressions'] / 20 ) : 0 ), 'evidence' => array( 'pages' => $list, 'gsc' => $data, 'why' => __( 'Several of our pages have the same focus keyword. Check whether they compete before merging them.', 'seo-suite' ) ) ) );
		}
	}

	/** New competitor pages on a subject we already cover. */
	private static function watch( array $comps ) {
		global $wpdb;
		$t = Store::t( 'comp_changes' );
		$x = Store::t( 'comp_urls' );
		// phpcs:ignore WordPress.DB
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.comp_id, c.url_id, c.after_v, x.url FROM `{$t}` c INNER JOIN `{$x}` x ON x.id = c.url_id WHERE c.kind IN ('new_page','new_product','new_category') AND c.created_at > %s ORDER BY c.id DESC LIMIT 300", Store::now( -14 * DAY_IN_SECONDS ) ), ARRAY_A );
		$n    = 0;
		foreach ( $rows as $r ) {
			if ( ! isset( $comps[ $r['comp_id'] ] ) || ! Keywords::relevant( $r['after_v'] ) ) {
				continue;
			}
			Opportunities::add( 'competitor', 'monitor', $r['after_v'], array( 'comp' => $r['comp_id'], 'key' => $r['url'], 'score' => 3 * $comps[ $r['comp_id'] ]['priority'], 'evidence' => array( 'examples' => array( array( 'competitor' => $comps[ $r['comp_id'] ]['name'], 'url' => $r['url'], 'title' => $r['after_v'] ) ), 'why' => __( 'New competitor page on a subject we already target.', 'seo-suite' ) ) ) );
			if ( ++$n >= 30 ) {
				break;
			}
		}
	}

	/** Same product, same currency, clearly cheaper elsewhere. */
	private static function prices( array $comps ) {
		global $wpdb;
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$t = Store::t( 'comp_products' );
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( "SELECT p.*, x.url FROM `{$t}` p LEFT JOIN `" . Store::t( 'comp_urls' ) . "` x ON x.id = p.url_id WHERE p.own_id > 0 AND p.state = 'live' AND p.price > 0 AND p.is_dynamic = 0 AND p.own_by <> 'name' LIMIT 2000", ARRAY_A ) as $r ) {
			$own = wc_get_product( (int) $r['own_id'] );
			$our = $own ? (float) $own->get_price() : 0;
			if ( ! isset( $comps[ $r['comp_id'] ] ) || $our <= 0 || get_woocommerce_currency() !== $r['currency'] || (float) $r['price'] > 0.95 * $our ) {
				continue;
			}
			$pct = (int) round( 100 * ( 1 - (float) $r['price'] / $our ) );
			Opportunities::add( 'competitor', 'price', $own->get_name(), array( 'type' => 'post', 'id' => (int) $r['own_id'], 'comp' => $r['comp_id'], 'key' => 'price' . $r['id'], 'score' => min( 30, $pct ), 'evidence' => array( 'ours' => $our, 'theirs' => (float) $r['price'], 'currency' => $r['currency'], 'percent' => $pct, 'matched_by' => $r['own_by'], 'examples' => array( array( 'competitor' => $comps[ $r['comp_id'] ]['name'], 'url' => $r['url'], 'title' => $r['name'] ) ), 'why' => __( 'The competitor lists this product at a lower price. Shipping and taxes are not compared.', 'seo-suite' ) ) ) );
		}
	}
}
