<?php
/**
 * Shared inbox of opportunities from all sources. Nothing here changes a page by itself.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Opportunities {

	const STATUS = array( 'new', 'approved', 'dismissed', 'done' );
	const KINDS  = array( 'create', 'improve', 'merge', 'monitor', 'price', 'link', 'category', 'gone' );

	private static function t() {
		return Database::table( 'opportunities' );
	}

	/**
	 * Add, or refresh the evidence of a known one. What a person decided stays.
	 *
	 * @param array $o type, id, comp, score, key (identity), evidence.
	 * @return int
	 */
	public static function add( $source, $kind, $title, array $o = array() ) {
		global $wpdb;
		$o  += array( 'type' => '', 'id' => 0, 'comp' => 0, 'score' => 0, 'key' => $title, 'evidence' => array() );
		$now = gmdate( 'Y-m-d H:i:s' );
		$fp  = md5( implode( '|', array( $source, $kind, $o['type'], $o['id'], $o['key'] ) ) );
		$t   = self::t();
		$old = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM `{$t}` WHERE fp = %s", $fp ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$row = array(
			'title'      => mb_substr( (string) $title, 0, 250 ),
			'score'      => (float) $o['score'],
			'comp_id'    => (int) $o['comp'],
			'evidence'   => wp_json_encode( $o['evidence'] ),
			'updated_at' => $now,
		);
		if ( $old ) {
			$wpdb->update( $t, 'new' === $old['status'] ? $row : array( 'updated_at' => $now ), array( 'id' => $old['id'] ) ); // phpcs:ignore WordPress.DB
			return (int) $old['id'];
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$t,
			$row + array( 'source' => $source, 'kind' => $kind, 'object_type' => $o['type'], 'object_id' => (int) $o['id'], 'status' => 'new', 'fp' => $fp, 'created_at' => $now )
		);
		return (int) $wpdb->insert_id;
	}

	/** Take back undecided ones of a page that are no longer true. Without a key: all of this kind. */
	public static function withdraw( $source, $kind, $type, $id, $key = null ) {
		global $wpdb;
		$where = array( 'source' => $source, 'kind' => $kind, 'object_type' => $type, 'object_id' => (int) $id, 'status' => 'new' );
		if ( null !== $key ) {
			$where['fp'] = md5( implode( '|', array( $source, $kind, $type, $id, $key ) ) );
		}
		$wpdb->delete( self::t(), $where ); // phpcs:ignore WordPress.DB
	}

	/** Undecided ones that were not found again. */
	public static function expire( $source, $since ) {
		global $wpdb;
		$t = self::t();
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE source = %s AND status = 'new' AND updated_at < %s", $source, $since ) ); // phpcs:ignore WordPress.DB
	}

	public static function get( $id ) {
		global $wpdb;
		$t = self::t();
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $r ? self::present( $r ) : null;
	}

	public static function set( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUS, true ) || ! self::get( $id ) ) {
			return false;
		}
		$wpdb->update( self::t(), array( 'status' => $status, 'user_id' => get_current_user_id(), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		Audit::log( 'opportunity_' . $status, '', 'opportunity', $id );
		return true;
	}

	public static function plan( $id, array $plan ) {
		global $wpdb;
		$wpdb->update( self::t(), array( 'plan' => wp_json_encode( $plan ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function open() {
		global $wpdb;
		$t = self::t();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE status = 'new'" ); // phpcs:ignore WordPress.DB
	}

	public static function search( array $f = array(), $page = 1, $per = 25 ) {
		global $wpdb;
		$t     = self::t();
		$where = array( '1=1' );
		foreach ( array( 'status', 'kind', 'source' ) as $k ) {
			if ( ! empty( $f[ $k ] ) && 'all' !== $f[ $k ] ) {
				$where[] = $wpdb->prepare( "{$k} = %s", $f[ $k ] ); // phpcs:ignore WordPress.DB
			}
		}
		if ( ! empty( $f['comp'] ) ) {
			$where[] = $wpdb->prepare( 'comp_id = %d', $f['comp'] );
		}
		if ( ! empty( $f['id'] ) ) {
			$where[] = $wpdb->prepare( 'object_type = %s AND object_id = %d', $f['type'], $f['id'] );
		}
		$w = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB
		$tot    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE {$w}" );
		$rows   = (array) $wpdb->get_results( "SELECT * FROM `{$t}` WHERE {$w} ORDER BY score DESC, id DESC LIMIT " . (int) $per . ' OFFSET ' . ( max( 1, (int) $page ) - 1 ) * (int) $per, ARRAY_A );
		$counts = array();
		foreach ( (array) $wpdb->get_results( "SELECT kind, COUNT(*) n FROM `{$t}` WHERE status = 'new' GROUP BY kind", ARRAY_A ) as $r ) {
			$counts[ $r['kind'] ] = (int) $r['n'];
		}
		// phpcs:enable
		return array( 'items' => array_map( array( __CLASS__, 'present' ), $rows ), 'total' => $tot, 'per' => $per, 'counts' => $counts );
	}

	public static function present( array $r ) {
		return array(
			'id'       => (int) $r['id'],
			'source'   => $r['source'],
			'kind'     => $r['kind'],
			'title'    => $r['title'],
			'type'     => $r['object_type'],
			'obj'      => (int) $r['object_id'],
			'page'     => (int) $r['object_id'] ? Urls::describe( $r['object_type'], (int) $r['object_id'] ) : null,
			'comp'     => (int) $r['comp_id'],
			'score'    => round( (float) $r['score'], 1 ),
			'evidence' => (array) json_decode( (string) $r['evidence'], true ),
			'plan'     => json_decode( (string) $r['plan'], true ),
			'status'   => $r['status'],
			'created'  => $r['created_at'],
			'updated'  => $r['updated_at'],
		);
	}
}
