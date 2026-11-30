<?php
/**
 * Did a change help? Compares the page before and after with similar pages nobody touched.
 *
 * The answer is "Insufficient data" whenever the numbers cannot carry a conclusion. Nothing is undone automatically.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Results {

	const CHECKPOINTS = array( 7, 14, 28, 56, 90 );
	const MIN_CLICKS  = 100;
	const MIN_IMP     = 1000;
	const MIN_PLACEBO = 20;

	public static function labels() {
		return array(
			'improved'     => __( 'Improved', 'seo-suite' ),
			'declined'     => __( 'Declined', 'seo-suite' ),
			'neutral'      => __( 'No clear change', 'seo-suite' ),
			'insufficient' => __( 'Insufficient data', 'seo-suite' ),
			'inconclusive' => __( 'Inconclusive', 'seo-suite' ),
		);
	}

	public static function label( array $r ) {
		$l = self::labels();
		if ( isset( $l[ $r['verdict'] ] ) ) {
			return $l[ $r['verdict'] ];
		}
		if ( ! empty( $r['reverted_at'] ) ) {
			return __( 'Undone', 'seo-suite' );
		}
		return $r['measure'] ? __( 'Being measured', 'seo-suite' ) : '';
	}

	/** The day the change began to count: Google's next visit, at the latest three weeks after it. */
	private static function start_day( array $r ) {
		$cap = strtotime( $r['applied_at'] . ' UTC' ) + Stability::CRAWL_WAIT * DAY_IN_SECONDS;
		if ( $r['recrawled_at'] ) {
			return gmdate( 'Y-m-d', min( $cap, strtotime( $r['recrawled_at'] . ' UTC' ) ) + DAY_IN_SECONDS );
		}
		return \SEO_Suite\AI\Gsc::configured() ? gmdate( 'Y-m-d', $cap + DAY_IN_SECONDS ) : gmdate( 'Y-m-d', strtotime( $r['applied_at'] . ' UTC' ) + DAY_IN_SECONDS );
	}

	/** Work through the measurements that are due. */
	public static function run( $limit = 10 ) {
		global $wpdb;
		$t = Database::table( 'changes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE measure = 1 AND next_check IS NOT NULL AND next_check <= %s ORDER BY next_check ASC LIMIT %d", gmdate( 'Y-m-d H:i:s' ), $limit ), ARRAY_A );
		foreach ( $rows as $r ) {
			self::measure( $r );
		}
		return count( $rows );
	}

	private static function measure( array $r ) {
		global $wpdb;
		$t     = Database::table( 'changes' );
		$tr    = Database::table( 'change_results' );
		$start = self::start_day( $r );
		$last  = Stats::last_day();
		$age   = '' === $last ? -1 : (int) floor( ( strtotime( $last . ' UTC' ) - strtotime( $start . ' UTC' ) ) / DAY_IN_SECONDS ) + 1;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$done  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT checkpoint FROM `{$tr}` WHERE change_id = %d", (int) $r['id'] ) ) );
		$set   = array();
		foreach ( self::CHECKPOINTS as $cp ) {
			if ( in_array( $cp, $done, true ) || $age < $cp ) {
				continue;
			}
			$res = self::compare( $r, $cp, $start );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert( $tr, array( 'change_id' => (int) $r['id'], 'checkpoint' => $cp, 'data' => wp_json_encode( $res ), 'verdict' => $res['verdict'], 'confidence' => $res['confidence'], 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
			$done[] = $cp;
			if ( isset( $res['before'] ) && ! $r['baseline'] ) {
				$set['baseline'] = wp_json_encode( self::baseline( $r ) );
				$r['baseline']   = $set['baseline'];
			}
			if ( 56 === $cp ) {
				$set['verdict'] = self::verdict( $r, $res );
			}
		}
		$left               = array_diff( self::CHECKPOINTS, $done );
		$set['next_check']  = null;
		if ( $left ) {
			$due               = strtotime( $start . ' UTC' ) + ( min( $left ) + 3 ) * DAY_IN_SECONDS;
			$set['next_check'] = gmdate( 'Y-m-d H:i:s', max( time() + 12 * HOUR_IN_SECONDS, $due ) );
			if ( strtotime( $r['applied_at'] . ' UTC' ) < time() - 200 * DAY_IN_SECONDS ) {
				$set['next_check'] = null; // No Search Console data arrived in all that time.
				$set['verdict']    = '' !== $r['verdict'] ? $r['verdict'] : ( isset( $set['verdict'] ) ? $set['verdict'] : 'insufficient' );
			}
		}
		$wpdb->update( $t, $set, array( 'id' => (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( isset( $set['verdict'] ) && 'declined' === $set['verdict'] ) {
			$name = Urls::describe( $r['object_type'], (int) $r['object_id'] )['title'];
			/* translators: %s: page title */
			Alerts::add( 'results', 'declined', 2, sprintf( __( '%s did worse after a change. You can restore the old version.', 'seo-suite' ), $name ), array( 'change' => (int) $r['id'] ), array( 'type' => $r['object_type'], 'id' => (int) $r['object_id'], 'ref' => (int) $r['id'] ) );
		}
	}

	/** 28 and 56 full days before the change, and the same days a year earlier when they are stored. */
	private static function baseline( array $r ) {
		$day = substr( $r['applied_at'], 0, 10 );
		$out = array();
		foreach ( array( 28, 56 ) as $n ) {
			$out[ 'd' . $n ] = Stats::total( $r['object_type'], $r['object_id'], Stats::shift( $day, -$n ), Stats::shift( $day, -1 ) );
		}
		$out['last_year'] = Stats::total( $r['object_type'], $r['object_id'], Stats::shift( $day, -364 ), Stats::shift( $day, -337 ) );
		$q                = Stats::queries( $r['url'], Stats::shift( $day, -28 ), Stats::shift( $day, -1 ), 20 );
		$out['queries']   = is_wp_error( $q ) ? null : $q;
		return $out;
	}

	private static function enough( $s ) {
		return $s && ( $s['clicks'] >= self::MIN_CLICKS || $s['impressions'] >= self::MIN_IMP );
	}

	/** Change of a page between two windows as a factor (per day), by clicks or by click-through rate. Null = not computable. */
	private static function factor( $before, $after, $days_b, $days_a, $metric ) {
		if ( 'ctr' === $metric ) {
			return $before['impressions'] && $after['impressions'] && $before['clicks'] ? ( ( $after['clicks'] + 0.5 ) / $after['impressions'] ) / ( ( $before['clicks'] + 0.5 ) / $before['impressions'] ) : null;
		}
		return $before['clicks'] ? ( ( $after['clicks'] + 0.5 ) / $days_a ) / ( ( $before['clicks'] + 0.5 ) / $days_b ) : null;
	}

	/** @return array */
	public static function compare( array $r, $cp, $start ) {
		$day  = substr( $r['applied_at'], 0, 10 );
		$n    = min( 28, (int) $cp );
		$a0   = Stats::shift( $start, $cp - $n );
		$a1   = Stats::shift( $start, $cp - 1 );
		$b0   = Stats::shift( $day, -28 );
		$b1   = Stats::shift( $day, -1 );
		$out  = array( 'verdict' => 'insufficient', 'confidence' => '', 'why' => '', 'windows' => array( $b0, $b1, $a0, $a1 ) );
		$b    = Stats::total( $r['object_type'], $r['object_id'], $b0, $b1 );
		$a    = Stats::total( $r['object_type'], $r['object_id'], $a0, $a1 );
		if ( null === $b || null === $a ) {
			$out['why'] = __( 'Search Console data for these days is not stored.', 'seo-suite' );
			return $out;
		}
		$out['before']  = $b;
		$out['after']   = $a;
		$out['updates'] = Google_Events::between( Stats::shift( $a0, -7 ), $a1 );
		$ly             = Stats::total( $r['object_type'], $r['object_id'], Stats::shift( $a0, -364 ), Stats::shift( $a1, -364 ) );
		$out['last_year'] = $ly;
		$scale          = $n / 28;
		if ( ! self::enough( $b ) || ! ( $a['clicks'] >= self::MIN_CLICKS * $scale || $a['impressions'] >= self::MIN_IMP * $scale ) ) {
			/* translators: 1: clicks, 2: impressions */
			$out['why'] = sprintf( __( 'Needs at least %1$d clicks or %2$d impressions before and after.', 'seo-suite' ), self::MIN_CLICKS, self::MIN_IMP );
			return $out;
		}
		$metric        = $b['clicks'] >= self::MIN_CLICKS ? 'clicks' : 'ctr';
		$out['metric'] = $metric;
		$f             = self::factor( $b, $a, 28, $n, $metric );
		if ( null === $f ) {
			$out['why'] = __( 'The page had no clicks before the change.', 'seo-suite' );
			return $out;
		}
		list( $control, $placebo, $count ) = self::others( $r, $b, array( $b0, $b1, $a0, $a1 ), $n, $metric );
		$out['control'] = $control;
		$out['similar'] = $count;
		$out['raw']     = round( ( $f - 1 ) * 100, 1 );
		if ( null === $control || count( $placebo ) < self::MIN_PLACEBO ) {
			$out['why'] = __( 'Too few comparable unchanged pages to tell the effect from normal ups and downs.', 'seo-suite' );
			return $out;
		}
		$noise = array();
		foreach ( $placebo as $p ) {
			$noise[] = abs( log( $p / $control ) );
		}
		sort( $noise );
		$band               = $noise[ (int) floor( 0.9 * ( count( $noise ) - 1 ) ) ];
		$effect             = log( $f / $control );
		$out['effect']      = round( ( exp( $effect ) - 1 ) * 100, 1 );
		$out['noise']       = round( ( exp( $band ) - 1 ) * 100, 1 );
		$out['placebo']     = count( $placebo );
		$out['verdict']     = $effect > $band ? 'improved' : ( $effect < -$band ? 'declined' : 'neutral' );
		$out['confidence']  = $out['updates'] ? 'low' : ( $cp >= 56 && abs( $effect ) > 1.5 * $band ? 'high' : 'medium' );
		if ( $out['updates'] ) {
			$out['why'] = __( 'Google ran a ranking update in this period, so the cause is less certain.', 'seo-suite' );
		}
		return $out;
	}

	/**
	 * Unchanged pages of the same kind: the control factor (median of similar-size pages) and all single factors.
	 *
	 * @return array{0:float|null,1:float[],2:int}
	 */
	private static function others( array $r, array $b, array $w, $n, $metric ) {
		global $wpdb;
		static $cache = array();
		$k = implode( '|', $w );
		if ( ! isset( $cache[ $k ] ) ) {
			$t = Database::table( 'changes' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$touched = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT CONCAT(object_type,':',object_id) FROM `{$t}` WHERE strategy <> 'minor' AND applied_at BETWEEN %s AND %s", $w[0] . ' 00:00:00', $w[3] . ' 23:59:59' ) );
			$cache   = array( $k => array( Stats::objects( $w[0], $w[1] ), Stats::objects( $w[2], $w[3] ), array_flip( $touched ) ) ); // One pair of windows at a time, to save memory.
		}
		list( $before, $after, $touched ) = $cache[ $k ];
		if ( is_wp_error( $before ) || is_wp_error( $after ) ) {
			return array( null, array(), 0 );
		}
		$kind    = self::kind( $r['object_type'], (int) $r['object_id'] );
		$similar = array();
		$all     = array();
		foreach ( $before as $key => $o ) {
			if ( isset( $touched[ $key ] ) || $o['type'] !== $r['object_type'] || $key === $r['object_type'] . ':' . $r['object_id'] || $o['impressions'] < 200 || $o['clicks'] < 5 ) {
				continue;
			}
			$x = isset( $after[ $key ] ) ? $after[ $key ] : array( 'clicks' => 0, 'impressions' => 0 );
			$f = self::factor( $o, $x, 28, $n, $metric );
			if ( null === $f || $f <= 0 ) {
				continue;
			}
			$base = 'clicks' === $metric ? 'clicks' : 'impressions';
			if ( $o[ $base ] < 0.33 * $b[ $base ] || $o[ $base ] > 3 * $b[ $base ] ) {
				continue;
			}
			$all[] = $f;
			if ( self::kind( $o['type'], $o['id'] ) === $kind ) {
				$similar[] = $f;
			}
		}
		$use = count( $similar ) >= self::MIN_PLACEBO ? $similar : $all;
		if ( count( $use ) < 5 ) {
			return array( null, $use, count( $use ) );
		}
		sort( $use );
		$m = (int) floor( count( $use ) / 2 );
		return array( count( $use ) % 2 ? $use[ $m ] : ( $use[ $m - 1 ] + $use[ $m ] ) / 2, $use, count( $use ) );
	}

	private static function kind( $type, $id ) {
		if ( 'post' === $type ) {
			return (string) get_post_type( $id );
		}
		$t = 'term' === $type ? get_term( $id ) : null;
		return $t && ! is_wp_error( $t ) ? $t->taxonomy : $type;
	}

	/** Final verdict after 56 days: both the 28- and the 56-day check must agree. */
	private static function verdict( array $r, array $res56 ) {
		global $wpdb;
		if ( '' !== (string) $r['disturbed'] ) {
			return 'inconclusive';
		}
		$tr = Database::table( 'change_results' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$v28 = (string) $wpdb->get_var( $wpdb->prepare( "SELECT verdict FROM `{$tr}` WHERE change_id = %d AND checkpoint = 28", (int) $r['id'] ) );
		if ( 'insufficient' === $res56['verdict'] ) {
			return 'insufficient';
		}
		return $v28 === $res56['verdict'] ? $v28 : 'neutral';
	}
}
