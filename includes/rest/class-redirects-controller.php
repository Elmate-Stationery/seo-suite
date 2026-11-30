<?php
/**
 * REST API for redirects and the 404 log.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Capabilities;
use SEO_Suite\Database;
use SEO_Suite\Redirects\Store;

defined( 'ABSPATH' ) || exit;

final class Redirects_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function permission() {
		return current_user_can( Capabilities::REDIRECTS );
	}

	public function routes() {
		$p = array( $this, 'permission' );
		register_rest_route( self::NS, '/redirects', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => $p ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => $p ),
		) );
		register_rest_route( self::NS, '/redirects/(?P<id>\d+)', array(
			array( 'methods' => 'POST', 'callback' => array( $this, 'update' ), 'permission_callback' => $p ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'destroy' ), 'permission_callback' => $p ),
		) );
		register_rest_route( self::NS, '/redirects/bulk-delete', array( 'methods' => 'POST', 'callback' => array( $this, 'bulk_delete' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/redirects/export', array( 'methods' => 'GET', 'callback' => array( $this, 'export' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/redirects/import', array( 'methods' => 'POST', 'callback' => array( $this, 'import' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/logs', array( 'methods' => 'GET', 'callback' => array( $this, 'logs' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/logs/(?P<id>\d+)', array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_log' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/logs/clear', array( 'methods' => 'POST', 'callback' => array( $this, 'clear_logs' ), 'permission_callback' => $p ) );
	}

	public function index( \WP_REST_Request $r ) {
		$res = Store::query(
			array(
				'search'   => sanitize_text_field( (string) $r['search'] ),
				'page'     => (int) $r['page'],
				'per_page' => (int) $r['per_page'],
				'type'     => (int) $r['type'],
				'format'   => sanitize_key( (string) $r['format'] ),
			)
		);
		return rest_ensure_response( $res );
	}

	public function create( \WP_REST_Request $r ) {
		$res = Store::create( (array) $r->get_json_params() );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	public function update( \WP_REST_Request $r ) {
		if ( ! Store::get( (int) $r['id'] ) ) {
			return new \WP_Error( 'seo_suite_not_found', __( 'Redirect not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$res = Store::update( (int) $r['id'], (array) $r->get_json_params() );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	public function destroy( \WP_REST_Request $r ) {
		Store::delete( (int) $r['id'] );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	public function bulk_delete( \WP_REST_Request $r ) {
		$ids = (array) ( $r->get_json_params()['ids'] ?? array() );
		foreach ( $ids as $id ) {
			Store::delete( (int) $id );
		}
		return rest_ensure_response( array( 'deleted' => count( $ids ) ) );
	}

	public function export( \WP_REST_Request $r ) {
		$format = in_array( $r['format'], array( 'csv', 'htaccess', 'nginx' ), true ) ? $r['format'] : 'csv';
		return rest_ensure_response( Store::export( $format ) );
	}

	public function import( \WP_REST_Request $r ) {
		$content = (string) ( $r->get_json_params()['content'] ?? '' );
		if ( '' === trim( $content ) ) {
			return new \WP_Error( 'seo_suite_empty', __( 'The file is empty.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( Store::import_csv( $content ) );
	}

	public function logs( \WP_REST_Request $r ) {
		global $wpdb;
		$t      = Database::table( '404_logs' );
		$page   = max( 1, (int) $r['page'] );
		$per    = 25;
		$search = sanitize_text_field( (string) $r['search'] );
		$where  = '1=1';
		$params = array();
		if ( '' !== $search ) {
			$where   .= ' AND url LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE {$where}", $params ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE {$where} ORDER BY hits DESC, last_seen_at DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		return rest_ensure_response( array( 'rows' => $rows, 'total' => $total, 'per_page' => $per ) );
	}

	public function delete_log( \WP_REST_Request $r ) {
		global $wpdb;
		$wpdb->delete( Database::table( '404_logs' ), array( 'id' => (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	public function clear_logs() {
		global $wpdb;
		$t = Database::table( '404_logs' );
		$wpdb->query( "TRUNCATE TABLE `{$t}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return rest_ensure_response( array( 'cleared' => true ) );
	}
}
