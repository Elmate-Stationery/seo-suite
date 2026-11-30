<?php
/**
 * Phrases observed on pages: which words a page uses and where. This says nothing about rankings or search volume.
 * Competitor ID 0 is our own site.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Competitors;

use SEO_Suite\AI\Fingerprint;
use SEO_Suite\Crawl\Page_Parser;
use SEO_Suite\Database;
use SEO_Suite\Meta;

defined( 'ABSPATH' ) || exit;

final class Keywords {

	const TITLE  = 1;
	const H1     = 2;
	const H2     = 4;
	const META   = 8;
	const SLUG   = 16;
	const BODY   = 32;
	const ANCHOR = 64;

	const WEIGHT = array( 1 => 6, 2 => 5, 4 => 3, 8 => 2, 16 => 3, 32 => 1, 64 => 2 );
	const STRONG = 23; // Title, H1, H2 or slug.
	const KEEP   = 40;
	const OWN    = 'seo_suite_own_terms';

	/** Common words of English, Bengali, German, French, Spanish, Italian, Portuguese and Dutch. */
	const STOP = 'a about above after again all also am an and any are as at be because been before being below between both but by can cannot could did do does doing down each few for from further had has have having he her here him his how i if in into is it its just let me more most my no nor not now of off on once only or other our out over own per same she should so some such than that the their them then there these they this those through to too under until up us very via was we were what when where which while who whom why will with would you your '
		. 'এ এই এবং ও কি কী কে কেন কিন্তু তা তার তাই যা যে যদি থেকে জন্য সাথে সঙ্গে করে করা করতে করুন হয় হবে হচ্ছে আর বা না একটি একটা আমরা আমাদের আপনি আপনার তারা তাদের সব কোন কোনো মধ্যে উপর পর দিয়ে নিয়ে পর্যন্ত আছে ছিল '
		. 'der die das den dem des ein eine einer eines und oder aber ist sind war mit von zu zum zur im auf für aus bei nach über wie was wir sie ihr ich es nicht auch '
		. 'le la les un une des du de et ou mais est sont dans sur pour par avec sans que qui ce cette ces nous vous il elle ils au aux ne pas plus votre notre '
		. 'el los las unos unas del y o pero es son en con por para sin como su sus se lo al mas más nuestro tu '
		. 'il lo gli i una uno di da e è sono con su per tra fra che non come del della dei delle '
		. 'os as um uma do dos das na nas no nos com por sem que não mais seu sua '
		. 'het een en van voor met op te aan bij uit om naar ook niet onze uw';

	private static function stop( $w ) {
		static $s = null;
		if ( null === $s ) {
			$s = array_fill_keys( explode( ' ', self::STOP ), true );
		}
		return isset( $s[ $w ] );
	}

	/** Light plural removal for Latin words, so "wooden doors" and "wooden door" are one phrase. */
	public static function singular( $w ) {
		if ( strlen( $w ) < 4 || preg_match( '/[^a-z]/', $w ) ) {
			return $w;
		}
		if ( preg_match( '/(ss|us|is)$/', $w ) ) {
			return $w;
		}
		if ( preg_match( '/[^aeiou]ies$/', $w ) ) {
			return substr( $w, 0, -3 ) . 'y';
		}
		if ( preg_match( '/(sses|shes|ches|xes|zzes)$/', $w ) ) {
			return substr( $w, 0, -2 );
		}
		return 's' === substr( $w, -1 ) ? substr( $w, 0, -1 ) : $w;
	}

	/** @return string[] Words of one piece of text. */
	private static function words( $s ) {
		$s = str_replace( array( '’', "'s " ), array( "'", ' ' ), $s );
		if ( preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $s ) && class_exists( 'IntlBreakIterator' ) ) {
			$it = \IntlBreakIterator::createWordInstance( 'root' );
			$it->setText( $s );
			$out = array();
			foreach ( $it->getPartsIterator() as $p ) {
				if ( preg_match( '/[\p{L}\p{N}]/u', $p ) ) {
					$out[] = $p;
				}
			}
			return $out;
		}
		preg_match_all( "/[\p{L}\p{N}][\p{L}\p{M}\p{N}'-]*/u", $s, $m );
		$out = array();
		foreach ( $m[0] as $w ) {
			$w = rtrim( $w, "'-" );
			if ( "'s" === substr( $w, -2 ) ) {
				$w = substr( $w, 0, -2 );
			}
			if ( '' !== $w ) {
				$out[] = $w;
			}
		}
		return $out;
	}

	/** @return array<string,int> Phrases of one to three words => how often. */
	public static function phrases( $text ) {
		$out  = array();
		$text = mb_strtolower( html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		foreach ( (array) preg_split( '/[\n.,;:!?|()\[\]{}"“”«»–—\/\\\\।、。，・]+| - /u', $text ) as $part ) {
			$w = self::words( (string) $part );
			$c = count( $w );
			for ( $i = 0; $i < $c; $i++ ) {
				if ( self::stop( $w[ $i ] ) ) {
					continue;
				}
				for ( $n = 1; $n <= 3 && $i + $n <= $c; $n++ ) {
					$last = $w[ $i + $n - 1 ];
					if ( self::stop( $last ) ) {
						continue;
					}
					if ( 1 === $n && ( ! preg_match( '/\p{L}/u', $last ) || mb_strlen( $last ) < ( preg_match( '/[^\x00-\x7F]/', $last ) ? 2 : 3 ) ) ) {
						continue;
					}
					$p                = array_slice( $w, $i, $n );
					$p[ $n - 1 ]      = self::singular( $last );
					$p                = implode( ' ', $p );
					$out[ $p ]        = ( isset( $out[ $p ] ) ? $out[ $p ] : 0 ) + 1;
				}
			}
		}
		// All-digit phrases become integer keys in PHP.
		$res = array();
		foreach ( $out as $p => $n ) {
			$p = (string) $p;
			if ( preg_match( '/\p{L}/u', $p ) && mb_strlen( $p ) <= 100 && strlen( $p ) <= 400 ) {
				$res[ $p ] = $n;
			}
		}
		return $res;
	}

	/** One phrase in the form used in the index. */
	public static function norm( $s ) {
		$w = self::words( mb_strtolower( trim( (string) $s ) ) );
		if ( $w ) {
			$w[ count( $w ) - 1 ] = self::singular( end( $w ) );
		}
		return implode( ' ', $w );
	}

	/** Store what one page uses. */
	public static function index( $comp_id, $url_id, $url, array $facts, $text ) {
		global $wpdb;
		$t     = Store::t( 'comp_terms' );
		$parts = array(
			self::TITLE => self::no_brand( $comp_id, isset( $facts['title'] ) ? $facts['title'] : '' ),
			self::H1    => isset( $facts['h1'] ) ? $facts['h1'] : '',
			self::META  => isset( $facts['meta'] ) ? $facts['meta'] : '',
			self::SLUG  => str_replace( array( '-', '_', '+' ), ' ', preg_replace( '/\.\w{2,5}$/', '', basename( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) ) ),
		);
		$h2 = array();
		foreach ( isset( $facts['headings'] ) ? $facts['headings'] : array() as $h ) {
			if ( isset( $h[1] ) && in_array( $h[0], array( 'h2', 'h3' ), true ) ) {
				$h2[] = $h[1];
			}
		}
		$parts[ self::H2 ] = implode( "\n", $h2 );
		if ( $comp_id ) {
			$u = Store::url( $url_id );
			$l = Store::t( 'comp_links' );
			if ( $u ) {
				$parts[ self::ANCHOR ] = implode( "\n", (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT anchor FROM `{$l}` WHERE comp_id = %d AND to_hash = %s LIMIT 30", $comp_id, $u['url_hash'] ) ) ); // phpcs:ignore WordPress.DB
			}
		}
		$all = array();
		foreach ( $parts as $bit => $s ) {
			foreach ( self::phrases( $s ) as $p => $n ) {
				$all[ $p ] = array( ( isset( $all[ $p ] ) ? $all[ $p ][0] : 0 ) | $bit, 0 );
			}
		}
		$body = self::phrases( mb_substr( (string) $text, 0, 60000 ) );
		foreach ( $all as $p => $a ) {
			if ( isset( $body[ $p ] ) ) {
				$all[ $p ] = array( $a[0] | self::BODY, $body[ $p ] );
			}
		}
		arsort( $body );
		$more = 0;
		foreach ( $body as $p => $n ) {
			$p = (string) $p;
			if ( $n < 2 || $more >= 15 ) {
				break;
			}
			if ( ! isset( $all[ $p ] ) && false !== strpos( $p, ' ' ) ) {
				$all[ $p ] = array( self::BODY, $n );
				++$more;
			}
		}
		$score = array();
		foreach ( $all as $p => $a ) {
			$s = 0;
			foreach ( self::WEIGHT as $bit => $w ) {
				$s += $a[0] & $bit ? $w : 0;
			}
			$score[ $p ] = $s + log( 1 + $a[1] ) + ( false !== strpos( (string) $p, ' ' ) ? 1 : 0 );
		}
		arsort( $score );
		$rows = array();
		foreach ( array_slice( $score, 0, $comp_id ? self::KEEP : 2 * self::KEEP, true ) as $p => $s ) {
			$rows[] = $wpdb->prepare( '(%d,%d,%s,%d,%d)', $comp_id, $url_id, mb_substr( (string) $p, 0, 120 ), $all[ $p ][0], min( 65000, max( 1, $all[ $p ][1] ) ) );
		}
		// phpcs:disable WordPress.DB
		$wpdb->delete( $t, array( 'comp_id' => $comp_id, 'url_id' => $url_id ) );
		if ( $rows ) {
			$wpdb->query( "INSERT INTO `{$t}` (comp_id,url_id,term,loc,n) VALUES " . implode( ',', $rows ) );
		}
		// phpcs:enable
	}

	/** The site name at the end of a title is not a keyword. */
	private static function no_brand( $comp_id, $title ) {
		if ( ! preg_match( '/^(.{8,}?)\s+[|–—·-]\s+([^|–—·]{2,60})$/u', (string) $title, $m ) ) {
			return (string) $title;
		}
		static $host = array();
		if ( ! isset( $host[ $comp_id ] ) ) {
			$c                = $comp_id ? Store::get( $comp_id ) : null;
			$host[ $comp_id ] = preg_replace( '/[^a-z0-9]/', '', $c ? $c['name'] . Page_Parser::host( $c['home'] ) : mb_strtolower( get_bloginfo( 'name' ) ) . Page_Parser::host( home_url() ) );
			$host[ $comp_id ] = strtolower( $host[ $comp_id ] ) . ( $c ? '|' . mb_strtolower( $c['name'] ) : '|' . mb_strtolower( get_bloginfo( 'name' ) ) );
		}
		$tail  = mb_strtolower( $m[2] );
		$plain = preg_replace( '/[^a-z0-9]/', '', $tail );
		return false !== strpos( $host[ $comp_id ], '|' . $tail ) || ( strlen( $plain ) >= 3 && false !== strpos( $host[ $comp_id ], $plain ) ) ? $m[1] : (string) $title;
	}

	/* Our site ------------------------------------------------------------------ */

	/** Published items changed since the last run. @return int */
	public static function index_own( $limit = 200 ) {
		global $wpdb;
		$t     = Store::t( 'comp_terms' );
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		if ( ! $types ) {
			return 0;
		}
		$in  = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";
		$at  = (array) get_option( self::OWN, array() );
		$mod = isset( $at['m'] ) ? (string) $at['m'] : '0000-00-00 00:00:00';
		$id  = isset( $at['i'] ) ? (int) $at['i'] : 0;
		// phpcs:disable WordPress.DB
		$wpdb->query( "DELETE x FROM `{$t}` x LEFT JOIN {$wpdb->posts} p ON p.ID = x.url_id AND p.post_status = 'publish' WHERE x.comp_id = 0 AND p.ID IS NULL" );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_modified_gmt m FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ({$in}) AND ( post_modified_gmt > %s OR ( post_modified_gmt = %s AND ID > %d ) ) ORDER BY post_modified_gmt, ID LIMIT %d", $mod, $mod, $id, $limit ) );
		// phpcs:enable
		foreach ( $rows as $r ) {
			self::index_post( (int) $r->ID );
			$mod = $r->m;
			$id  = (int) $r->ID;
		}
		if ( $rows ) {
			update_option( self::OWN, array( 'm' => $mod, 'i' => $id ), false );
		}
		return count( $rows );
	}

	public static function index_post( $id ) {
		$p = get_post( $id );
		if ( ! $p ) {
			return;
		}
		$h = array();
		if ( preg_match_all( '#<(h[1-4])\b[^>]*>(.*?)</\1>#is', $p->post_content, $m, PREG_SET_ORDER ) ) {
			foreach ( array_slice( $m, 0, 60 ) as $x ) {
				$h[] = array( 'h2' === strtolower( $x[1] ) ? 'h2' : 'h3', wp_strip_all_tags( $x[2] ) );
			}
		}
		self::index(
			0,
			$p->ID,
			(string) get_permalink( $p ),
			array(
				'title'    => wp_strip_all_tags( $p->post_title ) . "\n" . (string) Meta::post( $p->ID, 'focuskw' ),
				'h1'       => '',
				'meta'     => (string) Meta::post( $p->ID, 'metadesc' ),
				'headings' => $h,
			),
			Fingerprint::text( $p ) . "\n" . wp_strip_all_tags( $p->post_excerpt )
		);
	}

	/** Phrases that describe our business: focus keywords, observed queries, and words in several of our titles. */
	public static function vocabulary() {
		static $v = null;
		if ( null !== $v && ! defined( 'SEO_SUITE_TESTS' ) ) {
			return $v;
		}
		global $wpdb;
		$x = Database::table( 'indexables' );
		$q = Store::t( 'gsc_queries' );
		$t = Store::t( 'comp_terms' );
		$v = array( 'phrase' => array(), 'word' => array() );
		// phpcs:disable WordPress.DB
		$list = array_merge(
			(array) $wpdb->get_col( "SELECT DISTINCT primary_focus_keyword FROM `{$x}` WHERE primary_focus_keyword <> '' LIMIT 3000" ),
			(array) $wpdb->get_col( "SELECT query FROM `{$q}` GROUP BY query HAVING SUM(clicks) > 0 ORDER BY SUM(impressions) DESC LIMIT 1000" )
		);
		foreach ( $list as $s ) {
			$n = self::norm( $s );
			if ( '' !== $n ) {
				$v['phrase'][ $n ] = true;
				foreach ( self::phrases( $s ) as $p => $c ) {
					if ( false === strpos( (string) $p, ' ' ) ) {
						$v['word'][ $p ] = true;
					}
				}
			}
		}
		foreach ( (array) $wpdb->get_col( 'SELECT term FROM `' . $t . '` WHERE comp_id = 0 AND loc & ' . self::STRONG . ' GROUP BY term HAVING COUNT(*) >= 2 LIMIT 5000' ) as $p ) {
			$v[ false === strpos( $p, ' ' ) ? 'word' : 'phrase' ][ $p ] = true;
		}
		// phpcs:enable
		return $v;
	}

	/** Is this title about something we also target? */
	public static function relevant( $title ) {
		$v = self::vocabulary();
		foreach ( self::phrases( $title ) as $p => $n ) {
			if ( isset( $v['phrase'][ $p ] ) ) {
				return true;
			}
		}
		return false;
	}

	/* Reports ------------------------------------------------------------------- */

	public static function locations( $bits ) {
		$out = array();
		foreach ( array( 1 => 'title', 2 => 'h1', 4 => 'h2', 8 => 'meta', 16 => 'url', 32 => 'text', 64 => 'links' ) as $b => $l ) {
			if ( (int) $bits & $b ) {
				$out[] = $l;
			}
		}
		return $out;
	}

	/** Guess from the words only. Always shown as inferred. */
	public static function intent( $term ) {
		$t = ' ' . $term . ' ';
		if ( preg_match( '/ (buy|price|pricing|cost|order|shop|sale|deal|discount|coupon|cheap|shipping|near me|kaufen|preis|acheter|prix|comprar|precio|দাম|কিনুন|অর্ডার) /u', $t ) ) {
			return 'transactional';
		}
		if ( preg_match( '/ (best|top|review|vs|versus|compare|comparison|alternative|beste|meilleur|mejor|সেরা) /u', $t ) ) {
			return 'commercial';
		}
		if ( preg_match( '/ (how|what|why|when|guide|tutorial|tip|idea|example|learn|meaning|wie|comment|cómo|কিভাবে|কীভাবে) /u', $t ) ) {
			return 'informational';
		}
		return '';
	}

	/** Main subjects of a site, from titles only. */
	public static function topics( $comp_id, $max = 40 ) {
		global $wpdb;
		$t = Store::t( 'comp_terms' );
		// phpcs:ignore WordPress.DB
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT term, COUNT(*) n FROM `{$t}` WHERE comp_id = %d AND loc & 3 GROUP BY term HAVING n >= 3 ORDER BY n DESC LIMIT 400", $comp_id ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			foreach ( $rows as $o ) {
				// A part of a longer phrase that covers almost the same pages says nothing more.
				if ( $o['term'] !== $r['term'] && false !== strpos( ' ' . $o['term'] . ' ', ' ' . $r['term'] . ' ' ) && $o['n'] >= 0.8 * $r['n'] ) {
					continue 2;
				}
			}
			$out[] = array( 'term' => $r['term'], 'pages' => (int) $r['n'], 'intent' => self::intent( $r['term'] ) );
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		if ( $comp_id ) {
			Store::info( $comp_id, array( 'topics' => $out, 'topics_at' => Store::now() ) );
		}
		return $out;
	}

	/** What Search Console reported for exactly this query on our site, or null. */
	public static function own_data( $term ) {
		global $wpdb;
		$q = Store::t( 'gsc_queries' );
		// phpcs:ignore WordPress.DB
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT query, SUM(clicks) clicks, SUM(impressions) impressions, SUM(position*impressions)/NULLIF(SUM(impressions),0) position, start_day, end_day FROM `{$q}` WHERE query = %s GROUP BY start_day, end_day ORDER BY end_day DESC LIMIT 1", $term ), ARRAY_A );
		return $r ? array( 'clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'], 'position' => null === $r['position'] ? null : round( (float) $r['position'], 1 ), 'from' => $r['start_day'], 'to' => $r['end_day'] ) : null;
	}

	/** Observed phrases of one competitor (0 = all), with our own use next to it. */
	public static function search( $comp_id, array $f, $page = 1, $per = 50 ) {
		global $wpdb;
		$t     = Store::t( 'comp_terms' );
		$where = array( $comp_id ? $wpdb->prepare( 'comp_id = %d', $comp_id ) : 'comp_id > 0' );
		if ( ! empty( $f['s'] ) ) {
			$where[] = $wpdb->prepare( 'term LIKE %s', '%' . $wpdb->esc_like( mb_strtolower( $f['s'] ) ) . '%' );
		}
		if ( ! empty( $f['strong'] ) ) {
			$where[] = 'loc & ' . self::STRONG;
		}
		if ( empty( $f['single'] ) ) {
			$where[] = "term LIKE '% %'";
		}
		if ( ! empty( $f['missing'] ) ) {
			$where[] = "NOT EXISTS ( SELECT 1 FROM `{$t}` o WHERE o.term = k.term AND o.comp_id = 0 )";
		}
		$w = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB
		$tot  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT term) FROM `{$t}` k WHERE {$w}" );
		$rows = (array) $wpdb->get_results( "SELECT term, COUNT(*) pages, COUNT(DISTINCT comp_id) comps, BIT_OR(loc) loc FROM `{$t}` k WHERE {$w} GROUP BY term ORDER BY comps DESC, SUM( loc & 3 > 0 ) DESC, pages DESC, term LIMIT " . (int) $per . ' OFFSET ' . ( max( 1, (int) $page ) - 1 ) * (int) $per, ARRAY_A );
		$own  = array();
		if ( $rows ) {
			$in = implode( ',', array_fill( 0, count( $rows ), '%s' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT term, COUNT(*) n, BIT_OR(loc) loc, MIN(url_id) id FROM `{$t}` WHERE comp_id = 0 AND term IN ({$in}) GROUP BY term", array_column( $rows, 'term' ) ), ARRAY_A ) as $o ) {
				$own[ $o['term'] ] = $o;
			}
		}
		// phpcs:enable
		$items = array();
		$kd    = \SEO_Suite\Content\Keyword_Data::of( array_column( $rows, 'term' ) );
		foreach ( $rows as $r ) {
			$o       = isset( $own[ $r['term'] ] ) ? $own[ $r['term'] ] : null;
			$items[] = array(
				'term'        => $r['term'],
				'pages'       => (int) $r['pages'],
				'competitors' => (int) $r['comps'],
				'where'       => self::locations( $r['loc'] ),
				'intent'      => self::intent( $r['term'] ),
				'own'         => $o ? array( 'pages' => (int) $o['n'], 'where' => self::locations( $o['loc'] ), 'title' => wp_strip_all_tags( get_the_title( (int) $o['id'] ) ), 'edit' => (string) get_edit_post_link( (int) $o['id'], 'raw' ) ) : null,
				'gsc'         => self::own_data( $r['term'] ),
				'provider'    => isset( $kd[ $r['term'] ] ) ? $kd[ $r['term'] ] : null,
			);
		}
		return array( 'items' => $items, 'total' => $tot, 'per' => $per, 'services' => \SEO_Suite\Content\Keyword_Data::ready() );
	}

	/** Pages that use a phrase. */
	public static function pages( $term, $comp_id = 0, $limit = 30 ) {
		global $wpdb;
		$t = Store::t( 'comp_terms' );
		$x = Store::t( 'comp_urls' );
		$c = $comp_id ? $wpdb->prepare( 'AND k.comp_id = %d', $comp_id ) : '';
		// phpcs:ignore WordPress.DB
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.comp_id, k.loc, k.n, x.id, x.url, x.title, x.words, x.kind FROM `{$t}` k INNER JOIN `{$x}` x ON x.id = k.url_id WHERE k.term = %s AND k.comp_id > 0 {$c} ORDER BY ( k.loc & 3 > 0 ) DESC, k.n DESC LIMIT %d", $term, $limit ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array( 'comp' => (int) $r['comp_id'], 'id' => (int) $r['id'], 'url' => $r['url'], 'title' => $r['title'], 'kind' => $r['kind'], 'words' => (int) $r['words'], 'where' => self::locations( $r['loc'] ), 'n' => (int) $r['n'] );
			},
			$rows
		);
	}
}
