<?php
/**
 * Checks a draft before a person sees it, and again before it is approved. None of them uses AI.
 *
 * level "block": can't be approved. "confirm": a person must confirm this very point. "note": information.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\AI\Fingerprint;
use SEO_Suite\Competitors\Differ;
use SEO_Suite\Competitors\Keywords;
use SEO_Suite\Database;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Checks {

	/** Share of a text that may be the main keyphrase, in percent of its words. */
	const DENSITY = 3.0;

	const SAME_PAGE = 0.30;

	const CLAIMS = '/\b(guarantee[ds]?|guaranteed|warranty|certified|award[- ]winning|best in|number one|#1|world[- ]class|clinically|proven to|risk[- ]free|100 ?%|free shipping|free delivery|money[- ]back|lowest price|cheapest|official|approved by|doctor[- ]recommended|iso ?\d+|garantie|garantiert|zertifiziert|garanti|certifié|garantía|certificado)\b|গ্যারান্টি|ওয়ারেন্টি|সার্টিফাইড/iu';

	private static function item( $level, $code, $text, $detail = '' ) {
		return array( 'id' => md5( $code . '|' . $detail ), 'level' => $level, 'code' => $code, 'text' => $text, 'detail' => $detail );
	}

	private static function norm( $s ) {
		return trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower( Text::plain( $s ) ) ) );
	}

	/** Numbers in a text, written the same way everywhere. */
	public static function numbers( $text ) {
		$text = strtr( (string) $text, array( '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9' ) );
		preg_match_all( '/\d+(?:[.,]\d+)*/', $text, $m );
		$out = array();
		foreach ( $m[0] as $n ) {
			$n = preg_replace( '/[.,](?=\d{3}(?:\D|$))/', '', $n );
			$n = str_replace( ',', '.', $n );
			$n = false !== strpos( $n, '.' ) ? rtrim( rtrim( $n, '0' ), '.' ) : $n;
			$out[ $n ] = true;
		}
		return array_map( 'strval', array_keys( $out ) );
	}

	/** Sentences with a number that is in none of the sources. */
	public static function loose_numbers( $text, $sources ) {
		$known = array_fill_keys( self::numbers( $sources ), true );
		$out   = array();
		foreach ( self::sentences( $text ) as $s ) {
			foreach ( self::numbers( $s ) as $n ) {
				if ( ! isset( $known[ $n ] ) ) {
					$out[ $n ] = $s;
				}
			}
		}
		return $out;
	}

	public static function sentences( $text ) {
		$out = array();
		foreach ( (array) preg_split( '/(?<=[.!?।。！？])\s+|\n+/u', Text::plain( preg_replace( '#</(p|li|h[1-6])>#i', "\n", (string) $text ) ) ) as $s ) {
			$s = trim( $s );
			if ( '' !== $s ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/** Word runs of a length, as hashes. */
	public static function shingles( $text, $n ) {
		$w   = explode( ' ', self::norm( $text ) );
		$out = array();
		for ( $i = 0, $c = count( $w ) - $n; $i <= $c; $i++ ) {
			$out[ crc32( implode( ' ', array_slice( $w, $i, $n ) ) ) ] = $i;
		}
		return $out;
	}

	/** Longest run of words two texts share, at least $n words; '' when there is none. */
	public static function shared_run( $a, $b, $n = 10 ) {
		$wa = explode( ' ', self::norm( $a ) );
		$sb = self::shingles( $b, $n );
		for ( $i = 0, $c = count( $wa ) - $n; $i <= $c; $i++ ) {
			$run = implode( ' ', array_slice( $wa, $i, $n ) );
			if ( isset( $sb[ crc32( $run ) ] ) && false !== strpos( ' ' . self::norm( $b ) . ' ', ' ' . $run . ' ' ) ) {
				return $run;
			}
		}
		return '';
	}

	/** Uses of a phrase per 100 words. @return array{n:int,share:float} */
	public static function density( $text, $phrase ) {
		$t = ' ' . self::norm( $text ) . ' ';
		$p = self::norm( $phrase );
		$w = max( 1, count( explode( ' ', trim( $t ) ) ) );
		$n = '' === $p ? 0 : substr_count( $t, ' ' . $p . ' ' ) + substr_count( $t, ' ' . $p . 's ' );
		return array( 'n' => $n, 'share' => round( 100 * $n * count( explode( ' ', $p ) ) / $w, 2 ) );
	}

	/* A whole draft ------------------------------------------------------------- */

	/**
	 * @param array $job   Job as of Jobs::get().
	 * @param array $brief Brief.
	 * @return array[] Findings.
	 */
	public static function run( array $job, array $brief ) {
		$out  = array();
		$html = Generator::html( $job['sections'] );
		$text = Text::plain( $html );
		$d    = $brief['data'];
		if ( '' === $text ) {
			return array( self::item( 'block', 'empty', __( 'The draft is empty.', 'seo-suite' ) ) );
		}

		foreach ( Briefs::conflicts( $d['primary'], $job['type'], $job['obj'], $brief['id'] ) as $c ) {
			$out[] = self::item( 'confirm', 'conflict', __( 'Another page already aims at the main keyphrase', 'seo-suite' ), $c['page']['title'] . ( $c['detail'] ? ' (' . $c['detail'] . ')' : '' ) );
		}

		foreach ( array_merge( array( $d['primary'] ), $d['secondary'] ) as $p ) {
			$x = self::density( $text, $p );
			if ( $x['n'] > 3 && $x['share'] > self::DENSITY ) {
				/* translators: 1: phrase, 2: number of uses */
				$out[] = self::item( 'block', 'stuffing', sprintf( __( '"%1$s" is used too often (%2$d times)', 'seo-suite' ), $p, $x['n'] ), $p );
			}
		}
		if ( 'new' === $job['mode'] || 'create' === $job['mode'] ) {
			if ( ! self::density( $job['title'] . ' ' . $text, $d['primary'] )['n'] ) {
				$out[] = self::item( 'note', 'no_primary', __( 'The main keyphrase is not used word for word. That is fine when the text covers the topic.', 'seo-suite' ) );
			}
		}

		$src = Briefs::fact_text( $brief ) . "\n" . $d['instructions'] . "\n" . implode( "\n", (array) ( isset( $job['answers'] ) ? $job['answers'] : array() ) ) . "\n" . $d['primary'] . ' ' . implode( ' ', $d['secondary'] ) . ' ' . implode( ' ', $d['related'] ) . "\n" . (string) \SEO_Suite\AI\Settings::get( 'business' );
		foreach ( self::loose_numbers( $html, $src ) as $n => $s ) {
			/* translators: %s: number */
			$out[] = self::item( 'confirm', 'number', sprintf( __( 'The number %s is in none of your facts', 'seo-suite' ), $n ), $s );
		}
		foreach ( self::sentences( $html ) as $s ) {
			if ( preg_match_all( self::CLAIMS, $s, $m ) ) {
				foreach ( array_unique( array_map( 'mb_strtolower', $m[0] ) ) as $c ) {
					if ( false === mb_stripos( $src, $c ) ) {
						/* translators: %s: claim */
						$out[] = self::item( 'confirm', 'claim', sprintf( __( 'The claim "%s" is in none of your facts', 'seo-suite' ), $c ), $s );
					}
				}
			}
		}

		if ( 'term' === $job['type'] ) {
			$out = array_merge( $out, Terms::claims( $job['obj'], $html ) );
		}

		// Other pages and drafts of this site.
		foreach ( self::similar_pages( $text, $job['type'], $job['obj'] ) as $p ) {
			/* translators: %d: percent */
			$out[] = self::item( 'block', 'same_page', sprintf( __( 'Too similar to another page of your site (%d%% of its text)', 'seo-suite' ), round( 100 * $p['s'] ) ), $p['title'] );
		}
		$heads = self::headings( $job['sections'] );
		$open  = self::opening( $text );
		foreach ( Jobs::others( $job['id'] ) as $o ) {
			$ot = Text::plain( Generator::html( $o['sections'] ) );
			if ( '' === $ot ) {
				continue;
			}
			$sim = Fingerprint::similarity( Fingerprint::make( '', $text ), Fingerprint::make( '', $ot ) );
			if ( $sim >= self::SAME_PAGE ) {
				$out[] = self::item( 'block', 'same_draft', __( 'Too similar to another draft', 'seo-suite' ), $o['title'] );
				continue;
			}
			$same = array_intersect( $heads, self::headings( $o['sections'] ) );
			if ( count( $heads ) >= 3 && count( $same ) >= 0.6 * count( $heads ) ) {
				$out[] = self::item( 'confirm', 'same_headings', __( 'Almost the same headings as another draft', 'seo-suite' ), $o['title'] );
			}
			if ( $open && $open === self::opening( $ot ) ) {
				$out[] = self::item( 'confirm', 'same_opening', __( 'Starts like another draft', 'seo-suite' ), $o['title'] );
			}
			$run = self::shared_run( $text, $ot, 14 );
			if ( '' !== $run ) {
				$out[] = self::item( 'confirm', 'same_sentence', __( 'A sentence is the same as in another draft', 'seo-suite' ), $run );
			}
		}

		foreach ( self::competitor_runs( $text, $d['primary'] ) as $r ) {
			$out[] = self::item( 'block', 'competitor', __( 'Uses the same words as a competitor page', 'seo-suite' ), $r['run'] . ' (' . $r['url'] . ')' );
		}
		return $out;
	}

	private static function headings( array $sections ) {
		return array_values( array_filter( array_map( static function ( $s ) {
			return self::norm( $s['heading'] );
		}, $sections ) ) );
	}

	private static function opening( $text ) {
		$w = explode( ' ', self::norm( $text ) );
		return count( $w ) < 6 ? '' : implode( ' ', array_slice( $w, 0, 6 ) );
	}

	/** Published pages whose text is nearly the same. */
	private static function similar_pages( $text, $type, $obj ) {
		global $wpdb;
		$fp  = Fingerprint::make( '', $text );
		$out = array();
		if ( $fp['n'] < 30 ) {
			return $out;
		}
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value v, p.post_title FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = %s AND m.post_id <> %d ORDER BY m.post_id DESC LIMIT 3000", \SEO_Suite\Technical\Change_Tracker::BASE, 'post' === $type ? $obj : 0 ) ) as $r ) {
			$o = json_decode( $r->v, true );
			if ( is_array( $o ) && ! empty( $o['w'] ) ) {
				$s = Fingerprint::similarity( $fp, $o );
				if ( $s >= self::SAME_PAGE ) {
					$out[] = array( 's' => $s, 'title' => $r->post_title );
				}
			}
		}
		return array_slice( $out, 0, 5 );
	}

	/** Runs of words that also stand on stored competitor pages about the topic. */
	public static function competitor_runs( $text, $primary ) {
		global $wpdb;
		$words = array_slice( explode( ' ', Keywords::norm( $primary ) ), 0, 3 );
		$t     = Database::table( 'comp_terms' );
		$u     = Database::table( 'comp_urls' );
		$ids   = array();
		foreach ( array_merge( array( Keywords::norm( $primary ) ), $words ) as $w ) {
			if ( mb_strlen( $w ) > 2 ) {
				// phpcs:ignore WordPress.DB
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT x.snapshot_id, x.url FROM `{$t}` k INNER JOIN `{$u}` x ON x.id = k.url_id WHERE k.comp_id > 0 AND k.term = %s AND x.snapshot_id > 0 ORDER BY k.n DESC LIMIT 40", $w ) ) as $r ) {
					$ids[ (int) $r->snapshot_id ] = $r->url;
				}
			}
			if ( count( $ids ) >= 80 ) {
				break;
			}
		}
		$out = array();
		foreach ( array_slice( $ids, 0, 80, true ) as $id => $url ) {
			$s   = Differ::snapshot( $id );
			$run = $s ? self::shared_run( $text, $s['text'], 10 ) : '';
			if ( '' !== $run ) {
				$out[] = array( 'run' => $run, 'url' => $url );
			}
		}
		return array_slice( $out, 0, 5 );
	}
}
