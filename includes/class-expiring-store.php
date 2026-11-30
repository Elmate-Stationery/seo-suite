<?php
/**
 * Key/value cache backed by the seo_expiring_store table.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Expiring_Store {

	public static function get( $key ) {
		global $wpdb;
		$table = Database::table( 'expiring_store' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT value, expires_at FROM `{$table}` WHERE store_key = %s", $key ) );
		if ( ! $row ) {
			return null;
		}
		if ( strtotime( $row->expires_at . ' UTC' ) < time() ) {
			self::delete( $key );
			return null;
		}
		return maybe_unserialize( $row->value );
	}

	public static function set( $key, $value, $ttl = DAY_IN_SECONDS ) {
		global $wpdb;
		$table = Database::table( 'expiring_store' );
		$exp   = gmdate( 'Y-m-d H:i:s', time() + (int) $ttl );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "INSERT INTO `{$table}` (store_key, value, expires_at) VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE value = VALUES(value), expires_at = VALUES(expires_at)", $key, maybe_serialize( $value ), $exp ) );
	}

	public static function delete( $key ) {
		global $wpdb;
		$wpdb->delete( Database::table( 'expiring_store' ), array( 'store_key' => $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Delete every key starting with $prefix. */
	public static function delete_prefix( $prefix ) {
		global $wpdb;
		$table = Database::table( 'expiring_store' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE store_key LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
	}

	public static function purge_expired() {
		global $wpdb;
		$table = Database::table( 'expiring_store' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE expires_at < %s", gmdate( 'Y-m-d H:i:s' ) ) );
	}
}
