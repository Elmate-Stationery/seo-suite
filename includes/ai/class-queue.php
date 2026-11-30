<?php
/**
 * Background automation: queue worker, site scan, publish hook, bulk action.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Indexables\Sync;

defined( 'ABSPATH' ) || exit;

final class Queue {

	const CRON     = 'seo_suite_ai_tick';
	const SCHEDULE = 'seo_suite_ai_5min';
	const LOCK     = 'seo_suite_ai_lock';

	public function register() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ) );
		add_action( 'seo_suite_ai_settings_updated', array( $this, 'maybe_schedule' ) );
		add_action( self::CRON, array( $this, 'tick' ) );
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 20, 3 );
		add_action( Sync::CRON, array( 'SEO_Suite\AI\Store', 'purge' ) );
		add_action( 'seo_suite_deactivated', array( __CLASS__, 'unschedule' ) );
	}

	public function schedules( $schedules ) {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (SEO Suite AI Agent)', 'seo-suite' ),
		);
		return $schedules;
	}

	public function maybe_schedule() {
		$on = Settings::get( 'enabled' ) && Settings::is_configured();
		if ( $on && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 60, self::SCHEDULE, self::CRON );
		} elseif ( ! $on ) {
			self::unschedule();
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/* Queue --------------------------------------------------------------- */

	/** Add a page to the queue. Returns the proposal ID or 0. */
	public static function enqueue( $post_id, $run_mode = 'bulk', array $payload = array() ) {
		$post_id = (int) $post_id;
		if ( ! Optimizer::allowed( $post_id, in_array( $run_mode, array( 'manual', 'insight' ), true ) ) ) {
			return 0;
		}
		$open = Store::open_id( $post_id );
		if ( $open ) {
			return $open;
		}
		return Store::insert( $post_id, 'queued', $run_mode, $payload );
	}

	public function on_transition( $new, $old, $post ) {
		if ( Applier::$busy || 'publish' !== $new || 'publish' === $old ) {
			return;
		}
		if ( ! Settings::get( 'enabled' ) || ! Settings::get( 'auto_on_publish' ) || ! Settings::is_configured() ) {
			return;
		}
		self::enqueue( $post->ID, 'publish' );
	}

	/* Worker -------------------------------------------------------------- */

	public function tick() {
		if ( ! Settings::get( 'enabled' ) || ! Settings::is_configured() || get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );
		try {
			$result = self::process( (int) Settings::get( 'batch_size' ) );
			if ( 0 === $result['remaining'] && ! $result['limit'] && Settings::get( 'auto_scan' ) ) {
				$done = (int) get_option( 'seo_suite_ai_scan_done', 0 );
				if ( 0 === $done || time() - $done > WEEK_IN_SECONDS ) {
					self::scan_chunk();
				}
			}
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Work through up to $limit queued pages.
	 *
	 * @return array{done:int,failed:int,remaining:int,limit:bool,error:string}
	 */
	public static function process( $limit ) {
		$out = array( 'done' => 0, 'failed' => 0, 'remaining' => 0, 'limit' => false, 'error' => '' );
		foreach ( Store::next_queued( max( 1, (int) $limit ) ) as $row ) {
			$res = self::run_row( $row );
			if ( 'limit' === $res ) {
				$out['limit'] = true;
				$out['error'] = __( 'Daily AI request limit reached.', 'seo-suite' );
				break;
			}
			if ( 'failed' === $res ) {
				$out['failed']++;
			} else {
				$out['done']++;
			}
		}
		$counts          = Store::counts();
		$out['remaining'] = ( isset( $counts['queued'] ) ? $counts['queued'] : 0 ) + ( isset( $counts['running'] ) ? $counts['running'] : 0 );
		return $out;
	}

	/** @return string ok|failed|skipped|limit */
	private static function run_row( array $row ) {
		$id      = $row['id'];
		$post_id = $row['object_id'];
		$manual  = in_array( $row['run_mode'], array( 'manual', 'insight', 'mcp' ), true );

		if ( ! Optimizer::allowed( $post_id, $manual ) ) {
			Store::update( $id, array( 'status' => 'skipped', 'note' => __( 'This content is not eligible (status, type, password or noindex).', 'seo-suite' ) ) );
			return 'skipped';
		}
		Store::update( $id, array( 'status' => 'running' ) );

		$args = array( 'all' => $manual );
		if ( ! empty( $row['payload']['fields'] ) ) {
			unset( $args['all'] );
			$args['fields'] = (array) $row['payload']['fields'];
		}
		if ( ! empty( $row['payload']['keyword'] ) ) {
			$args['keyword'] = (string) $row['payload']['keyword'];
		}
		$res = Optimizer::generate( $post_id, $args );
		if ( is_wp_error( $res ) ) {
			if ( 'seo_suite_ai_limit' === $res->get_error_code() ) {
				Store::update( $id, array( 'status' => 'queued' ) );
				return 'limit';
			}
			Store::update( $id, array( 'status' => 'failed', 'note' => $res->get_error_message() ) );
			return 'failed';
		}
		if ( ! $res['changes'] ) {
			Store::update( $id, array( 'status' => 'skipped', 'note' => __( 'Nothing to improve.', 'seo-suite' ), 'provider' => $res['provider'], 'model' => $res['model'], 'tokens_in' => $res['tokens_in'], 'tokens_out' => $res['tokens_out'] ) );
			return 'skipped';
		}

		Store::update(
			$id,
			array(
				'status'     => 'pending',
				'payload'    => array_merge(
					$row['payload'],
					array(
						'items'     => $res['changes'],
						'rationale' => $res['rationale'],
					)
				),
				'provider'   => $res['provider'],
				'model'      => $res['model'],
				'tokens_in'  => $res['tokens_in'],
				'tokens_out' => $res['tokens_out'],
				'note'       => '',
			)
		);

		$mode = (string) Settings::get( 'mode' );
		if ( 'review' !== $mode ) {
			$keys = array();
			foreach ( $res['changes'] as $c ) {
				if ( 'auto_all' === $mode || ! Applier::is_content_key( $c['key'] ) ) {
					$keys[] = $c['key'];
				}
			}
			if ( $keys ) {
				Applier::apply( $id, $keys, array(), false, true );
			}
		}
		return 'ok';
	}

	/* Scan ---------------------------------------------------------------- */

	/**
	 * Look at the next 50 published pages and queue the ones that need work.
	 *
	 * @param bool $reset Start again from the first page.
	 * @return array{scanned:int,queued:int,done:bool}
	 */
	public static function scan_chunk( $reset = false ) {
		global $wpdb;
		if ( $reset ) {
			update_option( 'seo_suite_ai_scan_cursor', 0, false );
		}
		$cursor = (int) get_option( 'seo_suite_ai_scan_cursor', 0 );
		$types  = Settings::post_types();
		if ( ! $types ) {
			return array( 'scanned' => 0, 'queued' => 0, 'done' => true );
		}
		$ph = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_password = '' AND post_type IN ({$ph}) ORDER BY ID ASC LIMIT 50", array_merge( array( $cursor ), $types ) ) );

		$queued = 0;
		foreach ( (array) $ids as $post_id ) {
			$post_id = (int) $post_id;
			$cursor  = $post_id;
			if ( ! Optimizer::allowed( $post_id ) || Store::open_id( $post_id ) || Store::recent_exists( $post_id, 30 ) ) {
				continue;
			}
			if ( Optimizer::needs( $post_id ) && Store::insert( $post_id, 'queued', 'scan' ) ) {
				$queued++;
			}
		}
		update_option( 'seo_suite_ai_scan_cursor', $cursor, false );
		$done = count( (array) $ids ) < 50;
		if ( $done ) {
			update_option( 'seo_suite_ai_scan_cursor', 0, false );
			update_option( 'seo_suite_ai_scan_done', time(), false );
		}
		return array( 'scanned' => count( (array) $ids ), 'queued' => $queued, 'done' => $done );
	}
}
