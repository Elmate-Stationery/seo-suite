<?php
/**
 * REST API for the AI SEO Agent.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\AI\Applier;
use SEO_Suite\AI\Client;
use SEO_Suite\AI\Optimizer;
use SEO_Suite\AI\Queue;
use SEO_Suite\AI\Research;
use SEO_Suite\AI\Secrets;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Store;
use SEO_Suite\AI\Term_Agent;
use SEO_Suite\Capabilities;
use SEO_Suite\Evidence\Urls;

defined( 'ABSPATH' ) || exit;

final class AI_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function can_manage() {
		return current_user_can( Capabilities::MANAGE );
	}

	/** Reviewers decide about suggestions, page by page (edit rights are checked again for each page). */
	public function can_review() {
		return current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::REVIEW );
	}

	public function can_use( \WP_REST_Request $r ) {
		$id = (int) $r->get_param( 'post_id' );
		return current_user_can( Capabilities::BULK ) && ( ! $id || current_user_can( 'edit_post', $id ) );
	}

	public function routes() {
		$m = array( $this, 'can_manage' );
		$u = array( $this, 'can_use' );
		$v = array( $this, 'can_review' );
		$r = static function ( $path, $methods, $cb, $perm ) {
			register_rest_route( self::NS, $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $perm ) );
		};
		$r( '/ai/status', 'GET', array( $this, 'status' ), $m );
		$r( '/ai/settings', 'GET', array( $this, 'get_settings' ), $m );
		$r( '/ai/settings', 'POST', array( $this, 'save_settings' ), $m );
		$r( '/ai/test', 'POST', array( $this, 'test' ), $m );
		$r( '/ai/scan', 'POST', array( $this, 'scan' ), $m );
		$r( '/ai/estimate', 'GET', array( $this, 'estimate' ), $m );
		$r( '/ai/queue/run', 'POST', array( $this, 'run' ), $m );
		$r( '/ai/queue/resume', 'POST', array( $this, 'resume' ), $m );
		$r( '/ai/proposals', 'GET', array( $this, 'proposals' ), $v );
		$r( '/ai/proposals/(?P<id>\d+)/apply', 'POST', array( $this, 'apply' ), $v );
		$r( '/ai/proposals/(?P<id>\d+)/reject', 'POST', array( $this, 'reject' ), $v );
		$r( '/ai/proposals/(?P<id>\d+)/revert', 'POST', array( $this, 'revert' ), $v );
		$r( '/ai/proposals/(?P<id>\d+)/requeue', 'POST', array( $this, 'requeue' ), $m );
		$r( '/ai/apply-safe', 'POST', array( $this, 'apply_safe' ), $m );
		$r( '/ai/log', 'GET', array( $this, 'log' ), $m );
		$r( '/ai/research/keywords', 'POST', array( $this, 'keywords' ), $m );
		$r( '/ai/research/competitors', 'POST', array( $this, 'competitors' ), $m );
		$r( '/ai/enqueue', 'POST', array( $this, 'enqueue' ), array( $this, 'can_bulk' ) );
		$r( '/ai/preview', 'POST', array( $this, 'preview' ), $u );
	}

	public function can_bulk() {
		return current_user_can( Capabilities::BULK );
	}

	/* Status & settings ---------------------------------------------------- */

	private function key_status() {
		$out = array();
		foreach ( Secrets::SLOTS as $p ) {
			$out[ $p ] = array(
				'set'    => Secrets::has( $p ),
				'source' => Secrets::source( $p ),
				'hint'   => Secrets::hint( $p ),
			);
		}
		return $out;
	}

	public function status() {
		list( $tin, $tout ) = Store::tokens_today();
		$counts             = Store::counts();
		$next               = wp_next_scheduled( Queue::CRON );
		return rest_ensure_response(
			array(
				'configured' => Settings::is_configured(),
				'enabled'    => (bool) Settings::get( 'enabled' ),
				'provider'   => (string) Settings::get( 'provider' ),
				'model'      => Settings::model(),
				'mode'       => (string) Settings::get( 'mode' ),
				'counts'     => $counts,
				'usage'      => Store::usage_today(),
				'limit'      => (int) Settings::get( 'daily_limit' ),
				'tokens'     => array( 'in' => $tin, 'out' => $tout ),
				'month'      => \SEO_Suite\AI\Budget::month(),
				'pause'      => Queue::paused(),
				'next_run'   => $next ? (int) $next : 0,
				'scan_done'  => (int) get_option( 'seo_suite_ai_scan_done', 0 ),
				'types'      => Settings::post_types(),
				'cron_off'   => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
				'gsc'        => \SEO_Suite\AI\Gsc::configured(),
			)
		);
	}

	public function get_settings() {
		return rest_ensure_response(
			array(
				'settings' => Settings::all(),
				'keys'     => $this->key_status(),
			)
		);
	}

	public function save_settings( \WP_REST_Request $r ) {
		$body = (array) $r->get_json_params();
		if ( isset( $body['keys'] ) && is_array( $body['keys'] ) ) {
			foreach ( Secrets::SLOTS as $p ) {
				if ( isset( $body['keys'][ $p ] ) && is_string( $body['keys'][ $p ] ) ) {
					$key = trim( $body['keys'][ $p ] );
					if ( '' !== $key ) {
						if ( 'gsc' === $p ) {
							$j = json_decode( $key, true );
							if ( ! is_array( $j ) || empty( $j['client_email'] ) || empty( $j['private_key'] ) ) {
								return new \WP_Error( 'seo_suite_ai_badkey', __( 'Paste the full service account JSON file (it must contain client_email and private_key).', 'seo-suite' ), array( 'status' => 400 ) );
							}
						} elseif ( 'dataforseo' === $p ) {
							if ( ! preg_match( '/^\S+:\S{6,}$/', $key ) ) {
								return new \WP_Error( 'seo_suite_ai_badkey', __( 'Enter the API login and API password of the keyword service with a colon between them.', 'seo-suite' ), array( 'status' => 400 ) );
							}
						} elseif ( strlen( $key ) < 20 || preg_match( '/\s/', $key ) ) {
							return new \WP_Error( 'seo_suite_ai_badkey', __( 'That does not look like a valid API key.', 'seo-suite' ), array( 'status' => 400 ) );
						}
						$stored = Secrets::set( $p, $key );
						if ( is_wp_error( $stored ) ) {
							return $stored;
						}
						\SEO_Suite\Evidence\Audit::log( 'key_saved', $p );
					}
				}
			}
			if ( isset( $body['keys']['clear'] ) && is_array( $body['keys']['clear'] ) ) {
				foreach ( $body['keys']['clear'] as $p ) {
					if ( in_array( $p, Secrets::SLOTS, true ) ) {
						Secrets::set( $p, '' );
						\SEO_Suite\Evidence\Audit::log( 'key_removed', $p );
					}
				}
			}
		}
		unset( $body['keys'] );
		$saved = Settings::update( $body );
		Queue::resume(); // The new settings may have fixed the problem.
		return rest_ensure_response( array( 'saved' => true, 'settings' => $saved, 'keys' => $this->key_status() ) );
	}

	public function test() {
		$res = Client::ask( 'test', 0, 'You are a connection test. Reply with one JSON object only.', 'Reply with {"ok": true}.', array( 'json' => true, 'max_tokens' => 200, 'retries' => 0, 'timeout' => 30 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		Queue::resume();
		return rest_ensure_response( array( 'ok' => true, 'provider' => $res['provider'], 'model' => $res['model'] ) );
	}

	/* Scan, run ------------------------------------------------------------- */

	/** What a full scan would probably cost, from what past pages really used. */
	public function estimate() {
		return rest_ensure_response( array_merge( \SEO_Suite\AI\Budget::estimate( Queue::scan_size() ), array( 'month' => \SEO_Suite\AI\Budget::month() ) ) );
	}

	public function scan( \WP_REST_Request $r ) {
		$b = (array) $r->get_json_params();
		return rest_ensure_response( Queue::scan_chunk( ! empty( $b['reset'] ) ) );
	}

	public function run() {
		if ( ! Settings::is_configured() ) {
			return new \WP_Error( 'seo_suite_ai_nokey', __( 'No API key saved for the selected AI provider.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return rest_ensure_response( Queue::process( 1 ) );
	}

	public function resume() {
		Queue::resume();
		return rest_ensure_response( array( 'resumed' => true ) );
	}

	public function enqueue( \WP_REST_Request $r ) {
		$b      = (array) $r->get_json_params();
		$ids    = array_map( 'absint', (array) ( isset( $b['ids'] ) ? $b['ids'] : array() ) );
		$queued = 0;
		foreach ( array_slice( $ids, 0, 200 ) as $id ) {
			if ( $id && current_user_can( 'edit_post', $id ) && Queue::enqueue( $id, 'manual' ) ) {
				$queued++;
			}
		}
		foreach ( array_slice( array_map( 'absint', (array) ( isset( $b['terms'] ) ? $b['terms'] : array() ) ), 0, 200 ) as $id ) {
			if ( $id && Urls::can_edit( 'term', $id ) && Term_Agent::enqueue( $id ) ) {
				$queued++;
			}
		}
		return rest_ensure_response( array( 'queued' => $queued ) );
	}

	/* Proposals --------------------------------------------------------------- */

	private function present( array $row ) {
		$what  = Urls::describe( 'term' === $row['object_type'] ? 'term' : 'post', $row['object_id'] );
		$items = isset( $row['payload']['items'] ) ? $row['payload']['items'] : array();
		return array(
			'id'         => $row['id'],
			'post_id'    => $row['object_id'],
			'object'     => 'term' === $row['object_type'] ? 'term' : 'post',
			'title'      => $what['title'],
			'type'       => $what['kind'],
			'edit'       => $what['edit'],
			'url'        => $what['url'],
			'status'     => $row['status'],
			'run_mode'   => $row['run_mode'],
			'note'       => $row['note'],
			'rationale'  => isset( $row['payload']['rationale'] ) ? $row['payload']['rationale'] : '',
			'items'      => $items,
			'checks'     => isset( $row['payload']['checks'] ) ? $row['payload']['checks'] : array(),
			'meta'       => isset( $row['payload']['meta'] ) ? $row['payload']['meta'] : null,
			'model'      => $row['model'],
			'created_at' => $row['created_at'],
			'tokens'     => $row['tokens_in'] + $row['tokens_out'],
		);
	}

	public function proposals( \WP_REST_Request $r ) {
		$filter   = sanitize_key( (string) $r['status'] );
		$statuses = array(
			'pending' => array( 'pending' ),
			'applied' => array( 'applied', 'reverted' ),
			'queued'  => array( 'queued', 'running' ),
			'failed'  => array( 'failed', 'skipped', 'rejected', 'outdated', 'replaced' ),
			'all'     => array(),
		);
		$statuses = isset( $statuses[ $filter ] ) ? $statuses[ $filter ] : $statuses['pending'];
		list( $rows, $total ) = Store::search( $statuses, max( 1, (int) $r['page'] ), 15 );
		return rest_ensure_response(
			array(
				'items' => array_map( array( $this, 'present' ), $rows ),
				'total' => $total,
				'pages' => (int) max( 1, ceil( $total / 15 ) ),
			)
		);
	}

	private function reply( $result, $id ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$row = Store::get( $id );
		return rest_ensure_response( array( 'result' => $result, 'proposal' => $row ? $this->present( $row ) : null ) );
	}

	public function apply( \WP_REST_Request $r ) {
		$b     = (array) $r->get_json_params();
		$keys  = isset( $b['keys'] ) && is_array( $b['keys'] ) ? array_map( 'sanitize_text_field', $b['keys'] ) : null;
		$edits = array();
		if ( isset( $b['edits'] ) && is_array( $b['edits'] ) ) {
			foreach ( $b['edits'] as $k => $v ) {
				if ( is_scalar( $v ) ) {
					$edits[ sanitize_text_field( $k ) ] = (string) $v;
				}
			}
		}
		return $this->reply( Applier::apply( (int) $r['id'], $keys, $edits, ! empty( $b['force'] ), false, isset( $b['reason'] ) && is_string( $b['reason'] ) ? sanitize_text_field( $b['reason'] ) : '' ), (int) $r['id'] );
	}

	public function reject( \WP_REST_Request $r ) {
		$b    = (array) $r->get_json_params();
		$keys = isset( $b['keys'] ) && is_array( $b['keys'] ) ? array_map( 'sanitize_text_field', $b['keys'] ) : null;
		return $this->reply( Applier::reject( (int) $r['id'], $keys, isset( $b['reason'] ) && is_scalar( $b['reason'] ) ? sanitize_text_field( (string) $b['reason'] ) : '' ), (int) $r['id'] );
	}

	public function revert( \WP_REST_Request $r ) {
		$b = (array) $r->get_json_params();
		return $this->reply( Applier::revert( (int) $r['id'], ! empty( $b['force'] ) ), (int) $r['id'] );
	}

	public function requeue( \WP_REST_Request $r ) {
		$row = Store::get( (int) $r['id'] );
		if ( ! $row || ! in_array( $row['status'], array( 'failed', 'skipped', 'rejected', 'outdated', 'replaced' ), true ) ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Proposal not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$term = 'term' === $row['object_type'];
		if ( ! Urls::can_edit( $term ? 'term' : 'post', $row['object_id'] ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		// A new row keeps the history of the old one.
		$keep = array_intersect_key( $row['payload'], array( 'fields' => 1, 'keyword' => 1 ) );
		$id   = $term ? Term_Agent::enqueue( $row['object_id'], $keep ) : Queue::enqueue( $row['object_id'], 'manual', $keep );
		if ( ! $id ) {
			return new \WP_Error( 'seo_suite_ai_notallowed', __( 'The AI agent is not enabled for this content type.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'queued' => true, 'id' => $id ) );
	}

	/** Apply every pending SEO-field item (not page text) for the whole queue. */
	public function apply_safe() {
		list( $rows ) = Store::search( array( 'pending' ), 1, 100 );
		$applied      = 0;
		foreach ( $rows as $row ) {
			$keys = array();
			foreach ( (array) ( isset( $row['payload']['items'] ) ? $row['payload']['items'] : array() ) as $i ) {
				if ( 'pending' === $i['status'] && empty( $i['claims'] ) && ! Applier::is_content_key( $i['key'] ) ) {
					$keys[] = $i['key'];
				}
			}
			if ( $keys && Urls::can_edit( 'term' === $row['object_type'] ? 'term' : 'post', $row['object_id'] ) ) {
				$res = Applier::apply( $row['id'], $keys );
				if ( ! is_wp_error( $res ) ) {
					$applied += $res['applied'];
				}
			}
		}
		return rest_ensure_response( array( 'applied' => $applied ) );
	}

	public function log() {
		$rows = Store::recent_log( 60 );
		foreach ( $rows as &$row ) {
			$row['post_title'] = $row['object_id'] ? wp_strip_all_tags( get_the_title( (int) $row['object_id'] ) ) : '';
		}
		return rest_ensure_response( array( 'items' => $rows ) );
	}

	/* Editor preview -------------------------------------------------------- */

	public function preview( \WP_REST_Request $r ) {
		$b       = (array) $r->get_json_params();
		$post_id = (int) $r['post_id'];
		if ( ! $post_id || ! Optimizer::allowed( $post_id, true ) ) {
			return new \WP_Error( 'seo_suite_ai_notallowed', __( 'The AI agent is not enabled for this content type.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$only = isset( $b['fields'] ) && is_array( $b['fields'] ) ? array_values( array_intersect( array( 'seo_title', 'metadesc', 'focuskw', 'social' ), $b['fields'] ) ) : array();
		$res  = Optimizer::generate(
			$post_id,
			( $only ? array( 'fields' => $only ) : array( 'all' => true ) ) + array(
				'meta_only' => true,
				'options'   => 3,
				'keyword'   => isset( $b['keyword'] ) ? sanitize_text_field( (string) $b['keyword'] ) : '',
				'title'     => isset( $b['title'] ) ? (string) $b['title'] : '',
				'content'   => isset( $b['content'] ) ? (string) $b['content'] : '',
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		Store::update(
			Store::insert( $post_id, 'preview', 'manual', array( 'items' => $res['changes'], 'rationale' => $res['rationale'], 'meta' => Queue::record( $res, array(), 'editor' ) ) ),
			array( 'provider' => $res['provider'], 'model' => $res['model'], 'tokens_in' => $res['tokens_in'], 'tokens_out' => $res['tokens_out'] )
		);
		return rest_ensure_response(
			array(
				'items'     => $res['changes'],
				'rationale' => $res['rationale'],
			)
		);
	}

	/* Research ---------------------------------------------------------------- */

	public function keywords( \WP_REST_Request $r ) {
		$b = (array) $r->get_json_params();
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$res = Research::keywords( isset( $b['seed'] ) ? (string) $b['seed'] : '', isset( $b['language'] ) ? (string) $b['language'] : '', isset( $b['country'] ) ? (string) $b['country'] : '' );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	public function competitors( \WP_REST_Request $r ) {
		$b    = (array) $r->get_json_params();
		$urls = isset( $b['urls'] ) ? preg_split( '/[\s,]+/', (string) ( is_array( $b['urls'] ) ? implode( ' ', $b['urls'] ) : $b['urls'] ), -1, PREG_SPLIT_NO_EMPTY ) : array();
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$res = Research::competitors(
			array(
				'post_id' => isset( $b['post_id'] ) ? (int) $b['post_id'] : 0,
				'keyword' => isset( $b['keyword'] ) ? (string) $b['keyword'] : '',
				'urls'    => $urls,
				'auto'    => ! empty( $b['auto'] ),
			)
		);
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}
}
