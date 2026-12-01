<?php
/**
 * REST API for the editor chat, the assistant, strategy notes, learning, AI search checks and link clicks.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\AI\Assistant;
use SEO_Suite\AI\Chat;
use SEO_Suite\AI\Learning;
use SEO_Suite\AI\Memory;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Visibility;
use SEO_Suite\Capabilities;
use SEO_Suite\Evidence\Analytics;
use SEO_Suite\Evidence\Clicks;

defined( 'ABSPATH' ) || exit;

final class Assistant_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function can_manage() {
		return current_user_can( Capabilities::MANAGE );
	}

	public function can_chat( \WP_REST_Request $r ) {
		$id = (int) $r->get_param( 'post_id' );
		return $id && current_user_can( Capabilities::BULK ) && current_user_can( 'edit_post', $id );
	}

	public function routes() {
		$m = array( $this, 'can_manage' );
		$r = static function ( $path, $methods, $cb, $can = null ) use ( $m ) {
			register_rest_route( self::NS, '/' . $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $can ? $can : $m ) );
		};
		$r( 'ai/chat', 'POST', array( $this, 'chat' ), array( $this, 'can_chat' ) );
		$r( 'assistant/ask', 'POST', array( $this, 'ask' ) );
		$r( 'assistant/act', 'POST', array( $this, 'act' ) );
		$r( 'memory', 'GET', array( $this, 'memory' ) );
		$r( 'memory', 'POST', array( $this, 'remember' ) );
		$r( 'memory/suggest', 'POST', array( Memory::class, 'suggest' ) );
		$r( 'memory/(?P<id>\d+)', 'POST', array( $this, 'set_note' ) );
		$r( 'memory/(?P<id>\d+)/delete', 'POST', array( $this, 'forget' ) );
		$r( 'learning', 'GET', array( $this, 'learning' ) );
		$r( 'learning/clear', 'POST', array( $this, 'unlearn' ) );
		$r( 'visibility', 'GET', array( $this, 'visibility' ) );
		$r( 'visibility/questions', 'POST', array( $this, 'question' ) );
		$r( 'visibility/questions/(?P<id>\d+)/check', 'POST', array( $this, 'check' ) );
		$r( 'visibility/questions/(?P<id>\d+)/delete', 'POST', array( $this, 'drop' ) );
		$r( 'clicks', 'GET', array( $this, 'clicks' ) );
		$r( 'clicks/clear', 'POST', array( $this, 'clear_clicks' ) );
		$r( 'click', 'POST', array( $this, 'click' ), '__return_true' ); // Visitors are not logged in.
	}

	private function s( array $b, $k ) {
		return isset( $b[ $k ] ) && is_scalar( $b[ $k ] ) ? sanitize_textarea_field( (string) $b[ $k ] ) : '';
	}

	private function time() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}

	public function chat( \WP_REST_Request $r ) {
		$this->time();
		return Chat::ask( (int) $r->get_param( 'post_id' ), (array) $r->get_json_params() );
	}

	public function ask( \WP_REST_Request $r ) {
		$this->time();
		$b = (array) $r->get_json_params();
		return Assistant::ask( $this->s( $b, 'question' ), isset( $b['history'] ) && is_array( $b['history'] ) ? $b['history'] : array() );
	}

	public function act( \WP_REST_Request $r ) {
		return Assistant::act( (array) $r->get_json_params() );
	}

	public function memory() {
		return array( 'items' => Memory::all() );
	}

	public function remember( \WP_REST_Request $r ) {
		$b  = (array) $r->get_json_params();
		$id = Memory::add( $this->s( $b, 'kind' ), $this->s( $b, 'body' ) );
		return is_wp_error( $id ) ? $id : $this->memory();
	}

	public function set_note( \WP_REST_Request $r ) {
		Memory::set( (int) $r['id'], (array) $r->get_json_params() );
		return $this->memory();
	}

	public function forget( \WP_REST_Request $r ) {
		Memory::delete( (int) $r['id'] );
		return $this->memory();
	}

	public function learning() {
		return array( 'on' => (bool) Settings::get( 'learn' ), 'stats' => Learning::stats(), 'recent' => Learning::recent() );
	}

	public function unlearn() {
		Learning::clear();
		return $this->learning();
	}

	public function visibility() {
		return array( 'access' => Visibility::access(), 'questions' => Visibility::all(), 'web' => Settings::supports( 'web' ), 'weekly' => (bool) Settings::automatic( 'visibility_weekly' ) );
	}

	public function question( \WP_REST_Request $r ) {
		$id = Visibility::add( $this->s( (array) $r->get_json_params(), 'question' ) );
		return is_wp_error( $id ) ? $id : array( 'id' => $id );
	}

	public function check( \WP_REST_Request $r ) {
		$this->time();
		return Visibility::check( (int) $r['id'] );
	}

	public function drop( \WP_REST_Request $r ) {
		return array( 'deleted' => Visibility::delete( (int) $r['id'] ) );
	}

	public function clicks( \WP_REST_Request $r ) {
		$kind = sanitize_key( (string) $r->get_param( 'kind' ) );
		$days = min( 365, max( 1, (int) ( $r->get_param( 'days' ) ? $r->get_param( 'days' ) : 28 ) ) );
		$out  = Clicks::summary( $days, $kind, max( 1, (int) $r->get_param( 'page' ) ) );
		if ( Analytics::configured() ) {
			list( $s, $e ) = array( gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ), gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
			$x             = Analytics::organic( $s, $e );
			$out['ga4']    = is_wp_error( $x ) ? array( 'error' => $x->get_error_message() ) : $x + array( 'start' => $s, 'end' => $e );
		}
		return $out;
	}

	public function clear_clicks() {
		return array( 'deleted' => Clicks::clear() );
	}

	/** Public counter. Only takes pages of this site, from this site, and stores no visitor data. */
	public function click( \WP_REST_Request $r ) {
		$no = new \WP_REST_Response( null, 204 );
		if ( ! Settings::get( 'track_links' ) ) {
			return $no;
		}
		$from = (string) ( $r->get_header( 'origin' ) ? $r->get_header( 'origin' ) : $r->get_header( 'referer' ) );
		if ( '' === $from || Visibility::host( $from ) !== Visibility::host( home_url() ) || strlen( $r->get_body() ) > 4000 ) {
			return $no;
		}
		$b = json_decode( $r->get_body(), true );
		if ( is_array( $b ) && isset( $b['p'], $b['t'] ) && is_string( $b['p'] ) && is_string( $b['t'] ) ) {
			$page = esc_url_raw( $b['p'], array( 'http', 'https' ) );
			$to   = esc_url_raw( $b['t'], array( 'http', 'https', 'mailto', 'tel' ) );
			if ( '' !== $page && '' !== $to ) {
				Clicks::count( $page, $to );
			}
		}
		return $no;
	}
}
