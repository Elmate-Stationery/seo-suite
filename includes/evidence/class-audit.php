<?php
/**
 * Who did what: settings, keys, approvals, reverts, overrides. Kept for two years.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Audit {

	const KEEP = 730;

	public static function log( $action, $detail = '', $type = '', $id = 0 ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'audit' ),
			array(
				'user_id'     => get_current_user_id(),
				'action'      => substr( (string) $action, 0, 40 ),
				'object_type' => (string) $type,
				'object_id'   => (int) $id,
				'detail'      => mb_substr( is_string( $detail ) ? $detail : (string) wp_json_encode( $detail ), 0, 2000 ),
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/** @return array{items:array,total:int} */
	public static function search( $page = 1, $per = 50, $action = '' ) {
		global $wpdb;
		$t     = Database::table( 'audit' );
		$where = '' === $action ? '1=1' : $wpdb->prepare( 'action = %s', $action );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE {$where}" );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( max( 1, (int) $page ) - 1 ) * $per ), ARRAY_A );
		// phpcs:enable
		foreach ( $rows as &$r ) {
			$u         = $r['user_id'] ? get_userdata( (int) $r['user_id'] ) : null;
			$r['user'] = $u ? $u->display_name : __( 'Automation', 'seo-suite' );
			$r['name'] = in_array( $r['object_type'], array( 'post', 'term' ), true ) ? Urls::describe( $r['object_type'], (int) $r['object_id'] )['title'] : '';
		}
		return array( 'items' => $rows, 'total' => $total );
	}

	public static function purge() {
		global $wpdb;
		$t = Database::table( 'audit' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - self::KEEP * DAY_IN_SECONDS ) ) );
	}
}
