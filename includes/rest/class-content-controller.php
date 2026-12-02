<?php
/**
 * REST API for content gaps, keyword briefs and drafts.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Capabilities;
use SEO_Suite\Content\Briefs;
use SEO_Suite\Content\Generator;
use SEO_Suite\Content\Inventory;
use SEO_Suite\Content\Jobs;
use SEO_Suite\Evidence\Urls;

defined( 'ABSPATH' ) || exit;

final class Content_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/** Reviewers work on content without access to the settings. */
	public function can() {
		return current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::REVIEW );
	}

	public function routes() {
		$m = array( $this, 'can' );
		$r = static function ( $path, $methods, $cb ) use ( $m ) {
			register_rest_route( self::NS, '/content/' . $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $m ) );
		};
		$r( 'pages', 'GET', array( $this, 'pages' ) );
		$r( 'pages/scan', 'POST', array( $this, 'scan' ) );
		$r( 'pages/act', 'POST', array( $this, 'act' ) );
		$r( 'find', 'GET', array( $this, 'find' ) );
		$r( 'briefs', 'GET', array( $this, 'briefs' ) );
		$r( 'briefs', 'POST', array( $this, 'brief_save' ) );
		$r( 'briefs/draft', 'GET', array( $this, 'brief_draft' ) );
		$r( 'briefs/(?P<id>\d+)', 'GET', array( $this, 'brief' ) );
		$r( 'briefs/(?P<id>\d+)', 'DELETE', array( $this, 'brief_delete' ) );
		$r( 'sets', 'GET', array( $this, 'sets' ) );
		$r( 'sets', 'POST', array( $this, 'set_save' ) );
		$r( 'suggest', 'POST', array( $this, 'suggest' ) );
		$r( 'conflicts', 'GET', array( $this, 'conflicts' ) );
		$r( 'jobs', 'GET', array( $this, 'jobs' ) );
		$r( 'jobs', 'POST', array( $this, 'job_start' ) );
		$r( 'jobs/run', 'POST', array( $this, 'run' ) );
		$r( 'jobs/(?P<id>\d+)', 'GET', array( $this, 'job' ) );
		$r( 'jobs/(?P<id>\d+)/(?P<do>answer|edit|section|approve|reject|retry|revert)', 'POST', array( $this, 'job_do' ) );
	}

	private function body( \WP_REST_Request $r ) {
		return (array) $r->get_json_params();
	}

	private function s( \WP_REST_Request $r, $k ) {
		return sanitize_text_field( (string) $r->get_param( $k ) );
	}

	private function pg( \WP_REST_Request $r ) {
		return max( 1, (int) $r->get_param( 'page' ) );
	}

	private function missing() {
		return new \WP_Error( 'seo_suite_missing', __( 'Not found.', 'seo-suite' ), array( 'status' => 404 ) );
	}

	private function ok( $res ) {
		return is_wp_error( $res ) ? $res : array( 'ok' => true );
	}

	/* Pages ---------------------------------------------------------------------- */

	public function pages( \WP_REST_Request $r ) {
		return Inventory::search( array( 'class' => $this->s( $r, 'class' ), 'kind' => $this->s( $r, 'kind' ), 'missing' => $this->s( $r, 'missing' ), 's' => $this->s( $r, 's' ), 'sort' => $this->s( $r, 'sort' ) ), $this->pg( $r ) );
	}

	public function scan( \WP_REST_Request $r ) {
		if ( ! empty( $this->body( $r )['restart'] ) ) {
			update_option( Inventory::CURSOR, array( 'post' => 0, 'term' => 0, 'done' => 0, 'started' => time() ), false );
		}
		return Inventory::step( 200 );
	}

	/** Several pages: leave out, include or hide. Merge and delete: one page at a time. */
	public function act( \WP_REST_Request $r ) {
		$b     = $this->body( $r );
		$do    = isset( $b['action'] ) ? sanitize_key( $b['action'] ) : '';
		$items = isset( $b['items'] ) && is_array( $b['items'] ) ? array_slice( $b['items'], 0, in_array( $do, array( 'merge', 'trash' ), true ) ? 1 : 50 ) : array();
		$out   = array( 'done' => 0, 'errors' => array() );
		foreach ( $items as $i ) {
			$type = isset( $i['type'] ) && 'term' === $i['type'] ? 'term' : 'post';
			$id   = isset( $i['id'] ) ? absint( $i['id'] ) : 0;
			$res  = $id && ( 'post' !== $type || get_post( $id ) ) ? Inventory::act( $type, $id, $do, array( 'target' => isset( $b['target'] ) ? absint( $b['target'] ) : 0, 'reason' => isset( $b['reason'] ) ? (string) $b['reason'] : '' ) ) : $this->missing();
			if ( is_wp_error( $res ) ) {
				$out['errors'][] = Urls::describe( $type, $id )['title'] . ': ' . $res->get_error_message();
			} else {
				$out['done']++;
			}
		}
		return $out;
	}

	/** Find a published page by title. */
	public function find( \WP_REST_Request $r ) {
		$out = array();
		foreach ( get_posts( array( 's' => $this->s( $r, 's' ), 'post_type' => \SEO_Suite\Options::post_types(), 'post_status' => 'publish', 'numberposts' => 15 ) ) as $p ) {
			$out[] = array( 'id' => $p->ID, 'title' => wp_strip_all_tags( get_the_title( $p ) ), 'kind' => $p->post_type );
		}
		return array( 'items' => $out );
	}

	/* Briefs ---------------------------------------------------------------------- */

	public function briefs( \WP_REST_Request $r ) {
		return Briefs::search( 'brief', $this->pg( $r ) );
	}

	private function with_options( $b ) {
		$b['mode']      = $b['obj'] ? Generator::modes( $b['type'], $b['obj'] ) : array( 'mode' => 'create', 'format' => '', 'why' => '' );
		$b['templates'] = Generator::templates();
		$b['page']      = $b['obj'] ? Urls::describe( $b['type'], $b['obj'] ) : null;
		$b['facts']     = $b['obj'] ? mb_substr( Briefs::fact_text( array( 'data' => array( 'facts' => '' ) ) + $b ), 0, 1500 ) : '';
		$b['types']     = array_values( array_diff( \SEO_Suite\AI\Settings::post_types(), array( 'product' ) ) );
		return $b;
	}

	public function brief_draft( \WP_REST_Request $r ) {
		$type = 'term' === $this->s( $r, 'type' ) ? 'term' : 'post';
		$id   = (int) $r->get_param( 'obj' );
		if ( $id && ! Urls::can_edit( $type, $id ) ) {
			return $this->missing();
		}
		return $this->with_options( Briefs::draft( $type, $id, (int) $r->get_param( 'opportunity' ) ) );
	}

	public function brief( \WP_REST_Request $r ) {
		$b = Briefs::get( (int) $r['id'] );
		return $b ? ( 'set' === $b['kind'] ? $b : $this->with_options( $b ) ) : $this->missing();
	}

	public function brief_save( \WP_REST_Request $r ) {
		$b  = $this->body( $r );
		$id = Briefs::save( $b, isset( $b['id'] ) ? absint( $b['id'] ) : 0 );
		return is_wp_error( $id ) ? $id : array( 'id' => $id, 'conflicts' => $this->conflict_list( Briefs::get( $id ) ) );
	}

	private function conflict_list( $b ) {
		return Briefs::conflicts( $b['data']['primary'], $b['type'], $b['obj'], $b['id'] );
	}

	public function brief_delete( \WP_REST_Request $r ) {
		if ( Jobs::of_brief( (int) $r['id'] ) ) {
			return new \WP_Error( 'seo_suite_content', __( 'Reject the open draft first.', 'seo-suite' ), array( 'status' => 409 ) );
		}
		return Briefs::delete( (int) $r['id'] ) ? array( 'ok' => true ) : $this->missing();
	}

	public function sets( \WP_REST_Request $r ) {
		return Briefs::search( 'set', $this->pg( $r ) );
	}

	public function set_save( \WP_REST_Request $r ) {
		$b  = $this->body( $r );
		$id = Briefs::save_set( isset( $b['name'] ) ? (string) $b['name'] : '', isset( $b['items'] ) && is_array( $b['items'] ) ? $b['items'] : array(), isset( $b['seed'] ) ? (string) $b['seed'] : '' );
		return is_wp_error( $id ) ? $id : array( 'id' => $id );
	}

	public function suggest( \WP_REST_Request $r ) {
		$b = $this->body( $r );
		if ( ! empty( $b['obj'] ) && ! Urls::can_edit( isset( $b['type'] ) && 'term' === $b['type'] ? 'term' : 'post', absint( $b['obj'] ) ) ) {
			return $this->missing();
		}
		return Briefs::suggest( $b );
	}

	public function conflicts( \WP_REST_Request $r ) {
		return array( 'items' => Briefs::conflicts( $this->s( $r, 'phrase' ), 'term' === $this->s( $r, 'type' ) ? 'term' : 'post', (int) $r->get_param( 'obj' ), (int) $r->get_param( 'brief' ) ) );
	}

	/* Drafts ---------------------------------------------------------------------- */

	public function jobs( \WP_REST_Request $r ) {
		$s = $this->s( $r, 'status' );
		return Jobs::search( '' === $s ? 'open' : ( 'all' === $s ? '' : $s ), $this->pg( $r ) );
	}

	public function job_start( \WP_REST_Request $r ) {
		$b  = $this->body( $r );
		$id = Jobs::create( isset( $b['brief'] ) ? absint( $b['brief'] ) : 0, array( 'seen' => ! empty( $b['seen'] ) ) );
		return is_wp_error( $id ) ? $id : array( 'id' => $id );
	}

	public function run() {
		return Jobs::process( 1 );
	}

	public function job( \WP_REST_Request $r ) {
		$j = Jobs::get( (int) $r['id'] );
		if ( ! $j || ( $j['obj'] && ! Urls::can_edit( $j['type'], $j['obj'] ) && ! current_user_can( Capabilities::MANAGE ) ) ) {
			return $this->missing();
		}
		return Jobs::present( $j, true );
	}

	public function job_do( \WP_REST_Request $r ) {
		$id = (int) $r['id'];
		$b  = $this->body( $r );
		switch ( $r['do'] ) {
			case 'answer':
				return $this->ok( Jobs::answer( $id, isset( $b['answers'] ) && is_array( $b['answers'] ) ? $b['answers'] : array() ) );
			case 'edit':
				return $this->ok( Jobs::edit( $id, isset( $b['sections'] ) && is_array( $b['sections'] ) ? $b['sections'] : array(), isset( $b['title'] ) ? (string) $b['title'] : null ) );
			case 'section':
				return $this->ok( Jobs::section( $id, isset( $b['n'] ) ? absint( $b['n'] ) : 0, isset( $b['wish'] ) ? (string) $b['wish'] : '' ) );
			case 'approve':
				return Jobs::approve( $id, isset( $b['confirmed'] ) && is_array( $b['confirmed'] ) ? array_map( 'strval', $b['confirmed'] ) : array(), isset( $b['reason'] ) ? (string) $b['reason'] : '', isset( $b['publish_at'] ) ? (string) $b['publish_at'] : '' );
			case 'reject':
				return $this->ok( Jobs::reject( $id, isset( $b['why'] ) ? (string) $b['why'] : '' ) );
			case 'retry':
				return $this->ok( Jobs::retry( $id ) );
			case 'revert':
				return $this->ok( Jobs::revert( $id ) );
		}
		return $this->missing();
	}
}
