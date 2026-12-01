<?php
/**
 * Redirect storage and import/export formats (table seo_redirects).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Redirects;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Store {

	const CACHE_GROUP = 'seo_suite_redirects';
	const TYPES       = array( 301, 302, 307, 308, 410, 451 );

	/** Lowercase, decode, drop trailing slash (except root). */
	public static function normalize( $path ) {
		$path = rawurldecode( (string) $path );
		$path = '/' . ltrim( $path, '/' );
		$path = mb_strtolower( $path );
		if ( strlen( $path ) > 1 ) {
			$path = rtrim( $path, '/' );
			if ( '' === $path ) {
				$path = '/';
			}
		}
		return $path;
	}

	/** Turn user input (URL or path) into a normalised site-relative path. */
	public static function to_path( $input ) {
		$input = trim( (string) $input );
		if ( preg_match( '#^https?://#i', $input ) ) {
			$host = wp_parse_url( $input, PHP_URL_HOST );
			if ( $host && strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				$path  = (string) wp_parse_url( $input, PHP_URL_PATH );
				$query = (string) wp_parse_url( $input, PHP_URL_QUERY );
				$base  = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
				if ( $base && 0 === strpos( $path, $base ) ) {
					$path = substr( $path, strlen( $base ) );
				}
				$input = $path . ( '' !== $query ? '?' . $query : '' );
			}
		}
		return $input;
	}

	/** The pattern of a regex redirect. The delimiter cannot occur in an address, so nothing needs escaping. */
	private static function pattern( $origin ) {
		return "\x01" . str_replace( "\x01", '', (string) $origin ) . "\x01i";
	}

	/**
	 * Where a regex redirect leads for this path, or null when it does not apply. The whole target replaces the whole
	 * address. Captured text fills $1, ${1} or \1, and can never change the site the target names.
	 *
	 * @return string|null
	 */
	public static function match_regex( array $row, $path ) {
		if ( 1 !== @preg_match( self::pattern( $row['origin'] ), $path, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return null;
		}
		return in_array( (int) $row['type'], array( 410, 451 ), true ) ? '' : self::expand( (string) $row['target'], $m );
	}

	private static function expand( $target, array $m ) {
		$ref = '/\$\{(\d{1,2})\}|\$(\d{1,2})|\\\\(\d{1,2})/';
		$to  = preg_replace_callback(
			$ref,
			static function ( $g ) use ( $m ) {
				$n = (int) end( $g );
				return isset( $m[ $n ] ) ? $m[ $n ] : '';
			},
			$target
		);
		$to = preg_replace( '/[\x00-\x20]+/', '', (string) $to );
		if ( ! preg_match( '#^(?:https?:)?//([^/?\#]*)#i', $target, $h ) ) {
			return home_url( '/' . ltrim( $to, '/\\' ) );
		}
		$host = strtolower( preg_replace( '/:\d+$/', '', $h[1] ) );
		$real = strtolower( (string) wp_parse_url( $to, PHP_URL_HOST ) );
		if ( ! preg_match( $ref, $host ) ) {
			return $host === $real ? $to : null;
		}
		if ( ! preg_match( '/^[a-z0-9.-]+$/', $real ) ) {
			return null;
		}
		$parts = preg_split( $ref, $host );
		$end   = end( $parts );
		if ( '' !== $end ) { // https://$1.example.com/
			return '.' === $end[0] && false !== strpos( $end, '.', 1 ) && substr( $real, -strlen( $end ) ) === $end ? $to : null;
		}
		return $parts[0] === $real ? $to : null; // https://example.com$1
	}

	/**
	 * Validate and normalise a redirect row.
	 *
	 * @return array|\WP_Error
	 */
	public static function sanitize( array $d ) {
		$format = isset( $d['format'] ) && 'regex' === $d['format'] ? 'regex' : 'plain';
		$type   = isset( $d['type'] ) ? (int) $d['type'] : 301;
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return new \WP_Error( 'seo_suite_bad_type', __( 'Unsupported redirect type.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$origin = isset( $d['origin'] ) ? trim( (string) $d['origin'] ) : '';
		if ( '' === $origin ) {
			return new \WP_Error( 'seo_suite_no_origin', __( 'The old URL is required.', 'seo-suite' ), array( 'status' => 400 ) );
		}

		if ( 'regex' === $format ) {
			if ( false === @preg_match( self::pattern( $origin ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return new \WP_Error( 'seo_suite_bad_regex', __( 'That regular expression is not valid.', 'seo-suite' ), array( 'status' => 400 ) );
			}
		} else {
			$origin = self::to_path( $origin );
			$parts  = explode( '?', $origin, 2 );
			$origin = self::normalize( $parts[0] ) . ( isset( $parts[1] ) && '' !== $parts[1] ? '?' . $parts[1] : '' );
		}
		if ( mb_strlen( $origin ) > 191 ) {
			return new \WP_Error( 'seo_suite_long_origin', __( 'The old URL is too long (191 characters maximum).', 'seo-suite' ), array( 'status' => 400 ) );
		}

		$target = '';
		if ( ! in_array( $type, array( 410, 451 ), true ) ) {
			$target = isset( $d['target'] ) ? trim( (string) $d['target'] ) : '';
			if ( '' === $target ) {
				return new \WP_Error( 'seo_suite_no_target', __( 'A target URL is required for this redirect type.', 'seo-suite' ), array( 'status' => 400 ) );
			}
			if ( ! preg_match( '#^(https?://|/)#i', $target ) ) {
				$target = '/' . $target;
			}
			$target = esc_url_raw( $target );
			if ( 'plain' === $format && self::normalize( (string) wp_parse_url( $target, PHP_URL_PATH ) ) === self::normalize( $origin ) && ! wp_parse_url( $target, PHP_URL_HOST ) ) {
				return new \WP_Error( 'seo_suite_loop', __( 'The old and new URL are the same.', 'seo-suite' ), array( 'status' => 400 ) );
			}
		}

		return array(
			'origin'    => $origin,
			'target'    => $target,
			'type'      => $type,
			'format'    => $format,
			'is_active' => isset( $d['is_active'] ) ? ( filter_var( $d['is_active'], FILTER_VALIDATE_BOOLEAN ) ? 1 : 0 ) : 1,
		);
	}

	private static function flush_cache() {
		wp_cache_delete( 'regex', self::CACHE_GROUP );
	}

	public static function table() {
		return Database::table( 'redirects' );
	}

	public static function create( array $d ) {
		global $wpdb;
		$clean = self::sanitize( $d );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM `' . self::table() . '` WHERE origin = %s AND format = %s', $clean['origin'], $clean['format'] ) );
		if ( $exists ) {
			return new \WP_Error( 'seo_suite_duplicate', __( 'A redirect for that URL already exists.', 'seo-suite' ), array( 'status' => 409 ) );
		}
		$now = current_time( 'mysql', true );
		$wpdb->insert( self::table(), array_merge( $clean, array( 'created_at' => $now, 'updated_at' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::flush_cache();
		return self::get( (int) $wpdb->insert_id );
	}

	public static function update( $id, array $d ) {
		global $wpdb;
		$clean = self::sanitize( $d );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$clean['updated_at'] = current_time( 'mysql', true );
		$wpdb->update( self::table(), $clean, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::flush_cache();
		return self::get( $id );
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::flush_cache();
	}

	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . self::table() . '` WHERE id = %d', $id ), ARRAY_A );
	}

	public static function find_plain( array $candidates ) {
		global $wpdb;
		$candidates = array_values( array_unique( array_filter( $candidates ) ) );
		if ( ! $candidates ) {
			return null;
		}
		$ph = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . self::table() . "` WHERE format = 'plain' AND is_active = 1 AND origin IN ({$ph}) ORDER BY LENGTH(origin) DESC LIMIT 1", $candidates ), ARRAY_A );
	}

	public static function active_regex() {
		global $wpdb;
		$rows = wp_cache_get( 'regex', self::CACHE_GROUP );
		if ( false === $rows ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( 'SELECT * FROM `' . self::table() . "` WHERE format = 'regex' AND is_active = 1 ORDER BY id ASC", ARRAY_A );
			wp_cache_set( 'regex', $rows, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}
		return $rows;
	}

	public static function hit( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . self::table() . '` SET hits = hits + 1, last_hit_at = %s WHERE id = %d', current_time( 'mysql', true ), $id ) );
	}

	/** @return array{rows:array,total:int} */
	public static function query( array $a ) {
		global $wpdb;
		$page   = max( 1, (int) ( isset( $a['page'] ) ? $a['page'] : 1 ) );
		$per    = max( 5, min( 100, (int) ( isset( $a['per_page'] ) ? $a['per_page'] : 20 ) ) );
		$where  = '1=1';
		$params = array();
		if ( ! empty( $a['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $a['search'] ) . '%';
			$where   .= ' AND (origin LIKE %s OR target LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		if ( ! empty( $a['type'] ) ) {
			$where   .= ' AND type = %d';
			$params[] = (int) $a['type'];
		}
		if ( ! empty( $a['format'] ) && in_array( $a['format'], array( 'plain', 'regex' ), true ) ) {
			$where   .= ' AND format = %s';
			$params[] = $a['format'];
		}
		$t = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE {$where}", $params ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" ) );
		$sql   = "SELECT * FROM `{$t}` WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		return array( 'rows' => $rows, 'total' => $total );
	}

	/* Import / export ------------------------------------------------------ */

	public static function export( $format ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( 'SELECT origin, target, type, format FROM `' . self::table() . '` WHERE is_active = 1 ORDER BY id ASC', ARRAY_A );

		if ( 'csv' === $format ) {
			$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fputcsv( $fh, array( 'origin', 'target', 'type', 'format' ) );
			foreach ( $rows as $r ) {
				fputcsv( $fh, array( $r['origin'], $r['target'], $r['type'], $r['format'] ) );
			}
			rewind( $fh );
			$out = stream_get_contents( $fh );
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return array( 'filename' => 'seo-suite-redirects.csv', 'content' => $out );
		}

		$lines = array();
		foreach ( $rows as $r ) {
			$lines[] = self::export_line( $r, $format );
		}
		return array(
			'filename' => 'htaccess' === $format ? 'seo-suite-redirects.htaccess' : 'seo-suite-redirects.nginx.conf',
			'content'  => '# SEO Suite redirects (' . gmdate( 'c' ) . ")\n" . implode( "\n", $lines ) . "\n",
		);
	}

	/**
	 * One rule for a server configuration. A rule the server cannot express becomes a comment, never another rule.
	 *
	 * @param string $server htaccess or nginx.
	 */
	public static function export_line( array $r, $server ) {
		$clean = static function ( $s ) {
			return preg_replace( '/[\x00-\x1f\x7f]+/', '', (string) $s );
		};
		$quote = static function ( $s ) {
			return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $s ) . '"';
		};
		$type   = (int) $r['type'];
		$plain  = 'regex' !== $r['format'];
		$gone   = in_array( $type, array( 410, 451 ), true );
		$apache = 'htaccess' === $server;
		$origin = $clean( $r['origin'] );
		$to     = $clean( $r['target'] );
		$base   = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		$skip   = '# ' . $type . ' ' . $origin . ( $gone ? '' : ' ' . $to ) . ' - ';

		if ( ! preg_match( '#^(?:https?:)?//#i', $to ) ) {
			$to = home_url( '/' . ltrim( $to, '/' ) );
		}
		if ( $plain ) {
			if ( false !== strpos( $origin, '?' ) ) {
				return $skip . 'not exported: addresses with a query string stay with the plugin';
			}
			$origin = $base . $origin;
		} else {
			if ( '' !== $base && '^' === substr( $origin, 0, 1 ) ) { // The plugin compares without the folder of the site, the server with it.
				if ( false !== strpos( $origin, '|' ) ) {
					return $skip . 'not exported: add the folder of the site to this expression by hand';
				}
				$origin = '^' . preg_quote( $base, '#' ) . substr( $origin, 1 );
			}
			$to = preg_replace( '/\$\{(\d{1,2})\}|\\\\(\d{1,2})/', '\$$1$2', $to );
		}

		$exact = '^' . preg_quote( $origin, '#' ) . ( '/' === substr( $origin, -1 ) ? '$' : '/?$' );
		if ( $apache ) {
			// "Redirect" also takes everything below the address, so a target down there would loop.
			$below = $plain && ( '/' === substr( $origin, -1 ) || 0 === strpos( strtolower( (string) wp_parse_url( $to, PHP_URL_PATH ) ), $origin . '/' ) );
			$rule  = $plain && ! $below ? 'Redirect ' . $type . ' ' . $quote( $origin ) : 'RedirectMatch ' . $type . ' ' . $quote( '(?i)' . ( $plain ? $exact : $origin ) );
			return $rule . ( $gone ? '' : ' ' . $quote( $to ) );
		}
		if ( ! $gone && preg_match( $plain ? '/\$/' : '/\$(?![1-9])/', $to ) ) {
			return $skip . 'not exported: Nginx would read the $ as a variable';
		}
		// "rewrite" only knows 301 and 302.
		return 'location ~* ' . $quote( $plain ? $exact : $origin ) . ' { return ' . $type . ( $gone ? '' : ' ' . $quote( $to ) ) . '; }';
	}

	/** @return array{created:int,skipped:int,errors:string[]} */
	public static function import_csv( $content ) {
		$out    = array( 'created' => 0, 'skipped' => 0, 'errors' => array() );
		$lines  = preg_split( '/\r\n|\r|\n/', trim( (string) $content ) );
		$header = null;
		foreach ( $lines as $n => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$cols = str_getcsv( $line );
			if ( null === $header ) {
				$first = array_map( 'strtolower', array_map( 'trim', $cols ) );
				if ( in_array( 'origin', $first, true ) ) {
					$header = $first;
					continue;
				}
				$header = array( 'origin', 'target', 'type', 'format' );
			}
			$row = array();
			foreach ( $header as $i => $name ) {
				$row[ $name ] = isset( $cols[ $i ] ) ? $cols[ $i ] : '';
			}
			$row['type']   = '' === $row['type'] ? 301 : $row['type'];
			$row['format'] = isset( $row['format'] ) && 'regex' === strtolower( $row['format'] ) ? 'regex' : 'plain';
			$result        = self::create( $row );
			if ( is_wp_error( $result ) ) {
				if ( 'seo_suite_duplicate' === $result->get_error_code() ) {
					++$out['skipped'];
				} else {
					$out['errors'][] = sprintf( /* translators: 1: line number, 2: message. */ __( 'Line %1$d: %2$s', 'seo-suite' ), $n + 1, $result->get_error_message() );
				}
			} else {
				++$out['created'];
			}
		}
		return $out;
	}
}
