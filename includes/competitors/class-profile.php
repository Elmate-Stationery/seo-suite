<?php
/**
 * Numbers for the competitor screens. Everything is limited to the pages that were read.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Competitors;

use SEO_Suite\Evidence\Alerts;

defined( 'ABSPATH' ) || exit;

final class Profile {

	/** Counts for a list of competitors. */
	public static function overview() {
		global $wpdb;
		$x   = Store::t( 'comp_urls' );
		$ch  = Store::t( 'comp_changes' );
		$pr  = Store::t( 'comp_products' );
		$cnt = array();
		// phpcs:disable WordPress.DB
		foreach ( (array) $wpdb->get_results( "SELECT comp_id, state, COUNT(*) n FROM `{$x}` GROUP BY comp_id, state", ARRAY_A ) as $r ) {
			$cnt[ $r['comp_id'] ][ $r['state'] ] = (int) $r['n'];
		}
		$chg = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT comp_id, COUNT(*) n FROM `{$ch}` WHERE created_at > %s GROUP BY comp_id", Store::now( -7 * DAY_IN_SECONDS ) ), ARRAY_A ) as $r ) {
			$chg[ $r['comp_id'] ] = (int) $r['n'];
		}
		$pro = array();
		foreach ( (array) $wpdb->get_results( "SELECT comp_id, COUNT(*) n FROM `{$pr}` WHERE state = 'live' GROUP BY comp_id", ARRAY_A ) as $r ) {
			$pro[ $r['comp_id'] ] = (int) $r['n'];
		}
		// phpcs:enable
		$out = array();
		foreach ( Store::all() as $c ) {
			$u     = isset( $cnt[ $c['id'] ] ) ? $cnt[ $c['id'] ] : array();
			$out[] = self::present( $c ) + array(
				'pages'    => isset( $u['live'] ) ? $u['live'] : 0,
				'waiting'  => isset( $u['new'] ) ? $u['new'] : 0,
				'states'   => $u,
				'products' => isset( $pro[ $c['id'] ] ) ? $pro[ $c['id'] ] : 0,
				'changes'  => isset( $chg[ $c['id'] ] ) ? $chg[ $c['id'] ] : 0,
			);
		}
		return array( 'items' => $out, 'alerts' => Alerts::open( 'competitor' ), 'total' => count( $out ), 'per' => 500 );
	}

	public static function present( array $c ) {
		return array(
			'id'        => $c['id'],
			'name'      => $c['name'],
			'home'      => $c['home'],
			'type'      => $c['type'],
			'category'  => (string) $c['category'],
			'priority'  => $c['priority'],
			'notes'     => (string) $c['notes'],
			'sections'  => $c['sections'],
			'page_cap'  => $c['page_cap'],
			'frequency' => $c['frequency'],
			'status'    => $c['status'],
			'health'    => $c['health'],
			'why'       => isset( $c['info']['why'] ) ? $c['info']['why'] : '',
			'baseline'  => $c['baseline_at'],
			'last_run'  => $c['last_run'],
			'next_run'  => $c['next_run'],
			'wait'      => $c['wait_until'] > Store::now() ? $c['wait_until'] : null,
			'cut'       => isset( $c['info']['cut'] ) ? (int) $c['info']['cut'] : 0,
			'lastmod'   => isset( $c['info']['lastmod'] ) ? $c['info']['lastmod'] : '',
		);
	}

	/** One competitor. */
	public static function get( $id ) {
		global $wpdb;
		$c = Store::get( $id );
		if ( ! $c ) {
			return null;
		}
		$x = Store::t( 'comp_urls' );
		// phpcs:disable WordPress.DB
		$kinds = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kind, COUNT(*) n, ROUND(AVG(NULLIF(words,0))) words FROM `{$x}` WHERE comp_id = %d AND state IN ('live','unlisted') GROUP BY kind ORDER BY n DESC", $id ), ARRAY_A );
		$states = (array) $wpdb->get_results( $wpdb->prepare( "SELECT state, COUNT(*) n FROM `{$x}` WHERE comp_id = %d GROUP BY state", $id ), ARRAY_A );
		$weeks = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT YEARWEEK(created_at,3) w, MIN(DATE(created_at)) d, COUNT(*) n, SUM(severity>=3) high FROM `' . Store::t( 'comp_changes' ) . '` WHERE comp_id = %d AND created_at > %s GROUP BY w ORDER BY w', $id, Store::now( -84 * DAY_IN_SECONDS ) ), ARRAY_A );
		$log   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kind, url, status, ms, bytes, note, at FROM `' . Store::t( 'comp_log' ) . '` WHERE comp_id = %d ORDER BY id DESC LIMIT 50', $id ), ARRAY_A );
		$sum   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(status BETWEEN 200 AND 399) ok, ROUND(AVG(ms)) ms, SUM(bytes) bytes FROM `" . Store::t( 'comp_log' ) . "` WHERE comp_id = %d AND kind <> 'health' AND at > %s", $id, Store::now( -7 * DAY_IN_SECONDS ) ), ARRAY_A );
		// phpcs:enable
		return self::present( $c ) + array(
			'kinds'  => $kinds,
			'states' => array_column( $states, 'n', 'state' ),
			'weeks'  => $weeks,
			'topics' => isset( $c['info']['topics'] ) ? $c['info']['topics'] : array(),
			'noise'  => isset( $c['info']['noise'] ) ? count( $c['info']['noise'] ) : 0,
			'log'    => $log,
			'crawl'  => array( 'requests' => (int) $sum['n'], 'ok' => (int) $sum['ok'], 'ms' => (int) $sum['ms'], 'bytes' => (int) $sum['bytes'] ),
			'links'  => self::links( $id ),
		);
	}

	/** Internal links between the pages that were read. */
	public static function links( $id, $max = 15 ) {
		global $wpdb;
		$l = Store::t( 'comp_links' );
		$x = Store::t( 'comp_urls' );
		// phpcs:disable WordPress.DB
		$top = (array) $wpdb->get_results( $wpdb->prepare( "SELECT x.url, x.title, COUNT(*) n, COUNT(DISTINCT l.anchor) anchors, SUBSTRING_INDEX(GROUP_CONCAT(DISTINCT l.anchor SEPARATOR ' | '), ' | ', 4) examples FROM `{$l}` l INNER JOIN `{$x}` x ON x.comp_id = l.comp_id AND x.url_hash = l.to_hash WHERE l.comp_id = %d GROUP BY x.id ORDER BY n DESC LIMIT %d", $id, $max ), ARRAY_A );
		$n   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT from_id) FROM `{$l}` WHERE comp_id = %d", $id ) );
		// phpcs:enable
		return array( 'pages' => $n, 'top' => $top );
	}

	/** Pages of one competitor. */
	public static function pages( $id, array $f, $page = 1, $per = 30 ) {
		global $wpdb;
		$x     = Store::t( 'comp_urls' );
		$where = array( $wpdb->prepare( 'comp_id = %d', $id ) );
		foreach ( array( 'state', 'kind' ) as $k ) {
			if ( ! empty( $f[ $k ] ) ) {
				$where[] = $wpdb->prepare( "{$k} = %s", $f[ $k ] ); // phpcs:ignore WordPress.DB
			}
		}
		if ( ! empty( $f['watch'] ) ) {
			$where[] = 'watch = 1';
		}
		if ( ! empty( $f['s'] ) ) {
			$like    = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$where[] = $wpdb->prepare( '( url LIKE %s OR title LIKE %s )', $like, $like );
		}
		$w = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB
		$tot  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$x}` WHERE {$w}" );
		$rows = (array) $wpdb->get_results( "SELECT id, url, kind, state, title, words, watch, note, source, first_seen, checked_at, changed_at, next_check FROM `{$x}` WHERE {$w} ORDER BY watch DESC, changed_at DESC, id LIMIT " . (int) $per . ' OFFSET ' . ( max( 1, (int) $page ) - 1 ) * (int) $per, ARRAY_A );
		// phpcs:enable
		return array( 'items' => $rows, 'total' => $tot, 'per' => $per );
	}

	/** One page with its history. */
	public static function page( $url_id ) {
		global $wpdb;
		$u = Store::url( $url_id );
		if ( ! $u ) {
			return null;
		}
		unset( $u['pending'] );
		$s = Differ::snapshot( $u['snapshot_id'] );
		// phpcs:ignore WordPress.DB
		$terms = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT term, loc, n FROM `' . Store::t( 'comp_terms' ) . '` WHERE comp_id = %d AND url_id = %d ORDER BY ( loc & 3 > 0 ) DESC, n DESC LIMIT 30', $u['comp_id'], $u['id'] ), ARRAY_A );
		return array(
			'page'    => $u,
			'facts'   => $s ? $s['facts'] : null,
			'terms'   => array_map(
				static function ( $r ) {
					return array( 'term' => $r['term'], 'where' => Keywords::locations( $r['loc'] ), 'n' => (int) $r['n'] );
				},
				$terms
			),
			'changes' => Differ::search( array( 'url' => $u['id'] ), 1, 50 )['items'],
		);
	}
}
