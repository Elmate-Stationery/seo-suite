<?php
/**
 * Keeps indexables in step with content changes and runs maintenance cron.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Indexables;

use SEO_Suite\Expiring_Store;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Sync {

	const CRON = 'seo_suite_daily';

	public function register() {
		add_action( 'save_post', array( $this, 'on_save_post' ), 99, 2 );
		add_action( 'deleted_post', array( $this, 'on_delete_post' ) );
		// saved_term runs after created_{taxonomy}/edited_{taxonomy}, where the SEO fields are stored.
		add_action( 'saved_term', array( $this, 'on_term_saved' ), 99, 3 );
		add_action( 'delete_term', array( $this, 'on_term_deleted' ), 10, 3 );
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( self::CRON, array( $this, 'daily' ) );
	}

	public function on_save_post( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		Builder::build_post( $post_id );
		do_action( 'seo_suite_content_changed', $post_id );
	}

	public function on_delete_post( $post_id ) {
		Repository::delete( 'post', $post_id );
		Link_Tracker::remove_post( $post_id );
		do_action( 'seo_suite_content_changed', $post_id );
	}

	public function on_term_saved( $term_id, $tt_id, $taxonomy ) {
		Builder::build_term( $term_id, $taxonomy );
		do_action( 'seo_suite_content_changed', 0 );
	}

	public function on_term_deleted( $term_id, $tt_id, $taxonomy ) {
		Repository::delete( 'term', $term_id );
		Link_Tracker::remove( 'term', $term_id );
		do_action( 'seo_suite_content_changed', 0 );
	}

	public function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public function daily() {
		global $wpdb;
		Expiring_Store::purge_expired();

		$days = (int) Options::get( 'redirects', 'log_retention_days', 30 );
		$t    = \SEO_Suite\Database::table( '404_logs' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE last_seen_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}

	public static function unschedule() {
		$ts = wp_next_scheduled( self::CRON );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON );
		}
	}
}
