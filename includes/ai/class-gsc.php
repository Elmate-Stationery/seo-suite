<?php
/**
 * Google Search Console (read-only) through a service account. No OAuth redirect needed.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Expiring_Store;

defined( 'ABSPATH' ) || exit;

final class Gsc {

	const TOKEN = 'seo_suite_gsc_token';

	const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

	public static function configured() {
		return Secrets::has( 'gsc' ) && '' !== trim( (string) Settings::get( 'gsc_site' ) );
	}

	private static function credentials() {
		$j = json_decode( Secrets::get( 'gsc' ), true );
		return is_array( $j ) && ! empty( $j['client_email'] ) && ! empty( $j['private_key'] ) ? $j : null;
	}

	private static function b64( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/** @return string|\WP_Error */
	private static function token( $scope = self::SCOPE ) {
		$key    = self::SCOPE === $scope ? self::TOKEN : self::TOKEN . '_' . substr( md5( $scope ), 0, 8 );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$c = self::credentials();
		if ( ! $c || ! function_exists( 'openssl_sign' ) ) {
			return new \WP_Error( 'seo_suite_gsc_creds', __( 'Search Console is not set up (service account JSON missing or OpenSSL unavailable).', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$now   = time();
		$head  = self::b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claim = self::b64(
			wp_json_encode(
				array(
					'iss'   => $c['client_email'],
					'scope' => $scope,
					'aud'   => 'https://oauth2.googleapis.com/token',
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);
		$sig   = '';
		if ( ! openssl_sign( $head . '.' . $claim, $sig, $c['private_key'], OPENSSL_ALGO_SHA256 ) ) {
			return new \WP_Error( 'seo_suite_gsc_sign', __( 'The service account private key could not be used.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 20,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $head . '.' . $claim . '.' . self::b64( $sig ),
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'seo_suite_gsc_http', $res->get_error_message(), array( 'status' => 502 ) );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			$msg = is_array( $body ) && isset( $body['error_description'] ) ? (string) $body['error_description'] : __( 'Google refused the service account.', 'seo-suite' );
			return new \WP_Error( 'seo_suite_gsc_auth', substr( wp_strip_all_tags( $msg ), 0, 200 ), array( 'status' => 400 ) );
		}
		set_transient( $key, $body['access_token'], max( 60, min( 3300, (int) ( isset( $body['expires_in'] ) ? $body['expires_in'] : 3600 ) - 120 ) ) );
		return $body['access_token'];
	}

	/** @return array|\WP_Error Rows from searchAnalytics.query. */
	public static function query( array $body, $use_cache = true ) {
		$cache = 'ai_gsc_' . md5( (string) Settings::get( 'gsc_site' ) . wp_json_encode( $body ) );
		$hit   = $use_cache && self::configured() ? Expiring_Store::get( $cache ) : null;
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$data = self::post( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( (string) Settings::get( 'gsc_site' ) ) . '/searchAnalytics/query', $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$rows = isset( $data['rows'] ) && is_array( $data['rows'] ) ? $data['rows'] : array();
		if ( $use_cache ) {
			Expiring_Store::set( $cache, $rows, 6 * HOUR_IN_SECONDS );
		}
		return $rows;
	}

	/** All rows of a query, page by page. Stops at 200,000 rows. */
	public static function query_all( array $body, $use_cache = false ) {
		$out   = array();
		$limit = 25000;
		for ( $start = 0; $start < 200000; $start += $limit ) {
			$rows = self::query( array_merge( $body, array( 'rowLimit' => $limit, 'startRow' => $start ) ), $use_cache );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$out = array_merge( $out, $rows );
			if ( count( $rows ) < $limit ) {
				break;
			}
		}
		return $out;
	}

	/** What Google stores about one address. Needs "Full" permission on the property. @return array|\WP_Error */
	public static function inspect( $url ) {
		$data = self::post( 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', array( 'inspectionUrl' => $url, 'siteUrl' => (string) Settings::get( 'gsc_site' ) ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( ! isset( $data['inspectionResult']['indexStatusResult'] ) || ! is_array( $data['inspectionResult']['indexStatusResult'] ) ) {
			return new \WP_Error( 'seo_suite_gsc_api', __( 'Google returned no index information for this address.', 'seo-suite' ), array( 'status' => 502 ) );
		}
		return $data['inspectionResult']['indexStatusResult'];
	}

	/** @return array|\WP_Error */
	private static function post( $url, array $body ) {
		if ( ! self::configured() ) {
			return new \WP_Error( 'seo_suite_gsc_off', __( 'Connect Search Console in the AI Agent settings first.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		return self::call( $url, $body );
	}

	/** Request to a Google API with the service account. @return array|\WP_Error */
	public static function call( $url, array $body, $scope = self::SCOPE ) {
		$token = self::token( $scope );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 45,
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'seo_suite_gsc_http', $res->get_error_message(), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			$msg = is_array( $data ) && isset( $data['error']['message'] ) ? (string) $data['error']['message'] : 'HTTP ' . $code;
			return new \WP_Error( 'seo_suite_gsc_api', substr( wp_strip_all_tags( $msg ), 0, 250 ), array( 'status' => 400, 'http_code' => $code ) );
		}
		return $data;
	}

	/** Date range ending 3 days ago (Search Console data lags). */
	public static function range( $days, $offset_days = 0 ) {
		$end   = time() - ( 3 + (int) $offset_days ) * DAY_IN_SECONDS;
		$start = $end - ( (int) $days - 1 ) * DAY_IN_SECONDS;
		return array( gmdate( 'Y-m-d', $start ), gmdate( 'Y-m-d', $end ) );
	}

	/**
	 * Per-page totals.
	 *
	 * @return array<string,array{clicks:float,impressions:float,ctr:float,position:float}>|\WP_Error
	 */
	public static function pages( $start, $end ) {
		$rows = self::query_all( array( 'startDate' => $start, 'endDate' => $end, 'dimensions' => array( 'page' ) ), true );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out = array();
		foreach ( $rows as $r ) {
			$out[ $r['keys'][0] ] = self::stat( $r );
		}
		return $out;
	}

	/** @return array[]|\WP_Error Rows of page + query. */
	public static function page_queries( $start, $end ) {
		$rows = self::query( array( 'startDate' => $start, 'endDate' => $end, 'dimensions' => array( 'page', 'query' ), 'rowLimit' => 5000 ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array_merge( array( 'page' => $r['keys'][0], 'query' => $r['keys'][1] ), self::stat( $r ) );
		}
		return $out;
	}

	private static function stat( array $r ) {
		return array(
			'clicks'      => (float) $r['clicks'],
			'impressions' => (float) $r['impressions'],
			'ctr'         => (float) $r['ctr'],
			'position'    => (float) $r['position'],
		);
	}

	/** Stats for one URL over a range (used by title tests). */
	public static function page_stat( $url, $start, $end ) {
		$rows = self::query(
			array(
				'startDate'            => $start,
				'endDate'              => $end,
				'dimensions'           => array( 'page' ),
				'dimensionFilterGroups' => array( array( 'filters' => array( array( 'dimension' => 'page', 'operator' => 'equals', 'expression' => $url ) ) ) ),
				'rowLimit'             => 1,
			)
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return $rows ? self::stat( $rows[0] ) : array( 'clicks' => 0.0, 'impressions' => 0.0, 'ctr' => 0.0, 'position' => 0.0 );
	}

	/** Map a Search Console URL to a post ID (0 if none). */
	public static function post_id( $url ) {
		list( $type, $id ) = \SEO_Suite\Evidence\Urls::map( $url );
		return 'post' === $type ? (int) $id : 0;
	}
}
