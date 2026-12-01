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
		return Settings::get( 'batch_api' ) && Settings::get( 'enabled' ) && 'anthropic' === Settings::get( 'provider' ) && Secrets::has( 'anthropic' );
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
		$n     = self::MAX;
		$limit = (int) Settings::get( 'daily_limit' );
		if ( $limit > 0 ) {
			$n = min( $n, (int) floor( $limit * 0.8 ) - Store::usage_today(), (int) floor( $limit * Budget::SHARE['scan'] ) - Store::usage_today( 'scan' ) );
		}
		if ( (float) Settings::get( 'monthly_budget', 0 ) > 0 ) {
			$n = min( $n, 10 ); // The cost is only known afterwards.
		}
		return max( 0, $n );
	}

	/** @return int Pages sent. */
	public static function submit() {
		if ( ! self::on() || self::open() || Budget::refuse( 'generate' ) ) {
			return 0;
		}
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
			$requests[]                    = array( 'custom_id' => 'row-' . $row['id'], 'params' => $one->payload( $p['system'], $p['user'], $p['opts'] ) );
			$rows[ (string) $row['id'] ] = array( 'ctx' => $ctx, 'p' => self::slim( $p ) );
		}
		if ( ! $requests ) {
			return 0;
		}
		$body = $provider->post_json( self::URL, $provider->headers(), array( 'requests' => $requests ), array( 'retries' => 0 ) );
		$id   = ! is_wp_error( $body ) && isset( $body['id'] ) && preg_match( '/^[A-Za-z0-9_-]{4,80}$/', (string) $body['id'] ) ? $body['id'] : '';
		if ( '' === $id ) {
			foreach ( array_keys( $rows ) as $rid ) {
				Store::update( $rid, array( 'status' => 'queued' ) );
			}
			if ( is_wp_error( $body ) ) {
				$problem = Queue::service_problem( $body );
				Queue::pause( $problem ? $problem : array( 'reason' => 'outage', 'manual' => false ), $body );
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
				self::take( $id, $b['rows'][ $id ], $result, $provider );
				unset( $b['rows'][ $id ] );
				update_option( self::OPTION, $b, false ); // A crash must not pay or apply twice.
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

	private static function take( $id, array $saved, array $result, Provider_Anthropic $provider ) {
		$row = Store::get( $id );
		$ok  = isset( $result['type'], $result['message'] ) && 'succeeded' === $result['type'] && is_array( $result['message'] );
		if ( ! $ok ) {
			self::again( $row );
			return;
		}
		$model = isset( $result['message']['model'] ) ? (string) $result['message']['model'] : $provider->model();
		$res   = $provider->parse( $result['message'] );
		$info  = is_wp_error( $res ) ? (array) $res->get_error_data() : $res;
		$data  = is_wp_error( $res ) ? null : Client::parse_json( $res['text'] );
		Store::log( 'generate', $row ? $row['object_id'] : 0, 'anthropic', $model, isset( $info['tokens_in'] ) ? $info['tokens_in'] : 0, isset( $info['tokens_out'] ) ? $info['tokens_out'] : 0, null !== $data, is_wp_error( $res ) ? $res->get_error_message() : ( null === $data ? 'Invalid JSON in the AI answer.' : '' ), self::FACTOR );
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

	private static function release( array $b ) {
		foreach ( array_keys( $b['rows'] ) as $id ) {
			self::again( Store::get( $id ) );
		}
		delete_option( self::OPTION );
		return 'done';
	}
}
