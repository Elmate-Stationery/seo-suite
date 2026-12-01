<?php
/**
 * REST API for AI Agent insights (Search Console, links, FAQ, 404 redirects, title tests).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\AI\Gsc;
use SEO_Suite\AI\Insights;
use SEO_Suite\Capabilities;

defined( 'ABSPATH' ) || exit;

final class AI_Insights_Controller {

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
			register_rest_route( self::NS, '/ai/insights/' . $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $m ) );
		};
		$r( 'gsc-test', 'POST', array( $this, 'gsc_test' ) );
		$r( 'opportunities', 'GET', array( $this, 'opportunities' ) );
		$r( 'decay', 'GET', array( $this, 'decay' ) );
		$r( 'cannibalization', 'GET', array( $this, 'cannibalization' ) );
		$r( 'queue', 'POST', array( $this, 'queue' ) );
		$r( 'links', 'POST', array( $this, 'links' ) );
		$r( 'faq', 'POST', array( $this, 'faq' ) );
		$r( 'redirects', 'POST', array( $this, 'redirects' ) );
		$r( 'redirects/apply', 'POST', array( $this, 'redirect_apply' ) );
		$r( 'ab', 'GET', array( $this, 'ab_list' ) );
		$r( 'ab/start', 'POST', array( $this, 'ab_start' ) );
		$r( 'ab/finish', 'POST', array( $this, 'ab_finish' ) );
	}

	private function out( $res ) {
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	private function body( \WP_REST_Request $r ) {
		return (array) $r->get_json_params();
	}

	private function can_edit_post( $id ) {
		return $id && current_user_can( 'edit_post', $id );
	}

	private function forbidden() {
		return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
	}

	private function long() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}

	public function gsc_test() {
		list( $s, $e ) = Gsc::range( 7 );
		$rows          = Gsc::query( array( 'startDate' => $s, 'endDate' => $e, 'dimensions' => array( 'page' ), 'rowLimit' => 1 ) );
		return is_wp_error( $rows ) ? $rows : rest_ensure_response( array( 'ok' => true ) );
	}

	public function opportunities() {
		$this->long();
		return $this->out( Insights::opportunities() );
	}

	public function decay() {
		$this->long();
		return $this->out( Insights::decay() );
	}

	public function cannibalization() {
		$this->long();
		return $this->out( Insights::cannibalization() );
	}

	public function queue( \WP_REST_Request $r ) {
		$b = $this->body( $r );
		return rest_ensure_response( array( 'queued' => Insights::queue_rewrites( isset( $b['items'] ) && is_array( $b['items'] ) ? $b['items'] : array() ) ) );
	}

	public function links( \WP_REST_Request $r ) {
		$id = (int) ( $this->body( $r )['post_id'] ?? 0 );
		if ( ! $this->can_edit_post( $id ) ) {
			return $this->forbidden();
		}
		$this->long();
		return $this->out( Insights::links( $id ) );
	}

	public function faq( \WP_REST_Request $r ) {
		$id = (int) ( $this->body( $r )['post_id'] ?? 0 );
		if ( ! $this->can_edit_post( $id ) ) {
			return $this->forbidden();
		}
		$this->long();
		return $this->out( Insights::faq( $id ) );
	}

	public function redirects() {
		$this->long();
		return $this->out( Insights::redirects_404() );
	}

	public function redirect_apply( \WP_REST_Request $r ) {
		if ( ! current_user_can( Capabilities::REDIRECTS ) ) {
			return $this->forbidden();
		}
		$b   = $this->body( $r );
		$res = Insights::create_redirect( isset( $b['origin'] ) ? (string) $b['origin'] : '', isset( $b['target_id'] ) ? (int) $b['target_id'] : 0 );
		return is_wp_error( $res ) ? $res : rest_ensure_response( array( 'created' => true ) );
	}

	public function ab_list() {
		$this->long();
		return rest_ensure_response( array( 'items' => Insights::ab_list() ) );
	}

	public function ab_start( \WP_REST_Request $r ) {
		$b  = $this->body( $r );
		$id = isset( $b['post_id'] ) ? (int) $b['post_id'] : 0;
		if ( ! $this->can_edit_post( $id ) ) {
			return $this->forbidden();
		}
		$this->long();
		return $this->out( Insights::ab_start( $id, isset( $b['title'] ) ? (string) $b['title'] : '' ) );
	}

	public function ab_finish( \WP_REST_Request $r ) {
		$b  = $this->body( $r );
		$id = isset( $b['post_id'] ) ? (int) $b['post_id'] : 0;
		if ( ! $this->can_edit_post( $id ) ) {
			return $this->forbidden();
		}
		return $this->out( Insights::ab_finish( $id, isset( $b['action'] ) && 'revert' === $b['action'] ? 'revert' : 'keep' ) );
	}
}
