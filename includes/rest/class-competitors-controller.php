<?php
/**
 * REST API for competitors and opportunities.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Capabilities;
use SEO_Suite\Competitors\Crawler;
use SEO_Suite\Competitors\Differ;
use SEO_Suite\Competitors\Gaps;
use SEO_Suite\Competitors\Keywords;
use SEO_Suite\Competitors\Products;
use SEO_Suite\Competitors\Profile;
use SEO_Suite\Competitors\Store;
use SEO_Suite\Evidence\Opportunities;

defined( 'ABSPATH' ) || exit;

final class Competitors_Controller {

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
		$r( 'competitors', 'GET', array( Profile::class, 'overview' ) );
		$r( 'competitors', 'POST', array( $this, 'add' ) );
		$r( 'competitors/(?P<id>\d+)', 'GET', array( $this, 'get' ) );
		$r( 'competitors/(?P<id>\d+)', 'POST', array( $this, 'edit' ) );
		$r( 'competitors/(?P<id>\d+)', 'DELETE', array( $this, 'delete' ) );
		$r( 'competitors/(?P<id>\d+)/status', 'POST', array( $this, 'status' ) );
		$r( 'competitors/(?P<id>\d+)/scan', 'POST', array( $this, 'scan' ) );
		$r( 'competitors/(?P<id>\d+)/pages', 'GET', array( $this, 'pages' ) );
		$r( 'competitors/(?P<id>\d+)/products', 'GET', array( $this, 'products' ) );
		$r( 'competitors/changes', 'GET', array( $this, 'changes' ) );
		$r( 'competitors/keywords', 'GET', array( $this, 'keywords' ) );
		$r( 'competitors/keyword', 'GET', array( $this, 'keyword' ) );
		$r( 'competitors/page/(?P<id>\d+)', 'GET', array( $this, 'page' ) );
		$r( 'competitors/page/(?P<id>\d+)', 'POST', array( $this, 'page_set' ) );
		$r( 'competitors/product/(?P<id>\d+)', 'GET', array( $this, 'product' ) );
		$r( 'competitors/product/(?P<id>\d+)', 'POST', array( $this, 'product_set' ) );
		$r( 'opportunities', 'GET', array( $this, 'opportunities' ) );
		$r( 'opportunities/refresh', 'POST', array( $this, 'refresh' ) );
		$r( 'opportunities/(?P<id>\d+)', 'POST', array( $this, 'opportunity' ) );
	}

	private function body( \WP_REST_Request $r ) {
		return (array) $r->get_json_params();
	}

	private function pg( \WP_REST_Request $r ) {
		return max( 1, (int) $r->get_param( 'page' ) );
	}

	private function s( \WP_REST_Request $r, $k ) {
		return sanitize_text_field( (string) $r->get_param( $k ) );
	}

	private function missing() {
		return new \WP_Error( 'seo_suite_missing', __( 'Not found.', 'seo-suite' ), array( 'status' => 404 ) );
	}

	private function saved( $id ) {
		return is_wp_error( $id ) ? $id : Profile::present( Store::get( $id ) );
	}

	public function add( \WP_REST_Request $r ) {
		return $this->saved( Store::save( $this->body( $r ) ) );
	}

	public function edit( \WP_REST_Request $r ) {
		return $this->saved( Store::save( $this->body( $r ), (int) $r['id'] ) );
	}

	public function get( \WP_REST_Request $r ) {
		$p = Profile::get( (int) $r['id'] );
		return $p ? $p : $this->missing();
	}

	public function delete( \WP_REST_Request $r ) {
		return Store::delete( (int) $r['id'] ) ? array( 'ok' => true ) : $this->missing();
	}

	public function status( \WP_REST_Request $r ) {
		$b = $this->body( $r );
		return Store::set_status( (int) $r['id'], isset( $b['status'] ) ? (string) $b['status'] : '' ) ? $this->saved( (int) $r['id'] ) : $this->missing();
	}

	public function scan( \WP_REST_Request $r ) {
		return Crawler::now( (int) $r['id'] ) ? array( 'ok' => true ) : $this->missing();
	}

	public function pages( \WP_REST_Request $r ) {
		return Profile::pages( (int) $r['id'], array( 'state' => $this->s( $r, 'state' ), 'kind' => $this->s( $r, 'kind' ), 's' => $this->s( $r, 's' ), 'watch' => (int) $r->get_param( 'watch' ) ), $this->pg( $r ) );
	}

	public function products( \WP_REST_Request $r ) {
		return Products::search( (int) $r['id'], array( 'show' => $this->s( $r, 'show' ), 's' => $this->s( $r, 's' ) ), $this->pg( $r ) );
	}

	public function changes( \WP_REST_Request $r ) {
		return Differ::search( array( 'comp' => (int) $r->get_param( 'comp' ), 'kind' => $this->s( $r, 'kind' ), 'severity' => (int) $r->get_param( 'severity' ) ), $this->pg( $r ) );
	}

	public function keywords( \WP_REST_Request $r ) {
		return Keywords::search( (int) $r->get_param( 'comp' ), array( 's' => $this->s( $r, 's' ), 'missing' => (int) $r->get_param( 'missing' ), 'strong' => (int) $r->get_param( 'strong' ), 'single' => (int) $r->get_param( 'single' ) ), $this->pg( $r ) );
	}

	public function keyword( \WP_REST_Request $r ) {
		return array( 'items' => Keywords::pages( $this->s( $r, 'term' ), (int) $r->get_param( 'comp' ) ) );
	}

	public function page( \WP_REST_Request $r ) {
		$p = Profile::page( (int) $r['id'] );
		return $p ? $p : $this->missing();
	}

	public function page_set( \WP_REST_Request $r ) {
		$u = Store::url( (int) $r['id'] );
		if ( ! $u ) {
			return $this->missing();
		}
		$b   = $this->body( $r );
		$set = array();
		if ( isset( $b['watch'] ) ) {
			$set['watch'] = $b['watch'] ? 1 : 0;
		}
		if ( ( ! empty( $b['check'] ) || ! empty( $set['watch'] ) ) && 'outside' !== $u['state'] ) {
			$set['next_check'] = Store::now();
		}
		if ( $set ) {
			Store::set_url( $u['id'], $set );
		}
		if ( ! empty( $b['check'] ) ) {
			Crawler::now( (int) $u['comp_id'] );
		}
		return array( 'ok' => true );
	}

	public function product( \WP_REST_Request $r ) {
		$p = Products::get( (int) $r['id'] );
		return $p ? array( 'product' => Products::present( $p ), 'prices' => Products::prices( $p['id'] ) ) : $this->missing();
	}

	public function product_set( \WP_REST_Request $r ) {
		$b  = $this->body( $r );
		$ok = (bool) Products::get( (int) $r['id'] );
		if ( $ok && isset( $b['own'] ) ) {
			$ok = Products::link_own( (int) $r['id'], (int) $b['own'] );
		}
		if ( $ok && isset( $b['dynamic'] ) && ! $b['dynamic'] ) {
			Products::reset_dynamic( (int) $r['id'] );
		}
		return $ok ? array( 'ok' => true ) : $this->missing();
	}

	public function opportunities( \WP_REST_Request $r ) {
		return Opportunities::search( array( 'status' => $this->s( $r, 'status' ), 'kind' => $this->s( $r, 'kind' ), 'source' => $this->s( $r, 'source' ), 'comp' => (int) $r->get_param( 'comp' ) ), $this->pg( $r ) );
	}

	public function refresh() {
		Keywords::index_own( 500 );
		Gaps::refresh();
		do_action( 'seo_suite_opportunities_refresh' );
		return array( 'ok' => true, 'open' => Opportunities::open() );
	}

	public function opportunity( \WP_REST_Request $r ) {
		$b = $this->body( $r );
		return Opportunities::set( (int) $r['id'], isset( $b['status'] ) ? (string) $b['status'] : '' ) ? Opportunities::get( (int) $r['id'] ) : $this->missing();
	}
}
