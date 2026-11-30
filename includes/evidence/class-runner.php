<?php
/**
 * Hourly background work for evidence: import, index checks, measurements, waiting pages, alerts. Uses no AI.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Gsc;
use SEO_Suite\AI\Queue;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Store;
use SEO_Suite\Indexables\Sync;

defined( 'ABSPATH' ) || exit;

final class Runner {

	const CRON = 'seo_suite_evidence';
	const LOCK = 'seo_suite_evidence_lock';

	public function register() {
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( self::CRON, array( __CLASS__, 'run' ) );
		add_action( 'seo_suite_urgent_mail', array( 'SEO_Suite\Evidence\Alerts', 'urgent_mail' ) );
		add_action( Sync::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'seo_suite_deactivated', array( __CLASS__, 'unschedule' ) );
		add_action( 'seo_suite_ai_settings_updated', array( $this, 'on_settings' ), 10, 2 );
		add_action( 'seo_suite_ai_applied', array( $this, 'on_apply' ), 20, 4 );
		add_action( 'seo_suite_ai_reverted', array( $this, 'on_revert' ), 20, 3 );
	}

	public function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( 'seo_suite_urgent_mail' );
	}

	public function on_settings( $new, $old = array() ) {
		$diff = array();
		foreach ( (array) $new as $k => $v ) {
			if ( ! array_key_exists( $k, (array) $old ) || $old[ $k ] !== $v ) {
				$diff[ $k ] = is_scalar( $v ) ? mb_substr( (string) $v, 0, 80 ) : $v;
			}
		}
		if ( $diff ) {
			Audit::log( 'settings', $diff );
		}
	}

	public function on_apply( $type, $id, $items, $o ) {
		Audit::log( empty( $o['auto'] ) ? 'apply' : 'auto_apply', array( 'proposal' => $o['proposal'], 'fields' => array_column( $items, 'key' ), 'override' => $o['override'] ), $type, $id );
	}

	public function on_revert( $type, $id, $proposal ) {
		Audit::log( 'revert', array( 'proposal' => $proposal ), $type, $id );
	}

	public static function run() {
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 30 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		try {
			if ( Gsc::configured() ) {
				Stats::import( 8 );
				Index_Status::seed();
				Index_Status::run( 40, 90 );
				Results::run();
			}
			self::release();
			Store::retry_due();
			do_action( 'seo_suite_evidence_hourly' );
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/** Pages whose waiting time is over are looked at once, with all their reasons together. */
	private static function release() {
		if ( ! Settings::get( 'enabled' ) ) {
			return;
		}
		foreach ( Stability::due() as $s ) {
			Stability::clear_due( $s['object_type'], $s['object_id'] );
			if ( 'post' === $s['object_type'] ) {
				Queue::enqueue( (int) $s['object_id'], 'scan', array( 'reasons' => (array) json_decode( (string) $s['bundle'], true ) ) );
			}
		}
	}

	public static function daily() {
		if ( Gsc::configured() ) {
			Google_Events::refresh();
			Stability::refresh_protection();
			$s = Stats::state();
			if ( '' !== $s['error'] && '' !== $s['newest'] && $s['newest'] < Stats::shift( Stats::final_day(), -4 ) ) {
				Alerts::add( 'gsc', 'import', 2, __( 'Search Console data has not arrived for several days', 'seo-suite' ), array( 'error' => $s['error'] ) );
			}
		}
		Stats::purge();
		Index_Status::purge();
		Stability::purge();
		Audit::purge();
		Alerts::purge();
		do_action( 'seo_suite_evidence_daily' );
		Alerts::digest();
	}
}
