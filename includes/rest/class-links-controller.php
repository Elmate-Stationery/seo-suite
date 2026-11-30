<?php
/**
 * REST API of the links screen.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\AI\Settings;
use SEO_Suite\Capabilities;
use SEO_Suite\Content\Links;
use SEO_Suite\Indexables\Link_Check;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Links_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function can() {
		return current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::REVIEW );
	}

	public function manage() {
		return current_user_can( Capabilities::MANAGE );
	}

	public function routes() {
		$r = function ( $path, $methods, $cb, $perm = 'can' ) {
			register_rest_route( self::NS, '/links/' . $path, array( 'methods' => $methods, 'callback' => array( $this, $cb ), 'permission_callback' => array( $this, $perm ) ) );
		};
		$r( 'summary', 'GET', 'summary' );
		$r( 'problems', 'GET', 'problems' );
		$r( 'orphans', 'GET', 'orphans' );
		$r( 'suggestions', 'GET', 'suggestions' );
		$r( 'suggestions/(?P<id>\d+)/(?P<do>apply|reject|undo)', 'POST', 'decide' );
		$r( 'address', 'POST', 'address' );
		$r( 'check', 'POST', 'check', 'manage' );
		$r( 'suggest', 'POST', 'suggest', 'manage' );
	}

	public function summary() {
		return array(
			'counts'   => Link_Check::counts(),
			'orphans'  => Link_Check::orphans( 1, 1 )['total'],
			'mine'     => Links::counts(),
			'reading'  => Link_Check::indexing(),
			'enabled'  => (bool) Options::enabled( 'enable_text_link_counter' ),
			'external' => (bool) Settings::get( 'check_external' ),
		);
	}

	private function pg( $r ) {
		return max( 1, (int) $r->get_param( 'page' ) );
	}

	public function problems( \WP_REST_Request $r ) {
		return Link_Check::search( sanitize_key( (string) $r->get_param( 'state' ) ), $this->pg( $r ) );
	}

	public function orphans( \WP_REST_Request $r ) {
		return Link_Check::orphans( $this->pg( $r ) );
	}

	public function suggestions( \WP_REST_Request $r ) {
		return Links::search( sanitize_key( (string) $r->get_param( 'status' ) ), $this->pg( $r ) );
	}

	public function decide( \WP_REST_Request $r ) {
		$id = (int) $r['id'];
		$b  = (array) $r->get_json_params();
		if ( 'apply' === $r['do'] ) {
			$res = Links::apply( $id, isset( $b['reason'] ) ? (string) $b['reason'] : '' );
		} else {
			$res = 'undo' === $r['do'] ? Links::undo( $id ) : Links::reject( $id );
		}
		return is_wp_error( $res ) ? $res : array( 'ok' => true );
	}

	public function address( \WP_REST_Request $r ) {
		$b = (array) $r->get_json_params();
		if ( ! empty( $b['all'] ) ) {
			return Links::readdress_all( esc_url_raw( (string) $b['all'] ) );
		}
		$res = Links::readdress( isset( $b['id'] ) ? absint( $b['id'] ) : 0 );
		return is_wp_error( $res ) ? $res : array( 'done' => 1, 'errors' => array() );
	}

	public function check( \WP_REST_Request $r ) {
		if ( ! empty( ( (array) $r->get_json_params() )['restart'] ) ) {
			Link_Check::restart();
		}
		return array( 'read' => Link_Check::index_step( 150 ), 'judged' => Link_Check::run( 300, 5 ) );
	}

	public function suggest() {
		return array( 'found' => Links::suggest() );
	}
}
