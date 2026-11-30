<?php
/**
 * Dates of Google's own ranking updates, from the public Search Status Dashboard.
 * A result measured during an update is less certain, because the update may be the cause.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

defined( 'ABSPATH' ) || exit;

final class Google_Events {

	const KEY = 'seo_suite_google_events';
	const URL = 'https://status.search.google.com/incidents.json';

	/** @return array{at:int,items:array,error:string} */
	public static function all() {
		$d = get_option( self::KEY, array() );
		return array_merge( array( 'at' => 0, 'items' => array(), 'error' => '' ), is_array( $d ) ? $d : array() );
	}

	public static function refresh() {
		$d   = self::all();
		$res = wp_remote_get( self::URL, array( 'timeout' => 20 ) );
		$raw = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $raw ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			$d['error'] = is_wp_error( $res ) ? $res->get_error_message() : __( 'The list of Google updates could not be read.', 'seo-suite' );
			$d['at']    = time();
			update_option( self::KEY, $d, false );
			return false;
		}
		$items = array();
		foreach ( $raw as $i ) {
			$name = is_array( $i ) && isset( $i['external_desc'] ) ? wp_strip_all_tags( (string) $i['external_desc'] ) : '';
			$ids  = strtolower( (string) wp_json_encode( array( isset( $i['service_name'] ) ? $i['service_name'] : '', isset( $i['affected_products'] ) ? $i['affected_products'] : '' ) ) );
			if ( empty( $i['begin'] ) || ! strtotime( (string) $i['begin'] ) || false === strpos( $ids, 'ranking' ) ) {
				continue;
			}
			if ( strtotime( (string) $i['begin'] ) < time() - 500 * DAY_IN_SECONDS ) {
				continue;
			}
			$items[] = array(
				'name'  => mb_substr( $name, 0, 120 ),
				'begin' => gmdate( 'Y-m-d', strtotime( (string) $i['begin'] ) ),
				'end'   => ! empty( $i['end'] ) && strtotime( (string) $i['end'] ) ? gmdate( 'Y-m-d', strtotime( (string) $i['end'] ) ) : '',
			);
		}
		usort( $items, static function ( $a, $b ) {
			return strcmp( $b['begin'], $a['begin'] );
		} );
		update_option( self::KEY, array( 'at' => time(), 'items' => array_slice( $items, 0, 60 ), 'error' => '' ), false );
		return true;
	}

	/** Updates that were running at any time between two days. */
	public static function between( $start, $end ) {
		return array_values(
			array_filter(
				self::all()['items'],
				static function ( $i ) use ( $start, $end ) {
					return $i['begin'] <= $end && ( '' === $i['end'] ? gmdate( 'Y-m-d' ) : $i['end'] ) >= $start;
				}
			)
		);
	}
}
