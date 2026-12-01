<?php
/**
 * Runs when the plugin is deleted. Data is only removed if the user opted in
 * (Tools > Database & cleanup > "Delete all data when the plugin is deleted").
 *
 * @package SEO_Suite
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove data for the current site.
 */
function seo_suite_uninstall_site() {
	global $wpdb;

	$options = get_option( 'seo_suite_options', array() );
	if ( empty( $options['tools']['delete_data_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'indexables', 'indexable_hierarchy', 'primary_terms', 'links', 'prominent_words', 'redirects', '404_logs', 'expiring_store', 'ai_proposals', 'ai_log', 'indexnow' ) as $slug ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'seo_' . $slug . '`' );
	}

	require_once __DIR__ . '/includes/class-database-tables.php';
	foreach ( array_keys( \SEO_Suite\Database_Tables::all() ) as $slug ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'seo_' . $slug . '`' );
	}

	$llms   = trailingslashit( ABSPATH ) . 'llms.txt';
	$stored = (string) get_option( 'seo_suite_llms_static_hash', '' );
	if ( '' !== $stored && file_exists( $llms ) && md5_file( $llms ) === $stored ) {
		wp_delete_file( $llms );
	}

	// Post and term meta written by the plugin (all keys start with "_seo_").
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_seo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_seo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_seo_' ) . '%' ) );
	// phpcs:enable

	foreach ( array( 'seo_suite_options', 'seo_suite_version', 'seo_suite_db_version', 'seo_suite_first_activated_on', 'seo_suite_indexnow_key', 'seo_suite_flush_rewrite', 'seo_suite_llms_default_applied', 'seo_suite_llms_static_hash', 'seo_suite_ai', 'seo_suite_ai_secrets', 'seo_suite_ai_scan_cursor', 'seo_suite_ai_scan_done', 'seo_suite_ai_pause', 'seo_suite_gsc_state', 'seo_suite_index_seed', 'seo_suite_alert_mutes', 'seo_suite_google_events' ) as $option ) {
		delete_option( $option );
	}
	// Everything else the plugin stored under its own prefix.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'seo_suite_' ) . '%' ) ) as $option ) {
		delete_option( $option );
	}
	// Short-lived values, such as access tokens.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_seo_suite_' ) . '%' ) ) as $option ) {
		delete_transient( substr( $option, strlen( '_transient_' ) ) );
	}
	$ts = wp_next_scheduled( 'seo_suite_daily' );
	if ( $ts ) {
		wp_unschedule_event( $ts, 'seo_suite_daily' );
	}

	$admin = get_role( 'administrator' );
	if ( $admin ) {
		foreach ( array( 'seo_manage_options', 'seo_bulk_edit', 'seo_manage_redirects', 'seo_edit_advanced_meta', 'seo_review_content' ) as $cap ) {
			$admin->remove_cap( $cap );
		}
	}
	foreach ( array( 'seo_suite_ai_tick', 'seo_suite_indexnow', 'seo_suite_evidence', 'seo_suite_urgent_mail', 'seo_suite_crawl', 'seo_suite_crawl_now', 'seo_suite_content_run' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	remove_role( 'seo_manager' );
	remove_role( 'seo_editor' );
	remove_role( 'seo_reviewer' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
		switch_to_blog( $blog_id );
		seo_suite_uninstall_site();
		restore_current_blog();
	}
} else {
	seo_suite_uninstall_site();
}
