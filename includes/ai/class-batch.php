<?php
/**
 * Background pages through the Anthropic batch service: half the price, an answer within a day instead of at once.
 * One batch is open at a time.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Batch {

	const OPTION = 'seo_suite_ai_batch';
	const URL    = 'https://api.anthropic.com/v1/messages/batches';
	const FACTOR = 0.5;
	const MAX    = 50;
	const MODES  = array( 'scan', 'bulk' );

	public static function on() {
		return Settings::get( 'batch_api' ) && Settings::automatic() && 'anthropic' === Settings::get( 'provider' ) && Secrets::has( 'anthropic' );
	}

	/** @return array|null id, created, polled, rows (row id => context). */
	public static function open() {
		$b = get_option( self::OPTION, null );
		return is_array( $b ) && ! empty( $b['id'] ) && isset( $b['rows'] ) && is_array( $b['rows'] ) ? $b : null;
	}

	/** Rows of the open batch must not look like those of a crashed worker. Asks for results at most every 2 minutes. */
	public static function keep() {
		$b = self::open();
		if ( ! $b ) {
			return;
		}
		if ( time() - (int) $b['polled'] >= 2 * MINUTE_IN_SECONDS ) {
			self::poll();
			$b = self::open();
		}
		foreach ( $b ? array_keys( $b['rows'] ) : array() as $id ) {
			Store::touch( $id );
		}
	}

	/** How many pages may be sent now. */
	public static function room() {
		$limit = Budget::daily_limit();
		return max( 0, min( self::MAX, (int) floor( $limit * Budget::WARN ) - Store::usage_today(), (int) floor( $limit * Budget::SHARE['scan'] ) - Store::usage_today( 'scan' ) ) );
	}

	/** @return int Pages sent. */
	public static function submit() {
		if ( ! self::on() || self::open() || Queue::paused() || Budget::refuse( 'generate' ) ) {
			return 0;
		}
		if ( is_wp_error( Gate::acquire( 'batch' ) ) ) {
			return 0;
		}
		try {
			return self::send();
		} finally {
			Gate::release();
		}
	}

	private static function send() {
		$room = self::room();
		if ( $room < 1 ) {
			return 0;
		}
		$provider = Client::provider();
		if ( is_wp_error( $provider ) || ! $provider instanceof Provider_Anthropic ) {
			return 0;
		}
		$requests = array();
		$rows     = array();
		foreach ( Store::for_batch( $room ) as $row ) {
			$ctx = Queue::ready( $row );
			if ( ! is_array( $ctx ) ) {
				continue; // Not eligible, or another process has it.
			}
			$p = Optimizer::prepare( $row['object_id'], $ctx['args'] );
			if ( is_wp_error( $p ) || isset( $p['result'] ) ) {
				Queue::finish( $row, $ctx, is_wp_error( $p ) ? $p : $p['result'] );
				continue;
			}
			$model                         = Client::tier_model( $p['opts'] );
			$one                           = '' !== $model ? Client::provider( 'anthropic', $model ) : $provider;
			$params                        = $one->payload( $p['system'], $p['user'], $p['opts'] );
			$bill                          = Budget::reserve( $one, $params, $p['opts'], self::FACTOR, array( 'kind' => 'generate', 'object' => $row['object_id'], 'task' => 'row-' . $row['id'] ) );
			if ( is_wp_error( $bill ) ) {
				Queue::finish( $row, $ctx, $bill );
				if ( Gate::waits( $bill ) ) {
					break; // No room for more pages now.
				}
				continue;
			}
			$requests[]                  = array( 'custom_id' => 'row-' . $row['id'], 'params' => $params );
			$rows[ (string) $row['id'] ] = array( 'ctx' => $ctx, 'p' => self::slim( $p ), 'bill' => $bill );
		}
		if ( ! $requests ) {
			return 0;
		}
		$body = $provider->post_json( self::URL, $provider->headers(), array( 'requests' => $requests ), array( 'retries' => 0, 'booked' => true ) );
		$id   = ! is_wp_error( $body ) && isset( $body['id'] ) && preg_match( '/^[A-Za-z0-9_-]{4,80}$/', (string) $body['id'] ) ? $body['id'] : '';
		if ( '' === $id ) {
			$unsure = ! is_wp_error( $body ) || Gate::unsure( $body ); // Accepted perhaps, but under a number we don't know.
			foreach ( $rows as $rid => $saved ) {
				if ( $unsure ) {
					Queue::lose( $rid );
				} else {
					Budget::settle( $saved['bill'], 'free', array( 'error' => $body->get_error_message() ) );
					Store::update( $rid, array( 'status' => 'queued' ) );
				}
			}
			$error = is_wp_error( $body ) ? $body : new \WP_Error( 'seo_suite_ai_http', __( 'The AI service did not answer.', 'seo-suite' ) );
			if ( ! Gate::waits( $error ) ) {
				$problem = Queue::service_problem( $error );
				Queue::pause( $problem ? $problem : array( 'reason' => 'outage', 'manual' => false ), $error );
			}
			return 0;
		}
		update_option( self::OPTION, array( 'id' => $id, 'created' => time(), 'polled' => time(), 'rows' => $rows ), false );
		return count( $rows );
	}

	/** What is needed later to read the answer. */
	private static function slim( array $p ) {
		if ( ! in_array( 'product_desc', $p['want'], true ) ) {
			unset( $p['before']['post:post_content'] );
		}
		return array_intersect_key( $p, array_flip( array( 'want', 'images', 'vision', 'before', 'args', 'queries' ) ) );
	}

	/** Ask the service to stop. Pages it has finished by then are still delivered and charged. @return true|\WP_Error */
	public static function cancel() {
		$b = self::open();
		if ( ! $b ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'No batch is open.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$provider = Client::provider( 'anthropic' );
		$res      = is_wp_error( $provider ) ? $provider : $provider->post_free( self::URL . '/' . rawurlencode( $b['id'] ) . '/cancel', $provider->headers() );
		if ( ! is_wp_error( $res ) ) {
			$b['cancel'] = time();
			update_option( self::OPTION, $b, false );
		}
		return $res;
	}

	/** @return string none|waiting|done */
	public static function poll() {
		$b = self::open();
		if ( ! $b ) {
			return 'none';
		}
		$b['polled'] = time();
		update_option( self::OPTION, $b, false );
		$provider = Client::provider( 'anthropic' );
		$late     = time() - (int) $b['created'] > 26 * HOUR_IN_SECONDS;
		if ( is_wp_error( $provider ) ) {
			return $late ? self::release( $b ) : 'waiting';
		}
		$s = $provider->get_json( self::URL . '/' . rawurlencode( $b['id'] ), $provider->headers() );
		if ( is_wp_error( $s ) ) {
			$info = (array) $s->get_error_data();
			return $late || ( isset( $info['http_code'] ) && 404 === $info['http_code'] ) ? self::release( $b ) : 'waiting';
		}
		if ( ! isset( $s['processing_status'] ) || 'ended' !== $s['processing_status'] ) {
			return $late ? self::release( $b ) : 'waiting';
		}
		$url = isset( $s['results_url'] ) ? (string) $s['results_url'] : '';
		if ( 0 !== strpos( $url, 'https://api.anthropic.com/' ) ) { // The key goes nowhere else.
			return self::release( $b );
		}
		$text = $provider->get_text( $url, $provider->headers() );
		if ( is_wp_error( $text ) ) {
			return $late ? self::release( $b ) : 'waiting';
		}
		$mode         = Budget::$mode;
		Budget::$mode = 'scan';
		foreach ( self::parse( $text ) as $id => $result ) {
			if ( isset( $b['rows'][ $id ] ) ) {
				$saved = $b['rows'][ $id ];
				unset( $b['rows'][ $id ] );
				update_option( self::OPTION, $b, false ); // A crash must not pay or apply twice.
				self::take( $id, $saved, $result, $provider, ! empty( $b['cancel'] ) );
			}
		}
		Budget::$mode = $mode;
		self::release( $b );
		return 'done';
	}

	/** @return array<string,array> row id => result */
	public static function parse( $jsonl ) {
		$out = array();
		foreach ( preg_split( '/\r?\n/', (string) $jsonl ) as $line ) {
			$d = json_decode( $line, true );
			if ( is_array( $d ) && isset( $d['custom_id'], $d['result'] ) && is_array( $d['result'] ) && preg_match( '/^row-(\d+)$/', (string) $d['custom_id'], $m ) ) {
				$out[ $m[1] ] = $d['result'];
			}
		}
		return $out;
	}

	private static function take( $id, array $saved, array $result, Provider_Anthropic $provider, $cancelled = false ) {
		$row  = Store::get( $id );
		$bill = isset( $saved['bill'] ) ? (int) $saved['bill'] : 0;
		$ok   = isset( $result['type'], $result['message'] ) && 'succeeded' === $result['type'] && is_array( $result['message'] );
		if ( ! $ok ) { // Errored, expired and cancelled requests are not charged.
			Budget::settle( $bill, 'free', array( 'error' => isset( $result['type'] ) ? sanitize_key( $result['type'] ) : '' ) );
			if ( $cancelled && $row && 'running' === $row['status'] ) {
				Store::update( $id, array( 'status' => 'cancelled', 'note' => __( 'Cancelled.', 'seo-suite' ) ) );
			} else {
				self::again( $row );
			}
			return;
		}
		$model = isset( $result['message']['model'] ) ? (string) $result['message']['model'] : $provider->model();
		$res   = $provider->parse( $result['message'] );
		$info  = is_wp_error( $res ) ? (array) $res->get_error_data() : $res;
		$data  = is_wp_error( $res ) ? null : Client::parse_json( $res['text'] );
		$in    = isset( $info['tokens_in'] ) ? (int) $info['tokens_in'] : 0;
		$out   = isset( $info['tokens_out'] ) ? (int) $info['tokens_out'] : 0;
		if ( ! $bill ) { // Sent before 1.2.
			$bill = Store::open_log( array( 'kind' => 'generate', 'object' => $row ? $row['object_id'] : 0, 'task' => 'row-' . $id ), 'anthropic', $model, null );
		}
		Budget::settle( $bill, $in + $out > 0 ? 'done' : 'unsure', array( 'tokens_in' => $in, 'tokens_out' => $out, 'ok' => null !== $data, 'error' => is_wp_error( $res ) ? $res->get_error_message() : ( null === $data ? 'Invalid JSON in the AI answer.' : '' ), 'model' => $model, 'provider' => 'anthropic', 'factor' => self::FACTOR ) );
		if ( ! $row || 'running' !== $row['status'] ) {
			return; // Cancelled meanwhile.
		}
		if ( null === $data ) {
			self::again( $row );
			return;
		}
		$post = get_post( $row['object_id'] );
		if ( ! $post ) {
			Store::update( $id, array( 'status' => 'skipped', 'note' => __( 'Content not found.', 'seo-suite' ) ) );
			return;
		}
		$res['data']     = $data;
		$res['provider'] = 'anthropic';
		$res['model']    = $model;
		Budget::$mode    = $row['run_mode'];
		$out             = Optimizer::finish( array_merge( $saved['p'], array( 'post' => $post ) ), $res );
		if ( is_array( $out ) ) {
			$out['factor'] = self::FACTOR;
		}
		Queue::finish( $row, $saved['ctx'], $out );
		Budget::$mode = 'scan';
	}

	/** Ask in the normal way next time. */
	private static function again( $row ) {
		if ( $row && 'running' === $row['status'] ) {
			Store::update( $row['id'], array( 'status' => 'queued', 'payload' => array_merge( $row['payload'], array( 'nobatch' => 1 ) ) ) );
		}
	}

	/** Pages without a result: nobody knows whether they were charged, so they are not sent again by themselves. */
	private static function release( array $b ) {
		foreach ( array_keys( $b['rows'] ) as $id ) {
			$row = Store::get( $id );
			if ( $row && 'running' === $row['status'] ) {
				Queue::lose( $id );
			} else {
				Store::give_up( 'row-' . $id );
			}
		}
		delete_option( self::OPTION );
		return 'done';
	}
}
