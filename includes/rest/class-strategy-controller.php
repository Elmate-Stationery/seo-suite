<?php
/**
 * REST API for reports, competitor explanations and figures of keyword services.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Capabilities;
use SEO_Suite\Competitors\Analyst;
use SEO_Suite\Content\Keyword_Data;
use SEO_Suite\Evidence\Report;

defined( 'ABSPATH' ) || exit;

final class Strategy_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function can_manage() {
		return current_user_can( Capabilities::MANAGE );
	}

	public function routes() {
		$m = array( $this, 'can_manage' );
		$r = static function ( $path, $methods, $cb ) use ( $m ) {
			register_rest_route( self::NS, '/' . $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $m ) );
		};
		$r( 'competitors/changes/(?P<id>\d+)/explain', 'POST', array( $this, 'explain' ) );
		$r( 'reports', 'GET', array( $this, 'reports' ) );
		$r( 'reports', 'POST', array( $this, 'make' ) );
		$r( 'reports/(?P<id>\d+)', 'GET', array( $this, 'report' ) );
		$r( 'reports/(?P<id>\d+)/write', 'POST', array( $this, 'write' ) );
		$r( 'keyword-data', 'GET', array( Keyword_Data::class, 'summary' ) );
		$r( 'keyword-data/fetch', 'POST', array( $this, 'fetch' ) );
		$r( 'keyword-data/import', 'POST', array( $this, 'import' ) );
		$r( 'keyword-data/delete', 'POST', array( $this, 'delete' ) );
	}

	private function s( array $b, $k ) {
		return isset( $b[ $k ] ) && is_scalar( $b[ $k ] ) ? sanitize_text_field( (string) $b[ $k ] ) : '';
	}

	public function explain( \WP_REST_Request $r ) {
		return Analyst::explain( (int) $r['id'] );
	}

	public function reports( \WP_REST_Request $r ) {
		return Report::search( sanitize_key( (string) $r->get_param( 'kind' ) ), max( 1, (int) $r->get_param( 'page' ) ) );
	}

	public function make( \WP_REST_Request $r ) {
		$kind = $this->s( (array) $r->get_json_params(), 'kind' );
		if ( ! in_array( $kind, Report::KINDS, true ) ) {
			return new \WP_Error( 'seo_suite_bad', __( 'Unknown report.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		list( $s, $e ) = Report::period( $kind );
		return Report::get( Report::make( $kind, $s, $e ) );
	}

	public function report( \WP_REST_Request $r ) {
		$x = Report::get( (int) $r['id'] );
		return $x ? $x : new \WP_Error( 'seo_suite_missing', __( 'Not found.', 'seo-suite' ), array( 'status' => 404 ) );
	}

	public function write( \WP_REST_Request $r ) {
		$x = Report::write( (int) $r['id'] );
		return is_wp_error( $x ) ? $x : Report::get( (int) $r['id'] );
	}

	public function fetch( \WP_REST_Request $r ) {
		$b = (array) $r->get_json_params();
		return Keyword_Data::fetch( $this->s( $b, 'provider' ), isset( $b['phrases'] ) && is_array( $b['phrases'] ) ? $b['phrases'] : array() );
	}

	public function import( \WP_REST_Request $r ) {
		$b = (array) $r->get_json_params();
		$t = isset( $b['text'] ) && is_string( $b['text'] ) ? $b['text'] : '';
		if ( strlen( $t ) > 2 * MB_IN_BYTES ) {
			return new \WP_Error( 'seo_suite_big', __( 'The file is too large.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		return Keyword_Data::import( $t, $this->s( $b, 'source' ), $this->s( $b, 'date' ), $this->s( $b, 'area' ) );
	}

	public function delete( \WP_REST_Request $r ) {
		return array( 'deleted' => Keyword_Data::delete( $this->s( (array) $r->get_json_params(), 'provider' ) ) );
	}
}
