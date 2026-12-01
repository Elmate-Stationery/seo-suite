<?php
/**
 * Google Analytics 4: visits from organic search, as Analytics reports them. Optional and read-only.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Gsc;
use SEO_Suite\AI\Secrets;
use SEO_Suite\AI\Settings;

defined( 'ABSPATH' ) || exit;

final class Analytics {

	const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

	public function register() {
		add_filter( 'seo_suite_report_data', array( __CLASS__, 'report' ), 11, 4 );
	}

	public static function configured() {
		return '' !== (string) Settings::get( 'ga4_property' ) && Secrets::has( 'gsc' );
	}

	/** @return array{sessions:int,engaged:int,events:float}|\WP_Error */
	public static function organic( $start, $end ) {
		if ( ! self::configured() ) {
			return new \WP_Error( 'seo_suite_ga4_off', __( 'Google Analytics is not connected.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$key = 'seo_suite_ga4_' . md5( Settings::get( 'ga4_property' ) . $start . $end );
		$c   = get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		$body = Gsc::call(
			'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode( (string) Settings::get( 'ga4_property' ) ) . ':runReport',
			array(
				'dateRanges'      => array( array( 'startDate' => $start, 'endDate' => $end ) ),
				'metrics'         => array( array( 'name' => 'sessions' ), array( 'name' => 'engagedSessions' ), array( 'name' => 'keyEvents' ) ),
				'dimensionFilter' => array( 'filter' => array( 'fieldName' => 'sessionDefaultChannelGroup', 'stringFilter' => array( 'value' => 'Organic Search' ) ) ),
			),
			self::SCOPE
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$out = self::parse( $body );
		set_transient( $key, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/** No rows means Analytics counted none. */
	public static function parse( array $body ) {
		$v = isset( $body['rows'][0]['metricValues'] ) && is_array( $body['rows'][0]['metricValues'] ) ? array_column( $body['rows'][0]['metricValues'], 'value' ) : array();
		return array( 'sessions' => isset( $v[0] ) ? (int) $v[0] : 0, 'engaged' => isset( $v[1] ) ? (int) $v[1] : 0, 'events' => isset( $v[2] ) ? (float) $v[2] : 0.0 );
	}

	public static function report( $d, $kind, $start, $end ) {
		if ( ! self::configured() ) {
			return $d;
		}
		$label = __( 'Google Analytics, visits from organic search', 'seo-suite' );
		$say   = static function ( $x ) {
			/* translators: 1: sessions, 2: engaged sessions, 3: key events */
			return is_wp_error( $x ) ? __( 'No data', 'seo-suite' ) : sprintf( __( '%1$d sessions, %2$d engaged, %3$s key events', 'seo-suite' ), $x['sessions'], $x['engaged'], $x['events'] );
		};
		$now   = self::organic( $start, $end );
		$d['extra'][] = array( $label, $say( $now ) );
		if ( ! is_wp_error( $now ) && isset( $d['compared'] ) ) {
			$d['extra'][] = array( $label . ' ' . __( '(before)', 'seo-suite' ), $say( self::organic( $d['compared'][0], $d['compared'][1] ) ) );
		}
		return $d;
	}
}
