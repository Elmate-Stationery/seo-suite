<?php
/**
 * Figures about search phrases from outside: a connected service or a file the administrator imports.
 * Every figure keeps its source and date. What no source delivered stays empty.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\AI\Budget;
use SEO_Suite\AI\Gate;
use SEO_Suite\AI\Secrets;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Store;
use SEO_Suite\Competitors\Keywords;
use SEO_Suite\Database;
use SEO_Suite\Evidence\Audit;

defined( 'ABSPATH' ) || exit;

final class Keyword_Data {

	const KEEP  = 30; // Days before a figure may be asked again.
	const OLD   = 400;
	const CHUNK = 100;

	public function register() {
		add_filter( 'seo_suite_keyword_data', array( __CLASS__, 'stored' ), 5, 3 );
		add_action( 'seo_suite_evidence_daily', array( __CLASS__, 'purge' ) );
	}

	private static function t() {
		return Database::table( 'keyword_data' );
	}

	/** Services: id => label, fetch( string[] $phrases ) returning rows or WP_Error, ready. */
	public static function providers() {
		return (array) apply_filters(
			'seo_suite_keyword_providers',
			array(
				'dataforseo' => array( 'label' => 'DataForSEO', 'fetch' => array( __CLASS__, 'dataforseo' ), 'ready' => Secrets::has( 'dataforseo' ) ),
			)
		);
	}

	public static function ready() {
		$out = array();
		foreach ( self::providers() as $id => $p ) {
			if ( ! empty( $p['ready'] ) && is_callable( $p['fetch'] ) ) {
				$out[ $id ] = (string) $p['label'];
			}
		}
		return $out;
	}

	private static function num( $v ) {
		return is_numeric( $v ) && $v >= 0 ? $v + 0 : null;
	}

	/** @param array $row phrase, volume, difficulty, position, date, area. At least one figure, or "empty" for: the service knows nothing. */
	public static function save( $provider, array $row ) {
		global $wpdb;
		$term = isset( $row['phrase'] ) ? Keywords::norm( $row['phrase'] ) : '';
		$date = isset( $row['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row['date'] ) ? $row['date'] : gmdate( 'Y-m-d' );
		$v    = array();
		foreach ( array( 'volume', 'difficulty', 'position' ) as $k ) {
			$v[ $k ] = isset( $row[ $k ] ) ? self::num( $row[ $k ] ) : null;
		}
		if ( null !== $v['difficulty'] && $v['difficulty'] > 100 ) {
			$v['difficulty'] = null;
		}
		if ( null !== $v['position'] && $v['position'] < 1 ) {
			$v['position'] = null;
		}
		if ( '' === $term || mb_strlen( $term ) > 100 || ( null === $v['volume'] && null === $v['difficulty'] && null === $v['position'] && empty( $row['empty'] ) ) ) {
			return false;
		}
		$wpdb->replace( // phpcs:ignore WordPress.DB
			self::t(),
			$v + array( 'term' => $term, 'provider' => mb_substr( sanitize_text_field( $provider ), 0, 40 ), 'area' => isset( $row['area'] ) ? mb_substr( sanitize_text_field( $row['area'] ), 0, 60 ) : '', 'data_date' => $date, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) )
		);
		return true;
	}

	/** Newest figures of some phrases. @return array<string,array> */
	public static function of( array $phrases ) {
		global $wpdb;
		$norm = array();
		foreach ( $phrases as $p ) {
			if ( is_scalar( $p ) ) {
				$norm[ Keywords::norm( $p ) ] = (string) $p;
			}
		}
		unset( $norm[''] );
		$t   = self::t();
		$out = array();
		foreach ( array_chunk( array_map( 'strval', array_keys( $norm ) ), 200 ) as $c ) {
			$in = implode( ',', array_fill( 0, count( $c ), '%s' ) );
			// phpcs:ignore WordPress.DB
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE term IN ({$in}) ORDER BY data_date ASC, id ASC", $c ), ARRAY_A ) as $r ) {
				if ( ( null === $r['volume'] && null === $r['difficulty'] && null === $r['position'] ) || ! isset( $norm[ $r['term'] ] ) ) {
					continue;
				}
				$out[ $r['term'] ] = array(
					'phrase'     => $norm[ $r['term'] ],
					'provider'   => $r['provider'] . ( '' !== $r['area'] ? ' (' . $r['area'] . ')' : '' ),
					'date'       => $r['data_date'],
					'volume'     => null === $r['volume'] ? null : (int) $r['volume'],
					'difficulty' => null === $r['difficulty'] ? null : (int) $r['difficulty'],
					'position'   => null === $r['position'] ? null : round( (float) $r['position'], 1 ),
				);
			}
		}
		return $out;
	}

	public static function stored( $rows, $seed, $phrases ) {
		return array_merge( (array) $rows, array_values( self::of( array_merge( array( (string) $seed ), (array) $phrases ) ) ) );
	}

	/** Ask a service. Only on a click: services charge for it. @return array|\WP_Error */
	public static function fetch( $provider, array $phrases ) {
		global $wpdb;
		$all = self::providers();
		if ( ! isset( $all[ $provider ] ) || empty( $all[ $provider ]['ready'] ) ) {
			return new \WP_Error( 'seo_suite_kd_off', __( 'No keyword service is connected. Figures stay empty.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$want = array();
		foreach ( $phrases as $p ) {
			$n = is_scalar( $p ) ? Keywords::norm( sanitize_text_field( (string) $p ) ) : '';
			if ( '' !== $n && mb_strlen( $n ) <= 80 && count( explode( ' ', $n ) ) <= 10 ) {
				$want[ $n ] = $n;
			}
		}
		$want  = array_slice( array_values( $want ), 0, self::CHUNK );
		$label = (string) $all[ $provider ]['label'];
		if ( $want ) {
			$t  = self::t();
			$in = implode( ',', array_fill( 0, count( $want ), '%s' ) );
			// phpcs:ignore WordPress.DB
			$fresh = (array) $wpdb->get_col( $wpdb->prepare( "SELECT term FROM `{$t}` WHERE provider = %s AND updated_at > %s AND term IN ({$in})", array_merge( array( $label, gmdate( 'Y-m-d H:i:s', time() - self::KEEP * DAY_IN_SECONDS ) ), $want ) ) );
			$want  = array_values( array_diff( $want, $fresh ) );
		}
		if ( $want ) {
			$rows = call_user_func( $all[ $provider ]['fetch'], $want );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$seen = array();
			foreach ( (array) $rows as $r ) {
				if ( is_array( $r ) && isset( $r['phrase'] ) && self::save( $label, $r ) ) {
					$seen[ Keywords::norm( $r['phrase'] ) ] = true;
				}
			}
			foreach ( $want as $w ) {
				if ( ! isset( $seen[ $w ] ) ) {
					self::save( $label, array( 'phrase' => $w, 'empty' => true ) ); // Not asked again every time.
				}
			}
			Audit::log( 'keyword_data', array( 'service' => $label, 'phrases' => count( $want ) ) );
		}
		return array( 'asked' => count( $want ), 'items' => array_values( self::of( $phrases ) ) );
	}

	/** DataForSEO: Google Ads search volume and their own difficulty figure. */
	public static function dataforseo( array $phrases ) {
		$loc  = (int) Settings::get( 'kd_location' );
		$lang = sanitize_text_field( (string) Settings::get( 'kd_language' ) );
		if ( $loc < 1 || '' === $lang ) {
			return new \WP_Error( 'seo_suite_kd_setup', __( 'Set the location code and language of the keyword service first.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$body = array( array( 'keywords' => array_values( $phrases ), 'location_code' => $loc, 'language_code' => $lang ) );
		$vol  = self::call( 'https://api.dataforseo.com/v3/keywords_data/google_ads/search_volume/live', $body );
		if ( is_wp_error( $vol ) ) {
			return $vol;
		}
		$out = array();
		foreach ( $vol as $r ) {
			if ( isset( $r['keyword'] ) ) {
				$out[ $r['keyword'] ] = array( 'phrase' => $r['keyword'], 'volume' => isset( $r['search_volume'] ) ? $r['search_volume'] : null, 'area' => $loc . '/' . $lang );
			}
		}
		$dif = self::call( 'https://api.dataforseo.com/v3/dataforseo_labs/google/bulk_keyword_difficulty/live', $body );
		foreach ( is_wp_error( $dif ) ? array() : $dif as $set ) {
			foreach ( isset( $set['items'] ) ? (array) $set['items'] : array() as $r ) {
				if ( isset( $r['keyword'], $r['keyword_difficulty'] ) ) {
					$out += array( $r['keyword'] => array( 'phrase' => $r['keyword'], 'area' => $loc . '/' . $lang ) );
					$out[ $r['keyword'] ]['difficulty'] = $r['keyword_difficulty'];
				}
			}
		}
		return array_values( $out );
	}

	/** @return array|\WP_Error result of the first task */
	private static function call( $url, array $body ) {
		$stop = Gate::check();
		if ( $stop ) {
			return $stop;
		}
		$bill = Budget::book( array( 'kind' => 'keyword', 'object' => 0, 'task' => '' ), 'dataforseo', '', (float) Settings::get( 'kd_reserve' ) );
		if ( is_wp_error( $bill ) ) {
			return $bill;
		}
		$res  = wp_remote_post( $url, array( 'timeout' => 45, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( Secrets::get( 'dataforseo' ) ), 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( is_wp_error( $res ) ) {
			Budget::settle( $bill, 'unsure', array( 'error' => $res->get_error_message() ) );
			return $res;
		}
		$j    = json_decode( wp_remote_retrieve_body( $res ), true );
		$task = isset( $j['tasks'][0] ) ? $j['tasks'][0] : array();
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( isset( $j['cost'] ) && is_numeric( $j['cost'] ) ) { // What the service charged, also for an error.
			Store::close_log( $bill, array( 'cost' => (float) $j['cost'], 'state' => 'done', 'ok' => 200 === $code && isset( $task['status_code'] ) && 20000 === (int) $task['status_code'] ? 1 : 0 ) );
		} else {
			Budget::settle( $bill, $code >= 400 && $code < 500 && 408 !== $code ? 'free' : 'unsure', array( 'error' => 'HTTP ' . $code ) );
		}
		if ( 200 !== $code || ! isset( $task['status_code'] ) || 20000 !== (int) $task['status_code'] ) {
			$m = isset( $task['status_message'] ) ? $task['status_message'] : ( isset( $j['status_message'] ) ? $j['status_message'] : $code );
			return new \WP_Error( 'seo_suite_kd', sprintf( /* translators: %s: message */ __( 'The keyword service answered: %s', 'seo-suite' ), sanitize_text_field( (string) $m ) ), array( 'status' => 502 ) );
		}
		return isset( $task['result'] ) && is_array( $task['result'] ) ? $task['result'] : array();
	}

	/* Import ----------------------------------------------------------------- */

	/** Columns of exports from common tools. */
	private static function column( $head ) {
		$h = mb_strtolower( trim( preg_replace( '/\s+/u', ' ', str_replace( '_', ' ', (string) $head ) ) ) );
		if ( preg_match( '/^(keyword|keywords|phrase|query|search term|top queries)$/', $h ) ) {
			return 'phrase';
		}
		if ( preg_match( '/^(volume|search volume|avg\.? monthly searches|monthly searches|searches)$/', $h ) ) {
			return 'volume';
		}
		if ( preg_match( '/^(kd|kd ?%|difficulty|keyword difficulty|seo difficulty)$/', $h ) ) {
			return 'difficulty';
		}
		if ( preg_match( '/^(position|current position|rank|ranking)$/', $h ) ) {
			return 'position';
		}
		return '';
	}

	/** "1.2K" and "1,000" as a number. A range like "10 - 100" has no single value. */
	public static function value( $v ) {
		$v = trim( str_replace( array( "\xC2\xA0", ' ', '%' ), '', (string) $v ) );
		if ( preg_match( '/^(\d+(?:\.\d+)?)([KMkm])$/', $v, $m ) ) {
			return (float) $m[1] * ( 'k' === strtolower( $m[2] ) ? 1000 : 1000000 );
		}
		$v = preg_replace( '/,(?=\d{3}(?:\D|$))/', '', $v );
		return is_numeric( $v ) ? $v + 0 : null;
	}

	/** @return array[] rows with phrase and figures */
	public static function parse( $text ) {
		$text = (string) $text;
		if ( "\xFF\xFE" === substr( $text, 0, 2 ) ) {
			$text = mb_convert_encoding( substr( $text, 2 ), 'UTF-8', 'UTF-16LE' ); // Keyword Planner exports.
		}
		$text  = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		$map   = array();
		$out   = array();
		$sep   = ',';
		foreach ( array_slice( $lines, 0, 5010 ) as $n => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			if ( ! isset( $map['phrase'] ) ) {
				if ( $n > 10 ) {
					break;
				}
				foreach ( array( "\t", ';', ',' ) as $s ) {
					$cols = array();
					foreach ( str_getcsv( $line, $s, '"', '\\' ) as $i => $h ) {
						$c = self::column( $h );
						if ( '' !== $c && ! isset( $cols[ $c ] ) ) {
							$cols[ $c ] = $i;
						}
					}
					if ( isset( $cols['phrase'] ) && count( $cols ) > 1 ) {
						$map = $cols;
						$sep = $s;
						break;
					}
				}
				continue;
			}
			$c   = str_getcsv( $line, $sep, '"', '\\' );
			$row = array();
			foreach ( $map as $k => $i ) {
				$row[ $k ] = isset( $c[ $i ] ) ? ( 'phrase' === $k ? trim( $c[ $i ] ) : self::value( $c[ $i ] ) ) : null;
			}
			$out[] = $row;
		}
		return $out;
	}

	/** @return array|\WP_Error */
	public static function import( $text, $source, $date, $area = '' ) {
		$source = sanitize_text_field( $source );
		if ( '' === $source || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) || $date > gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) ) {
			return new \WP_Error( 'seo_suite_kd_source', __( 'Say where the figures come from and from which day they are.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$n = 0;
		foreach ( self::parse( $text ) as $r ) {
			$n += self::save( $source, $r + array( 'date' => $date, 'area' => $area ) ) ? 1 : 0;
		}
		if ( ! $n ) {
			return new \WP_Error( 'seo_suite_kd_empty', __( 'No figures found. The first line must name a keyword column and a volume, difficulty or position column.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		Audit::log( 'keyword_data', array( 'import' => $source, 'phrases' => $n ) );
		return array( 'saved' => $n );
	}

	public static function summary() {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB
		return array( 'services' => self::ready(), 'stored' => (array) $wpdb->get_results( "SELECT provider, area, COUNT(*) n, MAX(data_date) newest FROM `{$t}` WHERE volume IS NOT NULL OR difficulty IS NOT NULL OR position IS NOT NULL GROUP BY provider, area ORDER BY newest DESC", ARRAY_A ) );
	}

	public static function delete( $provider ) {
		global $wpdb;
		return (int) $wpdb->delete( self::t(), array( 'provider' => (string) $provider ) ); // phpcs:ignore WordPress.DB
	}

	public static function purge() {
		global $wpdb;
		$t = self::t();
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE data_date < %s", gmdate( 'Y-m-d', time() - self::OLD * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}
}
