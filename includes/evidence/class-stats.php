<?php
/**
 * Search Console history stored on this site: daily import, backfill, totals and the site's own click curve.
 *
 * Only numbers received from Search Console are stored. Google hides rare queries and may leave out pages with few
 * clicks, so a missing row means "no data", not "zero".
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Gsc;
use SEO_Suite\AI\Settings;
use SEO_Suite\Database;
use SEO_Suite\Expiring_Store;

defined( 'ABSPATH' ) || exit;

final class Stats {

	const STATE     = 'seo_suite_gsc_state';
	const KEEP_DAYS = 490;
	const BACKFILL  = 480;

	private static function t( $slug ) {
		return Database::table( $slug );
	}

	/** @return array{site:string,newest:string,oldest:string,full:bool,error:string,at:int} */
	public static function state() {
		$s = get_option( self::STATE, array() );
		return array_merge( array( 'site' => '', 'newest' => '', 'oldest' => '', 'full' => false, 'error' => '', 'at' => 0 ), is_array( $s ) ? $s : array() );
	}

	private static function save_state( array $s ) {
		update_option( self::STATE, $s, false );
	}

	/** Newest day that is final in Search Console (Pacific time, about three days behind). */
	public static function final_day() {
		return gmdate( 'Y-m-d', time() - 8 * HOUR_IN_SECONDS - 3 * DAY_IN_SECONDS );
	}

	public static function shift( $day, $n ) {
		return gmdate( 'Y-m-d', strtotime( $day . ' UTC' ) + (int) $n * DAY_IN_SECONDS );
	}

	/* Import ---------------------------------------------------------------- */

	/** Import new days first, then work backwards a few days per run. @return array{days:int,rows:int,error:string} */
	public static function import( $max_days = 8 ) {
		$out = array( 'days' => 0, 'rows' => 0, 'error' => '' );
		if ( ! Gsc::configured() ) {
			return $out;
		}
		$s    = self::state();
		$site = (string) Settings::get( 'gsc_site' );
		$last = self::final_day();
		if ( $s['site'] !== $site ) {
			// Another property: its numbers must not be mixed with the old ones. Only after it answered once.
			$rows = Gsc::query( array( 'startDate' => $last, 'endDate' => $last, 'dimensions' => array( 'page' ), 'rowLimit' => 1 ), false );
			if ( is_wp_error( $rows ) ) {
				return self::failed( $s, $rows, $out );
			}
			if ( '' !== $s['site'] ) {
				self::clear();
			}
			$s = array( 'site' => $site, 'newest' => '', 'oldest' => '', 'full' => false, 'error' => '', 'at' => 0 );
		}
		while ( $out['days'] < $max_days ) {
			if ( '' === $s['newest'] ) {
				$day = $last;
			} elseif ( $s['newest'] < $last ) {
				$day = self::shift( $s['newest'], 1 );
			} elseif ( ! $s['full'] ) {
				$day = self::shift( $s['oldest'], -1 );
				if ( $day < self::shift( $last, -self::BACKFILL ) ) {
					$s['full'] = true;
					break;
				}
			} else {
				break;
			}
			$n = self::import_day( $day );
			if ( is_wp_error( $n ) ) {
				self::save_state( $s );
				return self::failed( $s, $n, $out );
			}
			$out['days']++;
			$out['rows'] += $n;
			$s['newest']  = '' === $s['newest'] || $day > $s['newest'] ? $day : $s['newest'];
			$s['oldest']  = '' === $s['oldest'] || $day < $s['oldest'] ? $day : $s['oldest'];
			$s['empty']   = $n || $day > self::shift( $last, -30 ) ? 0 : ( isset( $s['empty'] ) ? $s['empty'] : 0 ) + 1;
			if ( $s['empty'] >= 30 ) {
				$s['full'] = true; // A month without anything: the property has no older data.
			}
			$s['error'] = '';
			$s['at']    = time();
			self::save_state( $s );
		}
		self::save_state( $s );
		self::map_new();
		return $out;
	}

	private static function failed( array $s, \WP_Error $e, array $out ) {
		$s['error']   = $e->get_error_message();
		$out['error'] = $s['error'];
		$s['at']      = time();
		self::save_state( $s );
		return $out;
	}

	/** @return int|\WP_Error Number of pages. */
	private static function import_day( $day ) {
		global $wpdb;
		$rows = Gsc::query_all( array( 'startDate' => $day, 'endDate' => $day, 'dimensions' => array( 'page' ), 'dataState' => 'final' ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$urls = array();
		foreach ( $rows as $r ) {
			$u = isset( $r['keys'][0] ) ? (string) $r['keys'][0] : '';
			$h = md5( $u );
			if ( '' === $u ) {
				continue;
			}
			$urls[ $h ] = array( $u, (int) $r['clicks'], (int) $r['impressions'], (float) $r['position'] * (float) $r['impressions'] );
		}
		$tu = self::t( 'gsc_urls' );
		$td = self::t( 'gsc_daily' );
		foreach ( array_chunk( $urls, 300, true ) as $part ) {
			$ph   = array();
			$args = array();
			foreach ( $part as $h => $v ) {
				$ph[] = '(%s,%s)';
				array_push( $args, $v[0], $h );
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$tu}` (url, url_hash) VALUES " . implode( ',', $ph ), $args ) );
			$in  = implode( ',', array_fill( 0, count( $part ), '%s' ) );
			$ids = $wpdb->get_results( $wpdb->prepare( "SELECT id, url_hash FROM `{$tu}` WHERE url_hash IN ({$in})", array_keys( $part ) ), ARRAY_A );
			$ph  = array();
			$args = array();
			foreach ( (array) $ids as $i ) {
				$v    = $part[ $i['url_hash'] ];
				$ph[] = '(%d,%s,%d,%d,%f)';
				array_push( $args, (int) $i['id'], $day, $v[1], $v[2], $v[3] );
			}
			if ( $ph ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO `{$td}` (url_id, day, clicks, impressions, pos_sum) VALUES " . implode( ',', $ph ) . ' ON DUPLICATE KEY UPDATE clicks = VALUES(clicks), impressions = VALUES(impressions), pos_sum = VALUES(pos_sum)', $args ) );
			}
			// phpcs:enable
		}
		return count( $urls );
	}

	/** Connect addresses to pages and categories. Unknown ones are tried again every week. */
	public static function map_new( $limit = 500 ) {
		global $wpdb;
		$t = self::t( 'gsc_urls' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, url FROM `{$t}` WHERE mapped_at IS NULL OR ( object_type = '' AND mapped_at < %s ) ORDER BY mapped_at ASC LIMIT %d", gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ), $limit ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			list( $type, $id ) = Urls::map( $r['url'] );
			$wpdb->update( $t, array( 'object_type' => $type, 'object_id' => $id, 'mapped_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return count( (array) $rows );
	}

	private static function clear() {
		global $wpdb;
		foreach ( array( 'gsc_urls', 'gsc_daily', 'gsc_monthly', 'gsc_queries' ) as $slug ) {
			$wpdb->query( 'DELETE FROM `' . self::t( $slug ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
		Expiring_Store::delete_prefix( 'seo_ev_' );
	}

	/** Keep daily rows for 16 months, then monthly totals. */
	public static function purge() {
		global $wpdb;
		$d   = self::t( 'gsc_daily' );
		$m   = self::t( 'gsc_monthly' );
		$cut = gmdate( 'Y-m-01', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "INSERT INTO `{$m}` (url_id, month, clicks, impressions, pos_sum) SELECT url_id, DATE_FORMAT(day,'%%Y-%%m-01') AS mo, SUM(clicks), SUM(impressions), SUM(pos_sum) FROM `{$d}` WHERE day < %s GROUP BY url_id, mo ON DUPLICATE KEY UPDATE clicks = VALUES(clicks), impressions = VALUES(impressions), pos_sum = VALUES(pos_sum)", $cut ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$d}` WHERE day < %s", $cut ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . self::t( 'gsc_queries' ) . '` WHERE end_day < %s', gmdate( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}

	/* Reading --------------------------------------------------------------- */

	/** Newest imported day, '' when nothing is stored. */
	public static function last_day() {
		return self::state()['newest'];
	}

	public static function covers( $start, $end ) {
		$s = self::state();
		return '' !== $s['newest'] && $s['newest'] >= $end && $s['oldest'] <= $start;
	}

	/** The latest $days full days with data, shifted back by $offset days. @return array{0:string,1:string} */
	public static function window( $days, $offset = 0 ) {
		$end = '' !== self::last_day() ? self::last_day() : self::final_day();
		$end = self::shift( $end, - (int) $offset );
		return array( self::shift( $end, 1 - (int) $days ), $end );
	}

	private static function shape( $clicks, $imp, $pos ) {
		$imp = (int) $imp;
		return array(
			'clicks'      => (int) $clicks,
			'impressions' => $imp,
			'ctr'         => $imp ? (int) $clicks / $imp : null,
			'position'    => $imp ? (float) $pos / $imp : null,
		);
	}

	/** Totals of one page over a window, all its address variants together. Null when nothing was imported for the window. */
	public static function total( $type, $id, $start, $end ) {
		global $wpdb;
		if ( ! self::covers( $start, $end ) ) {
			return null;
		}
		$u = self::t( 'gsc_urls' );
		$d = self::t( 'gsc_daily' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(d.clicks),0) c, COALESCE(SUM(d.impressions),0) i, COALESCE(SUM(d.pos_sum),0) p, COUNT(DISTINCT d.day) n FROM `{$u}` u JOIN `{$d}` d ON d.url_id = u.id WHERE u.object_type = %s AND u.object_id = %d AND d.day BETWEEN %s AND %s", $type, (int) $id, $start, $end ) );
		return array_merge( self::shape( $r->c, $r->i, $r->p ), array( 'days' => (int) $r->n ) );
	}

	/** Weekly series for charts. @return array[] */
	public static function weekly( $type, $id, $weeks = 26 ) {
		global $wpdb;
		list( $s, $e ) = self::window( 7 * $weeks );
		$u = self::t( 'gsc_urls' );
		$d = self::t( 'gsc_daily' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT FLOOR(DATEDIFF(d.day,%s)/7) w, SUM(d.clicks) c, SUM(d.impressions) i, SUM(d.pos_sum) p FROM `{$u}` u JOIN `{$d}` d ON d.url_id = u.id WHERE u.object_type = %s AND u.object_id = %d AND d.day BETWEEN %s AND %s GROUP BY w ORDER BY w", $s, $type, (int) $id, $s, $e ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array_merge( array( 'week' => self::shift( $s, 7 * (int) $r->w ) ), self::shape( $r->c, $r->i, $r->p ) );
		}
		return $out;
	}

	/**
	 * Totals of every page and category over a window. Uses the stored history, or asks Search Console while the
	 * history is still being collected.
	 *
	 * @return array<string,array>|\WP_Error "type:id" => type, id, url, clicks, impressions, ctr, position, variants[]
	 */
	public static function objects( $start, $end ) {
		global $wpdb;
		$out = array();
		$raw = array();
		if ( self::covers( $start, $end ) ) {
			$u = self::t( 'gsc_urls' );
			$d = self::t( 'gsc_daily' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$raw = (array) $wpdb->get_results( $wpdb->prepare( "SELECT u.url, u.object_type, u.object_id, SUM(d.clicks) c, SUM(d.impressions) i, SUM(d.pos_sum) p FROM `{$u}` u JOIN `{$d}` d ON d.url_id = u.id WHERE d.day BETWEEN %s AND %s AND u.object_type <> '' GROUP BY u.id", $start, $end ) );
		} else {
			$rows = Gsc::query_all( array( 'startDate' => $start, 'endDate' => $end, 'dimensions' => array( 'page' ) ), true );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			foreach ( $rows as $r ) {
				list( $type, $id ) = self::mapped( $r['keys'][0] );
				if ( '' !== $type ) {
					$raw[] = (object) array( 'url' => $r['keys'][0], 'object_type' => $type, 'object_id' => $id, 'c' => $r['clicks'], 'i' => $r['impressions'], 'p' => $r['position'] * $r['impressions'] );
				}
			}
		}
		$sum = array();
		foreach ( $raw as $r ) {
			$k = $r->object_type . ':' . $r->object_id;
			if ( ! isset( $sum[ $k ] ) ) {
				$sum[ $k ] = array( 'type' => $r->object_type, 'id' => (int) $r->object_id, 'c' => 0, 'i' => 0, 'p' => 0.0, 'best' => -1, 'url' => '', 'variants' => array() );
			}
			$sum[ $k ]['c']         += (int) $r->c;
			$sum[ $k ]['i']         += (int) $r->i;
			$sum[ $k ]['p']         += (float) $r->p;
			$sum[ $k ]['variants'][] = $r->url;
			if ( (int) $r->i > $sum[ $k ]['best'] ) {
				$sum[ $k ]['best'] = (int) $r->i;
				$sum[ $k ]['url']  = $r->url;
			}
		}
		foreach ( $sum as $k => $s ) {
			$out[ $k ] = array_merge( array( 'type' => $s['type'], 'id' => $s['id'], 'url' => $s['url'], 'variants' => $s['variants'] ), self::shape( $s['c'], $s['i'], $s['p'] ) );
		}
		return $out;
	}

	private static $mapped = array();

	private static function mapped( $url ) {
		if ( ! isset( self::$mapped[ $url ] ) ) {
			self::$mapped[ $url ] = Urls::map( $url );
		}
		return self::$mapped[ $url ];
	}

	/**
	 * Queries of one page. Stored, so a window is only asked once.
	 *
	 * @return array[]|\WP_Error query, clicks, impressions, position
	 */
	public static function queries( $url, $start, $end, $limit = 50 ) {
		global $wpdb;
		$t    = self::t( 'gsc_queries' );
		$hash = md5( (string) $url );
		$done = 'seo_ev_q_' . md5( $hash . $start . $end );
		if ( ! Expiring_Store::get( $done ) ) {
			$rows = Gsc::query(
				array(
					'startDate'             => $start,
					'endDate'               => $end,
					'dimensions'            => array( 'query' ),
					'dimensionFilterGroups' => array( array( 'filters' => array( array( 'dimension' => 'page', 'operator' => 'equals', 'expression' => $url ) ) ) ),
					'rowLimit'              => 250,
				),
				false
			);
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$wpdb->delete( $t, array( 'url_hash' => $hash, 'start_day' => $start, 'end_day' => $end ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $r ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$t,
					array(
						'url_hash'    => $hash,
						'start_day'   => $start,
						'end_day'     => $end,
						'query'       => mb_substr( (string) $r['keys'][0], 0, 190 ),
						'clicks'      => (int) $r['clicks'],
						'impressions' => (int) $r['impressions'],
						'position'    => (float) $r['position'],
					)
				);
			}
			Expiring_Store::set( $done, 1, 400 * DAY_IN_SECONDS );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT query, clicks, impressions, position FROM `{$t}` WHERE url_hash = %s AND start_day = %s AND end_day = %s ORDER BY impressions DESC LIMIT %d", $hash, $start, $end, (int) $limit ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array( 'query' => $r['query'], 'clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'], 'position' => round( (float) $r['position'], 1 ) );
			},
			(array) $rows
		);
	}

	/* Click curve ----------------------------------------------------------- */

	/**
	 * The site's own average click-through rate by position (last 90 days). A position is left out when there is not
	 * enough data for it; nothing is filled in from outside.
	 *
	 * @return array<int,array{ctr:float,pages:int,impressions:int}>
	 */
	public static function curve() {
		$hit = Expiring_Store::get( 'seo_ev_curve' );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		list( $s, $e ) = self::window( 90 );
		$all           = self::covers( $s, $e ) ? self::objects( $s, $e ) : array();
		$out           = array();
		if ( is_array( $all ) ) {
			$b = array();
			foreach ( $all as $o ) {
				$p = $o['position'] ? (int) round( $o['position'] ) : 0;
				if ( $p < 1 || $p > 20 || $o['impressions'] < 50 ) {
					continue;
				}
				$b[ $p ][] = array( $o['clicks'], $o['impressions'] );
			}
			foreach ( $b as $p => $rows ) {
				$imp = array_sum( array_column( $rows, 1 ) );
				if ( count( $rows ) >= 10 && $imp >= 2000 ) {
					$out[ $p ] = array( 'ctr' => array_sum( array_column( $rows, 0 ) ) / $imp, 'pages' => count( $rows ), 'impressions' => $imp );
				}
			}
			ksort( $out );
		}
		Expiring_Store::set( 'seo_ev_curve', $out, $out ? WEEK_IN_SECONDS : HOUR_IN_SECONDS );
		return $out;
	}

	/** What this site usually gets at a position, or null when that is not known. */
	public static function expected_ctr( $position ) {
		$c = self::curve();
		$p = (int) round( (float) $position );
		return isset( $c[ $p ] ) ? $c[ $p ]['ctr'] : null;
	}
}
