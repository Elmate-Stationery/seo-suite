<?php
/**
 * REST API for evidence: changes and results, index status, IndexNow log, alerts, audit log, import, protection.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Capabilities;
use SEO_Suite\Evidence\Alerts;
use SEO_Suite\Evidence\Audit;
use SEO_Suite\Evidence\Changes;
use SEO_Suite\Evidence\Google_Events;
use SEO_Suite\Evidence\Index_Status;
use SEO_Suite\Evidence\Stability;
use SEO_Suite\Evidence\Stats;
use SEO_Suite\Evidence\Urls;
use SEO_Suite\AI\Gsc;
use SEO_Suite\Technical\Index_Now;

defined( 'ABSPATH' ) || exit;

final class Evidence_Controller {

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
			register_rest_route( self::NS, '/evidence/' . $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $m ) );
		};
		$r( 'changes', 'GET', array( $this, 'changes' ) );
		$r( 'changes/(?P<id>\d+)', 'GET', array( $this, 'change' ) );
		$r( 'index', 'GET', array( $this, 'index' ) );
		$r( 'index/check', 'POST', array( $this, 'index_check' ) );
		$r( 'index/console', 'POST', array( $this, 'console' ) );
		$r( 'indexnow', 'GET', array( $this, 'indexnow' ) );
		$r( 'indexnow/(?P<id>\d+)/retry', 'POST', array( $this, 'indexnow_retry' ) );
		$r( 'alerts', 'GET', array( $this, 'alerts' ) );
		$r( 'alerts/(?P<id>\d+)', 'POST', array( $this, 'alert_set' ) );
		$r( 'alerts/mute', 'POST', array( $this, 'mute' ) );
		$r( 'alerts/unmute', 'POST', array( $this, 'unmute' ) );
		$r( 'audit', 'GET', array( $this, 'audit' ) );
		$r( 'import', 'GET', array( $this, 'import_state' ) );
		$r( 'import', 'POST', array( $this, 'import_run' ) );
		$r( 'protect', 'POST', array( $this, 'protect' ) );
	}

	private function body( \WP_REST_Request $r ) {
		return (array) $r->get_json_params();
	}

	private function page( \WP_REST_Request $r ) {
		return max( 1, (int) $r->get_param( 'page' ) );
	}

	private function missing() {
		return new \WP_Error( 'seo_suite_missing', __( 'Not found.', 'seo-suite' ), array( 'status' => 404 ) );
	}

	public function changes( \WP_REST_Request $r ) {
		return Changes::search(
			array(
				'type'    => sanitize_key( (string) $r->get_param( 'type' ) ),
				'id'      => (int) $r->get_param( 'object' ),
				'source'  => sanitize_key( (string) $r->get_param( 'source' ) ),
				'verdict' => sanitize_key( (string) $r->get_param( 'verdict' ) ),
			),
			$this->page( $r )
		);
	}

	public function change( \WP_REST_Request $r ) {
		$row = Changes::get( (int) $r['id'] );
		return $row ? Changes::present( $row, true ) : $this->missing();
	}

	public function index( \WP_REST_Request $r ) {
		return array_merge(
			Index_Status::overview( sanitize_key( (string) $r->get_param( 'status' ) ), $this->page( $r ) ),
			array( 'labels' => Index_Status::labels(), 'left' => Index_Status::left(), 'gsc' => Gsc::configured() )
		);
	}

	/** An address of this site from the request, or an error. */
	private function own_url( \WP_REST_Request $r ) {
		$b   = $this->body( $r );
		$url = isset( $b['url'] ) ? esc_url_raw( (string) $b['url'] ) : '';
		return '' !== $url && Urls::is_own( $url ) ? $url : new \WP_Error( 'seo_suite_url', __( 'This is not an address of this site.', 'seo-suite' ), array( 'status' => 400 ) );
	}

	public function index_check( \WP_REST_Request $r ) {
		$url = $this->own_url( $r );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		if ( ! Gsc::configured() ) {
			return new \WP_Error( 'seo_suite_gsc_off', __( 'Search Console is not connected.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		if ( Index_Status::left() < 1 ) {
			return new \WP_Error( 'seo_suite_index_limit', __( 'The daily limit of index checks is used up.', 'seo-suite' ), array( 'status' => 429 ) );
		}
		$row = Index_Status::check( $url );
		return is_wp_error( $row ) ? $row : Index_Status::present( $row );
	}

	/** Opening Search Console is logged as exactly that. It is no proof of a request or of indexing. */
	public function console( \WP_REST_Request $r ) {
		$url = $this->own_url( $r );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		Audit::log( 'console_opened', array( 'url' => $url ) );
		return array( 'url' => Index_Status::console_link( $url ) );
	}

	public function indexnow() {
		return array( 'items' => Index_Now::log( 100 ) );
	}

	public function indexnow_retry( \WP_REST_Request $r ) {
		return Index_Now::retry( (int) $r['id'] ) ? array( 'ok' => true ) : $this->missing();
	}

	public function alerts( \WP_REST_Request $r ) {
		return array_merge(
			Alerts::search(
				array(
					'source'   => sanitize_key( (string) $r->get_param( 'source' ) ),
					'status'   => sanitize_key( (string) $r->get_param( 'status' ) ),
					'severity' => (int) $r->get_param( 'severity' ),
					'ref'      => (int) $r->get_param( 'ref' ),
				),
				$this->page( $r )
			),
			array( 'muted' => Alerts::muted_list() )
		);
	}

	public function alert_set( \WP_REST_Request $r ) {
		$b = $this->body( $r );
		$s = isset( $b['status'] ) ? sanitize_key( (string) $b['status'] ) : '';
		if ( ! Alerts::get( (int) $r['id'] ) ) {
			return $this->missing();
		}
		Alerts::set( (int) $r['id'], $s );
		return array( 'ok' => true, 'open' => Alerts::open() );
	}

	public function mute( \WP_REST_Request $r ) {
		$b = array_merge( array( 'source' => '', 'kind' => '', 'ref' => 0, 'days' => 30 ), $this->body( $r ) );
		if ( '' === $b['source'] || '' === $b['kind'] ) {
			return $this->missing();
		}
		Alerts::mute( sanitize_key( $b['source'] ), '*' === $b['kind'] ? '*' : sanitize_key( $b['kind'] ), (int) $b['ref'], max( 0, (int) $b['days'] ) );
		return array( 'muted' => Alerts::muted_list() );
	}

	public function unmute( \WP_REST_Request $r ) {
		$b = $this->body( $r );
		Alerts::unmute( isset( $b['key'] ) ? sanitize_text_field( (string) $b['key'] ) : '' );
		return array( 'muted' => Alerts::muted_list() );
	}

	public function audit( \WP_REST_Request $r ) {
		return Audit::search( $this->page( $r ), 50, sanitize_key( (string) $r->get_param( 'action' ) ) );
	}

	public function import_state() {
		return array( 'state' => Stats::state(), 'google' => Google_Events::all(), 'gsc' => Gsc::configured() );
	}

	public function import_run() {
		if ( ! Gsc::configured() ) {
			return new \WP_Error( 'seo_suite_gsc_off', __( 'Search Console is not connected.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		Stats::import( 8 );
		return $this->import_state();
	}

	public function protect( \WP_REST_Request $r ) {
		$b    = array_merge( array( 'type' => '', 'id' => 0, 'level' => 0, 'why' => '' ), $this->body( $r ) );
		$type = sanitize_key( $b['type'] );
		if ( ! in_array( $type, array( 'post', 'term' ), true ) || ! Urls::can_edit( $type, (int) $b['id'] ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		$level = (int) $b['level'] ? 3 : 0;
		Stability::save( $type, (int) $b['id'], array( 'protection' => $level, 'protect_why' => $level ? mb_substr( sanitize_text_field( (string) $b['why'] ), 0, 190 ) : '' ) );
		Audit::log( 'protection', array( 'level' => $level ), $type, (int) $b['id'] );
		return Stability::protection( $type, (int) $b['id'] );
	}
}
