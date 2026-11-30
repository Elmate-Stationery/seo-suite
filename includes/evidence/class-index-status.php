<?php
/**
 * What Google says about each page (URL Inspection API). The API describes Google's stored version, not the live page.
 * Nothing is called "indexed" without that answer, and a page that was never checked is "unknown".
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Gsc;
use SEO_Suite\AI\Settings;
use SEO_Suite\Database;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;

defined( 'ABSPATH' ) || exit;

final class Index_Status {

	const CURSOR = 'seo_suite_index_seed';

	/** Days after a change on which the page is looked at again, until Google has fetched it. */
	const AFTER_CHANGE = array( 2, 5, 10, 21 );

	public function register() {
		add_action( 'seo_suite_url_changed', array( $this, 'on_change' ), 20, 3 );
	}

	private static function t() {
		return Database::table( 'index_status' );
	}

	private static function at( $seconds = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + $seconds );
	}

	public static function labels() {
		return array(
			'indexed'       => __( 'Indexed', 'seo-suite' ),
			'indexed_other' => __( 'Indexed under another address', 'seo-suite' ),
			'discovered'    => __( 'Discovered, not indexed', 'seo-suite' ),
			'crawled'       => __( 'Crawled, not indexed', 'seo-suite' ),
			'noindex'       => __( 'Excluded by noindex', 'seo-suite' ),
			'robots'        => __( 'Blocked by robots.txt', 'seo-suite' ),
			'soft404'       => __( 'Soft 404', 'seo-suite' ),
			'not_found'     => __( 'Not found (404)', 'seo-suite' ),
			'error'         => __( 'Server or access error', 'seo-suite' ),
			'redirect'      => __( 'Redirect', 'seo-suite' ),
			'duplicate'     => __( 'Duplicate of another page', 'seo-suite' ),
			'unknown'       => __( 'Unknown', 'seo-suite' ),
		);
	}

	/** Turn Google's answer into one status. Anything not recognised stays "unknown". */
	public static function classify( array $r, $url ) {
		$get = static function ( $k ) use ( $r ) {
			return isset( $r[ $k ] ) ? (string) $r[ $k ] : '';
		};
		$cov = strtolower( $get( 'coverageState' ) );
		if ( 'PASS' === $get( 'verdict' ) ) {
			$g = $get( 'googleCanonical' );
			return '' !== $g && ! Urls::same( $g, $url ) ? 'indexed_other' : 'indexed';
		}
		if ( in_array( $get( 'indexingState' ), array( 'BLOCKED_BY_META_TAG', 'BLOCKED_BY_HTTP_HEADER' ), true ) ) {
			return 'noindex';
		}
		if ( 'DISALLOWED' === $get( 'robotsTxtState' ) || in_array( $get( 'pageFetchState' ), array( 'BLOCKED_ROBOTS_TXT' ), true ) ) {
			return 'robots';
		}
		$fetch = array( 'SOFT_404' => 'soft404', 'NOT_FOUND' => 'not_found', 'SERVER_ERROR' => 'error', 'ACCESS_DENIED' => 'error', 'ACCESS_FORBIDDEN' => 'error', 'BLOCKED_4XX' => 'error', 'INTERNAL_CRAWL_ERROR' => 'error', 'INVALID_URL' => 'error', 'REDIRECT_ERROR' => 'error' );
		if ( isset( $fetch[ $get( 'pageFetchState' ) ] ) ) {
			return $fetch[ $get( 'pageFetchState' ) ];
		}
		foreach ( array( 'discovered' => 'discovered', 'crawled' => 'crawled', 'redirect' => 'redirect', 'duplicate' => 'duplicate', 'alternate' => 'duplicate', 'soft 404' => 'soft404', 'noindex' => 'noindex', 'robots.txt' => 'robots', 'not found' => 'not_found' ) as $word => $status ) {
			if ( false !== strpos( $cov, $word ) ) {
				return $status;
			}
		}
		return 'unknown';
	}

	/* Schedule -------------------------------------------------------------- */

	public function on_change( $url, $why, $post_id ) {
		if ( in_array( $why, array( 'deleted', 'removed', 'moved' ), true ) && ! $post_id ) {
			return;
		}
		list( $type, $id ) = $post_id ? array( 'post', (int) $post_id ) : Urls::map( $url );
		self::watch( $url, $type, $id, true );
	}

	/** Make sure an address is in the list; after a change it is checked soon and repeatedly. */
	public static function watch( $url, $type, $id, $changed = false ) {
		global $wpdb;
		$url = (string) $url;
		if ( '' === $url ) {
			return;
		}
		$t    = self::t();
		$hash = md5( $url );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row  = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE url_hash = %s", $hash ) );
		$plan = $changed ? array( 'changed_at' => self::at(), 'step' => 0, 'next_check' => self::at( self::AFTER_CHANGE[0] * DAY_IN_SECONDS ) ) : array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( $row ) {
			if ( $plan ) {
				$wpdb->update( $t, $plan, array( 'id' => (int) $row ) );
			}
			return;
		}
		$wpdb->insert( $t, array_merge( array( 'url' => $url, 'url_hash' => $hash, 'object_type' => $type, 'object_id' => (int) $id, 'first_seen' => self::at(), 'next_check' => self::at( wp_rand( 0, 20 ) * HOUR_IN_SECONDS ) ), $plan ) );
		// phpcs:enable
	}

	/** Add pages and categories that are not in the list yet, a few hundred per run. */
	public static function seed( $limit = 300 ) {
		global $wpdb;
		$i   = Database::table( 'indexables' );
		$t   = self::t();
		$cur = (int) get_option( self::CURSOR, 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT i.id, i.permalink, i.object_type, i.object_id FROM `{$i}` i LEFT JOIN `{$t}` s ON s.url_hash = i.permalink_hash WHERE i.id > %d AND s.id IS NULL AND i.permalink <> '' AND i.object_type IN ('post','term') AND ( i.object_type = 'term' OR i.post_status = 'publish' ) ORDER BY i.id ASC LIMIT %d", $cur, $limit ) );
		foreach ( (array) $rows as $r ) {
			self::watch( $r->permalink, $r->object_type, $r->object_id );
			$cur = (int) $r->id;
		}
		update_option( self::CURSOR, count( (array) $rows ) < $limit ? 0 : $cur, false );
		return count( (array) $rows );
	}

	/** Checks left today. */
	public static function left() {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE checked_at >= %s", gmdate( 'Y-m-d 00:00:00' ) ) );
		return max( 0, (int) Settings::get( 'inspect_limit' ) - $used );
	}

	/** Check what is due. @return array{checked:int,error:string} */
	public static function run( $max = 20, $seconds = 60 ) {
		global $wpdb;
		$out = array( 'checked' => 0, 'error' => '' );
		if ( ! Gsc::configured() ) {
			return $out;
		}
		$t     = self::t();
		$max   = min( $max, self::left() );
		$until = time() + $seconds;
		if ( $max < 1 ) {
			return $out;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE next_check IS NOT NULL AND next_check <= %s ORDER BY (changed_at IS NOT NULL) DESC, next_check ASC LIMIT %d", self::at(), $max ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$done = self::check_row( $row );
			if ( is_wp_error( $done ) ) {
				$out['error'] = $done->get_error_message();
				break; // Quota, permission or network: the next page would fail too.
			}
			$out['checked']++;
			if ( time() > $until ) {
				break;
			}
		}
		return $out;
	}

	/** Check one address now. @return array|\WP_Error The saved row. */
	public static function check( $url ) {
		global $wpdb;
		list( $type, $id ) = Urls::map( $url );
		self::watch( $url, $type, $id );
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE url_hash = %s", md5( (string) $url ) ), ARRAY_A );
		return $row ? self::check_row( $row ) : new \WP_Error( 'seo_suite_index', __( 'This address could not be checked.', 'seo-suite' ), array( 'status' => 400 ) );
	}

	private static function check_row( array $row ) {
		global $wpdb;
		$res = Gsc::inspect( $row['url'] );
		if ( is_wp_error( $res ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( self::t(), array( 'error' => mb_substr( $res->get_error_message(), 0, 190 ), 'next_check' => self::at( 6 * HOUR_IN_SECONDS ) ), array( 'id' => (int) $row['id'] ) );
			return $res;
		}
		$status = self::classify( $res, $row['url'] );
		$crawl  = ! empty( $res['lastCrawlTime'] ) && strtotime( $res['lastCrawlTime'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $res['lastCrawlTime'] ) ) : null;
		$new    = array(
			'status'           => $status,
			'coverage'         => mb_substr( isset( $res['coverageState'] ) ? (string) $res['coverageState'] : '', 0, 190 ),
			'google_canonical' => isset( $res['googleCanonical'] ) ? (string) $res['googleCanonical'] : '',
			'user_canonical'   => isset( $res['userCanonical'] ) ? (string) $res['userCanonical'] : '',
			'raw'              => wp_json_encode( array_intersect_key( $res, array_flip( array( 'verdict', 'coverageState', 'robotsTxtState', 'indexingState', 'pageFetchState', 'lastCrawlTime', 'crawledAs' ) ) ) ),
			'last_crawl'       => $crawl,
			'checked_at'       => self::at(),
			'error'            => '',
		);
		$is      = in_array( $status, array( 'indexed', 'indexed_other' ), true );
		$crawled = $row['changed_at'] && $crawl && $crawl > $row['changed_at'];
		$step    = (int) $row['step'];
		if ( $row['changed_at'] && ! $crawled && $step + 1 < count( self::AFTER_CHANGE ) ) {
			$new['step']       = $step + 1;
			$new['next_check'] = gmdate( 'Y-m-d H:i:s', max( time() + DAY_IN_SECONDS, strtotime( $row['changed_at'] . ' UTC' ) + self::AFTER_CHANGE[ $step + 1 ] * DAY_IN_SECONDS ) );
		} else {
			$new['next_check'] = self::at( self::interval( $row, $status ) * DAY_IN_SECONDS );
			if ( $crawled ) {
				$new['changed_at'] = null;
				$new['step']       = 0;
			}
		}
		$new['drops']       = ! $is && $row['was_indexed'] ? min( 250, (int) $row['drops'] + 1 ) : 0;
		$new['was_indexed'] = $is ? 1 : (int) $row['was_indexed'];
		$wpdb->update( self::t(), $new, array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$after = array_merge( $row, $new );
		self::alerts( $row, $after );
		if ( $crawl && '' !== $row['object_type'] ) {
			do_action( 'seo_suite_google_crawled', $row['object_type'], (int) $row['object_id'], $crawl );
		}
		return $after;
	}

	private static function wants_index( $type, $id ) {
		if ( 'post' === $type && get_post( $id ) ) {
			return 'publish' === get_post_status( $id ) && Meta_Resolver::robots( Context::for_post( (int) $id ) )['index'];
		}
		if ( 'term' === $type ) {
			$t = get_term( (int) $id );
			return $t && ! is_wp_error( $t ) && Meta_Resolver::robots( Context::for_term( $t ) )['index'];
		}
		return 'home' === $type;
	}

	private static function interval( array $row, $status ) {
		if ( ! self::wants_index( $row['object_type'], $row['object_id'] ) ) {
			return 90;
		}
		return Stability::important( $row['object_type'], (int) $row['object_id'] ) || 'unknown' === $status ? 7 : 30;
	}

	private static function alerts( array $old, array $new ) {
		$type = $new['object_type'];
		$id   = (int) $new['object_id'];
		if ( ! self::wants_index( $type, $id ) ) {
			return;
		}
		$name = Urls::describe( $type, $id )['title'];
		$imp  = Stability::important( $type, $id );
		$is   = in_array( $new['status'], array( 'indexed', 'indexed_other' ), true );
		$add  = static function ( $kind, $sev, $title ) use ( $type, $id, $new ) {
			Alerts::add( 'index', $kind, $sev, $title, array( 'url' => $new['url'], 'status' => $new['status'], 'coverage' => $new['coverage'], 'google_canonical' => $new['google_canonical'], 'checked' => $new['checked_at'] ), array( 'type' => $type, 'id' => $id ) );
		};
		if ( in_array( $new['status'], array( 'noindex', 'robots' ), true ) ) {
			/* translators: 1: page title, 2: status */
			$add( 'blocked', $imp ? 3 : 2, sprintf( __( '%1$s should be indexable, but Google reports: %2$s', 'seo-suite' ), $name, self::labels()[ $new['status'] ] ) );
		} elseif ( (int) $new['drops'] >= 2 ) {
			/* translators: %s: page title */
			$add( 'dropped', $imp ? 3 : 2, sprintf( __( '%s was indexed and dropped out (two checks in a row)', 'seo-suite' ), $name ) );
		} elseif ( ! $is && $imp && 'unknown' !== $new['status'] && $new['first_seen'] && strtotime( $new['first_seen'] . ' UTC' ) < time() - 21 * DAY_IN_SECONDS ) {
			/* translators: %s: page title */
			$add( 'unindexed', 2, sprintf( __( '%s is important but has not been indexed for 21 days', 'seo-suite' ), $name ) );
		} elseif ( '' !== (string) $old['google_canonical'] && '' !== (string) $new['google_canonical'] && ! Urls::same( $old['google_canonical'], $new['google_canonical'] ) ) {
			/* translators: %s: page title */
			$add( 'canonical', $imp ? 3 : 2, sprintf( __( 'Google changed the canonical address it uses for %s', 'seo-suite' ), $name ) );
		}
	}

	/* Reading --------------------------------------------------------------- */

	public static function present( array $r ) {
		$labels = self::labels();
		return array(
			'url'              => $r['url'],
			'status'           => $r['checked_at'] ? $r['status'] : 'unknown',
			'label'            => $r['checked_at'] ? $labels[ isset( $labels[ $r['status'] ] ) ? $r['status'] : 'unknown' ] : __( 'Not checked yet', 'seo-suite' ),
			'coverage'         => $r['coverage'],
			'google_canonical' => (string) $r['google_canonical'],
			'last_crawl'       => (string) $r['last_crawl'],
			'checked_at'       => (string) $r['checked_at'],
			'next_check'       => (string) $r['next_check'],
			'error'            => $r['error'],
			'type'             => $r['object_type'],
			'id'               => (int) $r['object_id'],
		);
	}

	public static function of( $type, $id ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE url_hash = %s", md5( Urls::of( $type, $id ) ) ), ARRAY_A );
		return $r ? self::present( $r ) : null;
	}

	/** @return array{counts:array,items:array,total:int} */
	public static function overview( $status = '', $page = 1, $per = 30 ) {
		global $wpdb;
		$t      = self::t();
		$counts = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		foreach ( (array) $wpdb->get_results( "SELECT IF(checked_at IS NULL,'unchecked',status) s, COUNT(*) n FROM `{$t}` GROUP BY s" ) as $r ) {
			$counts[ $r->s ] = (int) $r->n;
		}
		$where = '1=1';
		$args  = array();
		if ( 'unchecked' === $status ) {
			$where = 'checked_at IS NULL';
		} elseif ( '' !== $status ) {
			$where = 'checked_at IS NOT NULL AND status = %s';
			$args  = array( $status );
		}
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE {$where}", $args ) : "SELECT COUNT(*) FROM `{$t}` WHERE {$where}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE {$where} ORDER BY checked_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( max( 1, (int) $page ) - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		return array( 'counts' => $counts, 'items' => array_map( array( __CLASS__, 'present' ), (array) $rows ), 'total' => $total );
	}

	/** Forget addresses of deleted content after three months. */
	public static function purge() {
		global $wpdb;
		$t = self::t();
		$p = $wpdb->posts;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE s FROM `{$t}` s LEFT JOIN `{$p}` p ON p.ID = s.object_id WHERE s.object_type = 'post' AND p.ID IS NULL AND s.first_seen < %s", self::at( -90 * DAY_IN_SECONDS ) ) );
	}

	/** Link to the manual inspection page. Opening it does not request or prove indexing. */
	public static function console_link( $url ) {
		return 'https://search.google.com/search-console/inspect?resource_id=' . rawurlencode( (string) Settings::get( 'gsc_site' ) ) . '&id=' . rawurlencode( $url );
	}
}
