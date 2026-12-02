<?php
/**
 * REST API for the AI SEO Agent.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\AI\Applier;
use SEO_Suite\AI\Batch;
use SEO_Suite\AI\Budget;
use SEO_Suite\AI\Client;
use SEO_Suite\AI\Gate;
use SEO_Suite\AI\Optimizer;
use SEO_Suite\AI\Queue;
use SEO_Suite\AI\Research;
use SEO_Suite\AI\Secrets;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Store;
use SEO_Suite\AI\Term_Agent;
use SEO_Suite\AI\Image_Agent;
use SEO_Suite\Capabilities;
use SEO_Suite\Content\Jobs;
use SEO_Suite\Evidence\Audit;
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
		$r( '/ai/estimate', 'GET', array( $this, 'estimate' ), array( $this, 'can_bulk' ) );
		$r( '/ai/queue/run', 'POST', array( $this, 'run' ), $m );
		$r( '/ai/queue/resume', 'POST', array( $this, 'resume' ), $m );
		$r( '/ai/queue/cancel', 'POST', array( $this, 'cancel' ), $m );
		$r( '/ai/stop', 'POST', array( $this, 'stop' ), $m );
		$r( '/ai/pause', 'POST', array( $this, 'hold' ), $m );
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
		$r( '/ai/images/(?P<id>\d+)', 'GET', array( $this, 'image_state' ), array( $this, 'can_image' ) );
		$r( '/ai/images/(?P<id>\d+)/suggest', 'POST', array( $this, 'image_suggest' ), array( $this, 'can_image' ) );
		$r( '/ai/images/enqueue', 'POST', array( $this, 'image_enqueue' ), array( $this, 'can_bulk' ) );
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
		$open               = Batch::open();
		return rest_ensure_response(
			array(
				'configured' => Settings::is_configured(),
				'enabled'    => (bool) Settings::automatic(),
				'provider'   => (string) Settings::get( 'provider' ),
				'model'      => Settings::model(),
				'mode'       => (string) Settings::get( 'mode' ),
				'counts'     => $counts,
				'usage'      => Store::usage_today(),
				'limit'      => Budget::daily_limit(),
				'tokens'     => array( 'in' => $tin, 'out' => $tout ),
				'month'      => Budget::month(),
				'day'        => Budget::day(),
				'limits'     => Budget::limits() + array( 'tasks' => Gate::slots() ),
				'budget'     => Settings::budget_confirmed(),
				'warn'       => Budget::warnings(),
				'tests'      => array( 'used' => Store::usage_today( '', 'test' ), 'limit' => Budget::TESTS ),
				'tasks'      => array_map( array( $this, 'who' ), Gate::tasks() ),
				'stop'       => $this->who( Gate::stopped() ),
				'hold'       => $this->who( Gate::held() ),
				'batch'      => $open ? array( 'pages' => count( $open['rows'] ), 'cancel' => ! empty( $open['cancel'] ) ) : null,
				'drafts'     => Jobs::counts(),
				'pause'      => Queue::paused(),
				'next_run'   => $next ? (int) $next : 0,
				'scan_done'  => (int) get_option( 'seo_suite_ai_scan_done', 0 ),
				'types'      => Settings::post_types(),
				'cron_off'   => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
				'gsc'        => \SEO_Suite\AI\Gsc::configured(),
			)
		);
	}

	/** Add the name of the person. */
	public function who( $note ) {
		if ( is_array( $note ) ) {
			$id          = isset( $note['by'] ) ? $note['by'] : ( isset( $note['user'] ) ? $note['user'] : 0 );
			$u           = $id ? get_userdata( (int) $id ) : null;
			$note['name'] = $u ? $u->display_name : __( 'Automation', 'seo-suite' );
		}
		return $note;
	}

	/** Stop everything, or allow requests again. */
	public function stop( \WP_REST_Request $r ) {
		$b  = (array) $r->get_json_params();
		$on = ! empty( $b['on'] );
		Gate::stop( $on, isset( $b['reason'] ) && is_string( $b['reason'] ) ? $b['reason'] : '' );
		Audit::log( $on ? 'ai_stop' : 'ai_start', isset( $b['reason'] ) && is_string( $b['reason'] ) ? sanitize_text_field( $b['reason'] ) : '' );
		return rest_ensure_response( array( 'stop' => $this->who( Gate::stopped() ) ) );
	}

	/** Pause the queue, drafts and everything that runs by itself. */
	public function hold( \WP_REST_Request $r ) {
		$b  = (array) $r->get_json_params();
		$on = ! empty( $b['on'] );
		Gate::hold( $on, isset( $b['reason'] ) && is_string( $b['reason'] ) ? $b['reason'] : '' );
		Audit::log( $on ? 'ai_pause' : 'ai_resume' );
		return rest_ensure_response( array( 'hold' => $this->who( Gate::held() ) ) );
	}

	/** Take back what still waits. Work that was already sent cannot be taken back. */
	public function cancel( \WP_REST_Request $r ) {
		$b    = (array) $r->get_json_params();
		$what = isset( $b['what'] ) && is_string( $b['what'] ) ? $b['what'] : '';
		if ( 'suggestions' === $what ) {
			$n = Store::cancel_queued( __( 'Cancelled.', 'seo-suite' ) );
		} elseif ( 'drafts' === $what ) {
			$n = Jobs::cancel_queued();
		} elseif ( 'batch' === $what ) {
			$n = Batch::cancel();
			if ( is_wp_error( $n ) ) {
				return $n;
			}
			$n = 1;
		} else {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Choose what to cancel.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		Audit::log( 'ai_cancel', array( 'what' => $what, 'n' => $n ) );
		return rest_ensure_response( array( 'cancelled' => $n ) );
	}

	public function get_settings() {
		return rest_ensure_response(
			array(
				'settings' => Settings::form(),
				'keys'     => $this->key_status(),
			)
		);
	}

	public function save_settings( \WP_REST_Request $r ) {
		$body = (array) $r->get_json_params();
		if ( Settings::lacks_budget( $body ) ) {
			return new \WP_Error( 'seo_suite_ai_nobudget', __( 'Enter a budget per day or per month first. Without one, nothing may run by itself.', 'seo-suite' ), array( 'status' => 400 ) );
		}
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

	/** What a full scan, the queue, the waiting drafts or a number of pages would probably cost, from what past requests really used. */
	public function estimate( \WP_REST_Request $r ) {
		$what = (string) $r['what'];
		$n    = (int) $r['pages'];
		if ( 'queue' === $what ) {
			$c = Store::counts();
			$n = isset( $c['queued'] ) ? $c['queued'] : 0;
		} elseif ( 'drafts' === $what ) {
			$c = Jobs::counts();
			$n = isset( $c['queued'] ) ? (int) $c['queued'] : 0;
		} elseif ( 'pages' !== $what ) {
			$n = Queue::scan_size();
		}
		return rest_ensure_response( array_merge( Budget::estimate( max( 0, min( 100000, $n ) ), 'drafts' === $what ? 'content' : 'generate' ), array( 'month' => Budget::month(), 'limits' => Budget::limits() ) ) );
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
		Gate::hold( false );
		Queue::resume();
		Audit::log( 'ai_resume' );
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
		$what  = Urls::describe( Queue::type( $row ), $row['object_id'] );
		$items = isset( $row['payload']['items'] ) ? $row['payload']['items'] : array();
		return array(
			'id'         => $row['id'],
			'post_id'    => $row['object_id'],
			'object'     => Queue::type( $row ),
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
			'failed'  => array( 'failed', 'skipped', 'rejected', 'outdated', 'replaced', 'cancelled' ),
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
		if ( ! $row || ! in_array( $row['status'], array( 'failed', 'skipped', 'rejected', 'outdated', 'replaced', 'cancelled' ), true ) ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Proposal not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$type = Queue::type( $row );
		$term = 'term' === $type;
		if ( ! Urls::can_edit( $type, $row['object_id'] ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		// A new row keeps the history of the old one.
		$keep = array_intersect_key( $row['payload'], array( 'fields' => 1, 'keyword' => 1 ) );
		if ( 'image' === $type ) {
			$id = Image_Agent::enqueue( $row['object_id'], 'manual', array_intersect_key( $row['payload'], array( 'again' => 1 ) ) );
		} else {
			$id = $term ? Term_Agent::enqueue( $row['object_id'], $keep ) : Queue::enqueue( $row['object_id'], 'manual', $keep );
		}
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
			if ( 'image' === Queue::type( $row ) ) {
				continue; // Image texts are accepted one image at a time, by a person who looked at it.
			}
			$keys = array();
			foreach ( (array) ( isset( $row['payload']['items'] ) ? $row['payload']['items'] : array() ) as $i ) {
				if ( 'pending' === $i['status'] && empty( $i['claims'] ) && ! Applier::is_content_key( $i['key'] ) ) {
					$keys[] = $i['key'];
				}
			}
			if ( $keys && Urls::can_edit( Queue::type( $row ), $row['object_id'] ) ) {
				$res = Applier::apply( $row['id'], $keys );
				if ( ! is_wp_error( $res ) ) {
					$applied += $res['applied'];
				}
			}
		}
		return rest_ensure_response( array( 'applied' => $applied ) );
	}

	/* Image texts ------------------------------------------------------------- */

	/** People who work with the AI and may edit this image. */
	public function can_image( \WP_REST_Request $r ) {
		$who = current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::REVIEW ) || current_user_can( Capabilities::BULK );
		return $who && current_user_can( 'edit_post', (int) $r['id'] );
	}

	/** Everything the image screen needs: switches, the texts now, and the newest suggestion. */
	public function image_state( \WP_REST_Request $r ) {
		$id    = (int) $r['id'];
		$img   = Image_Agent::image( $id );
		$row   = $img ? Store::latest( $id, 'image' ) : null;
		$cache = $img ? Image_Agent::cached( $id ) : null;
		return rest_ensure_response(
			array(
				'on'         => Gate::on(),
				'feature'    => Image_Agent::on(),
				'image'      => null !== $img,
				'configured' => Settings::is_configured(),
				'vision'     => Image_Agent::vision(),
				'manage'     => current_user_can( Capabilities::MANAGE ),
				'review'     => $this->can_review(),
				'current'    => $img ? Image_Agent::current( $id ) : array(),
				'limits'     => Image_Agent::LIMITS,
				'proposal'   => $row ? $this->present( $row ) : null,
				'cache'      => $cache ? array( 'at' => (int) $cache['at'], 'model' => (string) $cache['model'] ) : null,
			)
		);
	}

	/** Ask for suggestions now. A kept answer for the same file is shown without a new request. */
	public function image_suggest( \WP_REST_Request $r ) {
		$b   = (array) $r->get_json_params();
		$res = Image_Agent::suggest( (int) $r['id'], ! empty( $b['again'] ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		Audit::log( 'image_suggest', array( 'again' => ! empty( $b['again'] ), 'cached' => $res['cached'] ), 'image', (int) $r['id'] );
		$state           = $this->image_state( $r )->get_data();
		$state['cached'] = (bool) $res['cached'];
		$state['nothing'] = 0 === (int) $res['id']; // The kept answer matches what is stored now.
		return rest_ensure_response( $state );
	}

	/** Queue many images for the worker (Media Library bulk action). */
	public function image_enqueue( \WP_REST_Request $r ) {
		$b   = (array) $r->get_json_params();
		$ids = isset( $b['ids'] ) && is_array( $b['ids'] ) ? array_slice( array_map( 'absint', $b['ids'] ), 0, 200 ) : array();
		return rest_ensure_response( Image_Agent::enqueue_many( $ids ) );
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
