<?php
/**
 * REST API for indexing, importers and the file editor.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Capabilities;
use SEO_Suite\Indexables\Builder;
use SEO_Suite\Indexables\Repository;
use SEO_Suite\Options;
use SEO_Suite\Tools\File_Editor;
use SEO_Suite\Tools\Importer;

defined( 'ABSPATH' ) || exit;

final class Tools_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function permission() {
		return current_user_can( Capabilities::MANAGE );
	}

	public function files_permission() {
		return current_user_can( Capabilities::MANAGE ) && current_user_can( 'manage_options' );
	}

	public function routes() {
		$p = array( $this, 'permission' );
		register_rest_route( self::NS, '/index/status', array( 'methods' => 'GET', 'callback' => array( $this, 'index_status' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/index/run', array( 'methods' => 'POST', 'callback' => array( $this, 'index_run' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/health', array( 'methods' => 'GET', 'callback' => array( $this, 'health' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/importers', array( 'methods' => 'GET', 'callback' => array( $this, 'importers' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/importers/run', array( 'methods' => 'POST', 'callback' => array( $this, 'importer_run' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/importers/redirects', array( 'methods' => 'POST', 'callback' => array( $this, 'importer_redirects' ), 'permission_callback' => $p ) );
		register_rest_route( self::NS, '/files/(?P<file>robots|htaccess)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'file_read' ), 'permission_callback' => array( $this, 'files_permission' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'file_write' ), 'permission_callback' => array( $this, 'files_permission' ) ),
		) );
	}

	public function health() {
		return rest_ensure_response( \SEO_Suite\Tools\Health::run() );
	}

	/* Indexing ------------------------------------------------------------------ */

	public function index_status() {
		list( , $posts_total ) = Repository::post_ids( 0, 1 );
		$terms_total           = (int) wp_count_terms( array( 'taxonomy' => Options::taxonomies(), 'hide_empty' => false ) );
		$counts                = Repository::indexed_counts();
		return rest_ensure_response(
			array(
				'posts' => array( 'total' => $posts_total, 'indexed' => $counts['post'] ),
				'terms' => array( 'total' => $terms_total, 'indexed' => $counts['term'] ),
			)
		);
	}

	public function index_run( \WP_REST_Request $r ) {
		$body   = (array) $r->get_json_params();
		$type   = isset( $body['type'] ) && 'terms' === $body['type'] ? 'terms' : 'posts';
		$offset = isset( $body['offset'] ) ? max( 0, (int) $body['offset'] ) : 0;
		$limit  = 25;
		list( $done, $total ) = 'posts' === $type ? Builder::batch_posts( $offset, $limit ) : Builder::batch_terms( $offset, $limit );
		$next = $offset + $done;
		return rest_ensure_response(
			array(
				'type'  => $type,
				'next'  => $next,
				'total' => $total,
				'done'  => $done < $limit || $next >= $total,
			)
		);
	}

	/* Importers ----------------------------------------------------------------- */

	public function importers() {
		return rest_ensure_response( Importer::detect() );
	}

	public function importer_run( \WP_REST_Request $r ) {
		$b = (array) $r->get_json_params();
		return rest_ensure_response( Importer::run( isset( $b['source'] ) ? sanitize_key( $b['source'] ) : '', isset( $b['offset'] ) ? (int) $b['offset'] : 0, ! empty( $b['overwrite'] ) ) );
	}

	public function importer_redirects() {
		return rest_ensure_response( Importer::import_redirects() );
	}

	/* Files --------------------------------------------------------------------- */

	public function file_read( \WP_REST_Request $r ) {
		return rest_ensure_response( File_Editor::read( (string) $r['file'] ) );
	}

	public function file_write( \WP_REST_Request $r ) {
		$b    = (array) $r->get_json_params();
		$file = (string) $r['file'];
		if ( 'robots' === $file && ! empty( $b['reset'] ) ) {
			File_Editor::reset_robots();
			return rest_ensure_response( File_Editor::read( 'robots' ) );
		}
		$res = File_Editor::write( $file, isset( $b['content'] ) ? (string) $b['content'] : '' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( File_Editor::read( $file ) );
	}
}
