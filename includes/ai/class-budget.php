<?php
/**
 * What the AI costs, and the limits that stop it. A model with an unknown price is shown as unknown, never guessed.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Budget {

	/** Who is asking right now: manual, scan, publish, competitor, content ... Set by the code that starts a request. */
	public static $mode = 'manual';

	/** Background work leaves this share of the daily requests for people. */
	const SHARE = array(
		'scan'       => 0.4,
		'competitor' => 0.2,
		'report'     => 0.2,
		'visibility' => 0.1,
	);

	/** USD per million tokens: input, output. Longest matching prefix wins. */
	const PRICES = array(
		'claude-opus-5-5'   => array( 4, 20 ),
		'claude-sonnet-5-5' => array( 2, 10 ),
		'claude-haiku-5-5'  => array( 0.10, 0.50 ),
	);

	/** @return array{0:float,1:float}|null */
	public static function price( $model ) {
		$model = strtolower( preg_replace( '#^.*/#', '', (string) $model ) );
		foreach ( preg_split( '/[\r\n]+/', (string) Settings::get( 'ai_prices', '' ) ) as $line ) {
			if ( preg_match( '/^\s*(\S+?)\s*[:=\s]\s*([\d.]+)\s*[\/,;\s]\s*([\d.]+)\s*$/', $line, $m ) && strtolower( preg_replace( '#^.*/#', '', $m[1] ) ) === $model ) {
				return array( (float) $m[2], (float) $m[3] );
			}
		}
		foreach ( self::PRICES as $prefix => $p ) {
			if ( 0 === strpos( $model, $prefix ) ) {
				return $p;
			}
		}
		return null;
	}

	/** @return float|null USD */
	public static function cost( $model, $in, $out ) {
		$p = self::price( $model );
		return $p ? ( (int) $in * $p[0] + (int) $out * $p[1] ) / 1000000 : null;
	}

	/** @return array{cost:float,unknown:int,requests:int,limit:float} */
	public static function month() {
		global $wpdb;
		$t = Database::table( 'ai_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(cost),0) c, COALESCE(SUM(cost IS NULL AND tokens_in + tokens_out > 0),0) u, COUNT(*) n FROM `{$t}` WHERE created_at >= %s", gmdate( 'Y-m-01 00:00:00' ) ), ARRAY_A );
		return array( 'cost' => round( (float) $r['c'], 4 ), 'unknown' => (int) $r['u'], 'requests' => (int) $r['n'], 'limit' => (float) Settings::get( 'monthly_budget', 0 ) );
	}

	/** Why a request may not be sent now, or null. */
	public static function refuse( $kind, $model = '' ) {
		if ( 'test' === $kind ) {
			return null;
		}
		$limit = (int) Settings::get( 'daily_limit' );
		if ( $limit > 0 ) {
			$used = Store::usage_today();
			if ( $used >= $limit ) {
				/* translators: %d: requests per day */
				return self::error( sprintf( __( 'The daily AI request limit (%d) has been reached. Raise it in the AI Agent settings or try again tomorrow.', 'seo-suite' ), $limit ) );
			}
			if ( in_array( self::$mode, array( 'scan', 'publish', 'bulk', 'competitor', 'report', 'visibility' ), true ) ) {
				if ( $used >= ceil( $limit * 0.8 ) ) {
					return self::error( __( 'The rest of today\'s AI requests is kept for manual work.', 'seo-suite' ) );
				}
				$share = isset( self::SHARE[ self::$mode ] ) ? self::SHARE[ self::$mode ] : 0;
				if ( $share && Store::usage_today( self::$mode ) >= max( 1, floor( $limit * $share ) ) ) {
					return self::error( __( 'Today\'s share for background work has been used.', 'seo-suite' ) );
				}
			}
		}
		$budget = (float) Settings::get( 'monthly_budget', 0 );
		if ( $budget > 0 ) {
			if ( null === self::price( '' !== $model ? $model : Settings::model() ) ) {
				return self::error( __( 'A monthly budget is set, but the price of the selected model is not known. Enter it under AI Agent > Settings > Model prices, or remove the budget.', 'seo-suite' ) );
			}
			if ( self::month()['cost'] >= $budget ) {
				/* translators: %s: amount */
				return self::error( sprintf( __( 'The monthly AI budget ($%s) has been used up.', 'seo-suite' ), number_format( $budget, 2 ) ) );
			}
		}
		return null;
	}

	private static function error( $msg ) {
		return new \WP_Error( 'seo_suite_ai_limit', $msg, array( 'status' => 429 ) );
	}

	/**
	 * Expected cost of a number of pages, from what past pages really used. Null fields mean: not known.
	 *
	 * @return array{pages:int,based_on:int,tokens:int|null,low:float|null,high:float|null}
	 */
	public static function estimate( $pages, $kind = 'generate' ) {
		global $wpdb;
		$t     = Database::table( 'ai_log' );
		$model = Settings::model();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT tokens_in i, tokens_out o FROM `{$t}` WHERE kind = %s AND model = %s AND ok = 1 AND tokens_in > 0 ORDER BY id DESC LIMIT 50", $kind, $model ), ARRAY_A );
		$out  = array( 'pages' => (int) $pages, 'based_on' => count( $rows ), 'tokens' => null, 'low' => null, 'high' => null, 'model' => $model );
		if ( count( $rows ) < 3 ) {
			return $out;
		}
		$in            = array_sum( array_column( $rows, 'i' ) ) / count( $rows );
		$ou            = array_sum( array_column( $rows, 'o' ) ) / count( $rows );
		$out['tokens'] = (int) round( ( $in + $ou ) * $pages );
		$c             = self::cost( $model, $in * $pages, $ou * $pages );
		if ( null !== $c ) {
			$out['low']  = round( $c * 0.7, 3 );
			$out['high'] = round( $c * 1.6, 3 );
		}
		return $out;
	}
}
