<?php
/**
 * Why a page lost clicks, and whether two pages really get in each other's way. Only Search Console figures of this
 * site are used. Where they do not answer the question, the answer is "unclear".
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Gsc;
use SEO_Suite\Frontend\Replace_Vars;

defined( 'ABSPATH' ) || exit;

final class Diagnosis {

	const OPTION = 'seo_suite_diagnosis';

	const MIN_CLICKS = 20;
	const MIN_DROP   = 0.3;

	public function register() {
		add_action( 'seo_suite_evidence_daily', array( __CLASS__, 'refresh' ) );
	}

	/** Remember today's answers, so other screens need no requests. */
	public static function refresh() {
		if ( ! Gsc::configured() ) {
			return;
		}
		$d = self::decay();
		$c = self::conflicts();
		$o = self::stored();
		if ( ! is_wp_error( $d ) ) {
			$o['decay'] = array();
			foreach ( $d as $r ) {
				$o['decay'][ $r['type'] . ':' . $r['id'] ] = array( 'cause' => $r['cause'], 'drop' => $r['drop'], 'why' => $r['why'] );
			}
		}
		if ( ! is_wp_error( $c ) ) {
			$o['conflict'] = array();
			foreach ( $c as $g ) {
				foreach ( 'real' === $g['verdict'] ? $g['pages'] : array() as $p ) {
					$k = $p['type'] . ':' . $p['id'];
					if ( $k !== $g['winner'] && ! isset( $o['conflict'][ $k ] ) ) {
						$o['conflict'][ $k ] = array( 'query' => $g['query'], 'with' => $g['winner'], 'why' => $g['why'] );
					}
				}
			}
		}
		$o['at'] = gmdate( 'Y-m-d H:i:s' );
		update_option( self::OPTION, $o, false );
	}

	public static function stored() {
		$o = get_option( self::OPTION );
		$o = is_array( $o ) ? $o : array();
		// Old answers are no answers.
		if ( empty( $o['at'] ) || strtotime( $o['at'] . ' UTC' ) < time() - 8 * DAY_IN_SECONDS ) {
			$o = array();
		}
		return $o + array( 'decay' => array(), 'conflict' => array(), 'at' => '' );
	}

	/* Lost clicks ------------------------------------------------------------- */

	public static function causes() {
		return array(
			'index'    => __( 'Not indexed any more', 'seo-suite' ),
			'site'     => __( 'The whole site lost clicks, not just this page', 'seo-suite' ),
			'season'   => __( 'It fell the same way a year ago', 'seo-suite' ),
			'position' => __( 'Google ranks it lower', 'seo-suite' ),
			'demand'   => __( 'Same position, but fewer people search', 'seo-suite' ),
			'ctr'      => __( 'Same position and views, but fewer people click', 'seo-suite' ),
			'mixed'    => __( 'Several figures fell a little; no single cause', 'seo-suite' ),
		);
	}

	/**
	 * The main cause of a drop.
	 *
	 * @param array      $before clicks, impressions, ctr, position.
	 * @param array      $now    Same.
	 * @param float      $site   Share of clicks the rest of the site lost (0.2 = 20%).
	 * @param float|null $year   Share of clicks this page lost in the same weeks a year ago, null without data.
	 * @param string     $index  Index status, '' when not checked.
	 */
	public static function cause( array $before, array $now, $site = 0.0, $year = null, $index = '' ) {
		$drop = $before['clicks'] ? 1 - $now['clicks'] / $before['clicks'] : 0;
		if ( in_array( $index, array( 'crawled', 'discovered', 'noindex', 'robots', 'soft404', 'not_found', 'error', 'redirect', 'duplicate', 'indexed_other' ), true ) ) {
			return 'index';
		}
		if ( $site >= 0.6 * $drop ) {
			return 'site';
		}
		if ( null !== $year && $year >= 0.6 * $drop ) {
			return 'season';
		}
		$imp = $before['impressions'] ? 1 - $now['impressions'] / $before['impressions'] : 0;
		if ( null === $now['position'] ) {
			return 'mixed'; // Not shown at all in the period; why is not in the figures.
		}
		$pos = $now['position'] - $before['position'];
		if ( $pos >= max( 1.0, 0.15 * $before['position'] ) ) {
			return 'position';
		}
		if ( $imp >= 0.25 ) {
			return 'demand';
		}
		$ctr = $before['ctr'] ? 1 - $now['ctr'] / $before['ctr'] : 0;
		return $ctr >= 0.25 ? 'ctr' : 'mixed';
	}

	/** Pages whose clicks fell clearly, each with the cause the figures show. @return array[]|\WP_Error */
	public static function decay() {
		list( $s1, $e1 ) = Stats::window( 28 );
		list( $s2, $e2 ) = Stats::window( 28, 28 );
		$now             = Stats::objects( $s1, $e1 );
		$old             = Stats::objects( $s2, $e2 );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		if ( is_wp_error( $old ) ) {
			return $old;
		}
		$sum = array( 0, 0 );
		foreach ( $old as $k => $o ) {
			$sum[0] += $o['clicks'];
			$sum[1] += isset( $now[ $k ] ) ? $now[ $k ]['clicks'] : 0;
		}
		// The same weeks last year, only when they were imported completely.
		$y1 = array( Stats::shift( $s1, -364 ), Stats::shift( $e1, -364 ) );
		$y2 = array( Stats::shift( $s2, -364 ), Stats::shift( $e2, -364 ) );
		$ya = Stats::covers( $y1[0], $y1[1] ) && Stats::covers( $y2[0], $y2[1] );
		$ya = $ya ? array( Stats::objects( $y2[0], $y2[1] ), Stats::objects( $y1[0], $y1[1] ) ) : null;
		$ev = Google_Events::between( $s2, $e1 );

		$labels = self::causes();
		$out    = array();
		foreach ( $old as $k => $o ) {
			$n = isset( $now[ $k ] ) ? $now[ $k ] : array( 'clicks' => 0, 'impressions' => 0, 'ctr' => null, 'position' => null );
			if ( $o['clicks'] < self::MIN_CLICKS || 1 - $n['clicks'] / $o['clicks'] < self::MIN_DROP || ! in_array( $o['type'], array( 'post', 'term', 'home' ), true ) ) {
				continue;
			}
			$rest = array( $sum[0] - $o['clicks'], $sum[1] - $n['clicks'] );
			$site = $rest[0] >= 50 ? max( 0, 1 - $rest[1] / $rest[0] ) : 0.0;
			$year = null;
			if ( $ya && ! is_wp_error( $ya[0] ) && ! is_wp_error( $ya[1] ) && isset( $ya[0][ $k ] ) && $ya[0][ $k ]['clicks'] >= self::MIN_CLICKS ) {
				$year = 1 - ( isset( $ya[1][ $k ] ) ? $ya[1][ $k ]['clicks'] : 0 ) / $ya[0][ $k ]['clicks'];
			}
			$ix    = Index_Status::of( $o['type'], $o['id'] );
			$cause = self::cause( $o, $n, $site, $year, $ix && '' !== $ix['checked_at'] ? $ix['status'] : '' );
			$notes = array();
			if ( 'index' === $cause ) {
				$notes[] = $ix['label'];
			}
			$chg = self::changed( $o['type'], $o['id'], $s2 );
			if ( $chg ) {
				/* translators: 1: date, 2: summary */
				$notes[] = sprintf( __( 'Changed on %1$s: %2$s', 'seo-suite' ), substr( $chg['applied_at'], 0, 10 ), $chg['summary'] );
			}
			if ( $ev ) {
				/* translators: %s: name of a Google update */
				$notes[] = sprintf( __( 'Google update in this time: %s', 'seo-suite' ), implode( ', ', array_column( array_slice( $ev, 0, 2 ), 'name' ) ) );
			}
			if ( null === $year ) {
				$notes[] = __( 'No data from last year, so a seasonal drop can not be ruled out', 'seo-suite' );
			}
			$out[] = Urls::describe( $o['type'], $o['id'] ) + array(
				'type'        => $o['type'],
				'id'          => $o['id'],
				'post_id'     => 'post' === $o['type'] ? $o['id'] : 0,
				'prev_clicks' => $o['clicks'],
				'clicks'      => $n['clicks'],
				'drop'        => (int) round( 100 * ( 1 - $n['clicks'] / $o['clicks'] ) ),
				'prev_imp'    => $o['impressions'],
				'impressions' => $n['impressions'],
				'prev_pos'    => round( (float) $o['position'], 1 ),
				'position'    => null === $n['position'] ? null : round( $n['position'], 1 ),
				'cause'       => $cause,
				'why'         => $labels[ $cause ],
				'notes'       => $notes,
				'modified'    => 'post' === $o['type'] ? substr( (string) get_post_field( 'post_modified_gmt', $o['id'] ), 0, 10 ) : '',
			);
		}
		usort( $out, static function ( $a, $b ) {
			return ( $b['prev_clicks'] - $b['clicks'] ) <=> ( $a['prev_clicks'] - $a['clicks'] );
		} );
		return array_slice( $out, 0, 50 );
	}

	private static function changed( $type, $id, $since ) {
		global $wpdb;
		$t = \SEO_Suite\Database::table( 'changes' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT applied_at, summary FROM `{$t}` WHERE object_type = %s AND object_id = %d AND applied_at >= %s AND strategy <> 'minor' AND reverted_at IS NULL ORDER BY id DESC LIMIT 1", $type, $id, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/* Pages competing for one search -------------------------------------------- */

	public static function verdicts() {
		return array(
			'real'    => __( 'The pages take turns or share the views: choose one', 'seo-suite' ),
			'double'  => __( 'Both are shown together high up. This helps; leave it', 'seo-suite' ),
			'brand'   => __( 'Search for your own name. Several pages are normal', 'seo-suite' ),
			'clear'   => __( 'One page clearly leads. Nothing to do', 'seo-suite' ),
			'unclear' => __( 'Not enough data to tell', 'seo-suite' ),
		);
	}

	/**
	 * Judge one search.
	 *
	 * @param array[] $pages impressions, clicks, position – strongest first.
	 * @param array   $daily day => (page number => position).
	 */
	public static function judge( array $pages, array $daily, $brand = false ) {
		if ( $brand ) {
			return 'brand';
		}
		$total = array_sum( array_column( $pages, 'impressions' ) );
		$days  = count( $daily );
		$both  = 0;
		$swaps = 0;
		$last  = null;
		foreach ( $daily as $d ) {
			$both += count( $d ) >= 2 ? 1 : 0;
			asort( $d );
			$lead = key( $d );
			if ( null !== $last && $lead !== $last ) {
				$swaps++;
			}
			$last = $lead;
		}
		$second = $total ? $pages[1]['impressions'] / $total : 0;
		if ( $days >= 7 && $both >= 0.6 * $days && $pages[0]['position'] <= 5 && $pages[1]['position'] <= 5 ) {
			return 'double';
		}
		if ( $days < 10 ) {
			return 'unclear';
		}
		if ( $swaps >= max( 3, 0.2 * $days ) && $second >= 0.2 ) {
			return 'real';
		}
		if ( $second >= 0.35 && min( $pages[0]['position'], $pages[1]['position'] ) > 5 ) {
			return 'real';
		}
		return 'clear';
	}

	/** Order of two pages as the one to keep: clicks, then position, then protected. */
	private static function better( array $a, array $b ) {
		if ( $a['clicks'] !== $b['clicks'] && max( $a['clicks'], $b['clicks'] ) >= 5 ) {
			return $b['clicks'] <=> $a['clicks'];
		}
		if ( abs( $a['position'] - $b['position'] ) >= 1 ) {
			return $a['position'] <=> $b['position'];
		}
		return $b['impressions'] <=> $a['impressions'];
	}

	/** @return array[]|\WP_Error query, total, pages, verdict, why, winner, days, swaps */
	public static function conflicts( $limit = 15 ) {
		list( $s, $e ) = Gsc::range( 28 );
		$rows          = Gsc::page_queries( $s, $e );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$by = array();
		foreach ( $rows as $r ) {
			if ( $r['impressions'] < 20 ) {
				continue;
			}
			list( $type, $id ) = Urls::map( $r['page'] );
			if ( '' === $type ) {
				continue;
			}
			// Address variants of one page are one page.
			$k = $type . ':' . $id;
			if ( isset( $by[ $r['query'] ][ $k ] ) ) {
				$p = &$by[ $r['query'] ][ $k ];
				$n = $p['impressions'] + $r['impressions'];
				$p['position']    = ( $p['position'] * $p['impressions'] + $r['position'] * $r['impressions'] ) / $n;
				$p['impressions'] = (int) $n;
				$p['clicks']     += (int) $r['clicks'];
				$p['urls'][]      = $r['page'];
				unset( $p );
				continue;
			}
			$by[ $r['query'] ][ $k ] = array( 'type' => $type, 'id' => (int) $id, 'impressions' => (int) $r['impressions'], 'clicks' => (int) $r['clicks'], 'position' => (float) $r['position'], 'urls' => array( $r['page'] ) );
		}
		$list = array();
		foreach ( $by as $q => $pages ) {
			if ( count( $pages ) >= 2 ) {
				$list[] = array( 'query' => (string) $q, 'total' => array_sum( array_column( $pages, 'impressions' ) ), 'pages' => $pages );
			}
		}
		usort( $list, static function ( $a, $b ) {
			return $b['total'] <=> $a['total'];
		} );
		$name   = mb_strtolower( preg_replace( '/\s+/u', '', Replace_Vars::site_name() ) );
		$labels = self::verdicts();
		$out    = array();
		foreach ( array_slice( $list, 0, $limit ) as $g ) {
			uasort( $g['pages'], static function ( $a, $b ) {
				return $b['impressions'] <=> $a['impressions'];
			} );
			$keys  = array_keys( $g['pages'] );
			$brand = mb_strlen( $name ) >= 3 && false !== mb_strpos( preg_replace( '/\s+/u', '', mb_strtolower( $g['query'] ) ), $name );
			$daily = $brand ? array() : self::daily( $g['query'], $g['pages'], $s, $e );
			$v     = self::judge( array_values( $g['pages'] ), $daily, $brand );
			uasort( $g['pages'], array( __CLASS__, 'better' ) );
			$pages = array();
			foreach ( $g['pages'] as $k => $p ) {
				unset( $p['urls'] );
				$p['position'] = round( $p['position'], 1 );
				$pages[]       = Urls::describe( $p['type'], $p['id'] ) + $p + array( 'post_id' => 'post' === $p['type'] ? $p['id'] : 0, 'protect' => Stability::protection( $p['type'], $p['id'] )['level'] );
			}
			// A protected page is the one to keep.
			$winner = key( $g['pages'] );
			foreach ( $pages as $p ) {
				if ( $p['protect'] >= 2 && $pages[0]['protect'] < 2 ) {
					$winner = $p['type'] . ':' . $p['id'];
					break;
				}
			}
			$out[] = array( 'query' => $g['query'], 'total' => $g['total'], 'pages' => $pages, 'verdict' => $v, 'why' => $labels[ $v ], 'winner' => $winner, 'days' => count( $daily ) );
		}
		return $out;
	}

	/** Which of the pages was shown on which day, and how high. */
	private static function daily( $query, array $pages, $s, $e ) {
		$rows = Gsc::query(
			array(
				'startDate'             => $s,
				'endDate'               => $e,
				'dimensions'            => array( 'date', 'page' ),
				'dimensionFilterGroups' => array( array( 'filters' => array( array( 'dimension' => 'query', 'operator' => 'equals', 'expression' => $query ) ) ) ),
				'rowLimit'              => 1000,
			)
		);
		if ( is_wp_error( $rows ) ) {
			return array();
		}
		$of = array();
		foreach ( array_values( $pages ) as $n => $p ) {
			foreach ( $p['urls'] as $u ) {
				$of[ $u ] = $n;
			}
		}
		$out = array();
		foreach ( $rows as $r ) {
			$n = isset( $of[ $r['keys'][1] ] ) ? $of[ $r['keys'][1] ] : null;
			if ( null !== $n ) {
				$d                 = $r['keys'][0];
				$out[ $d ][ $n ] = isset( $out[ $d ][ $n ] ) ? min( $out[ $d ][ $n ], (float) $r['position'] ) : (float) $r['position'];
			}
		}
		ksort( $out );
		return $out;
	}
}
