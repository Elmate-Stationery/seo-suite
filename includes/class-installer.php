<?php
/**
 * Activation, upgrade and multisite handling.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public static function register_hooks() {
		// New site created on a network where the plugin is network-active.
		add_action( 'wp_initialize_site', array( __CLASS__, 'on_new_site' ), 200 );
	}

	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
				switch_to_blog( $blog_id );
				self::install_site();
				restore_current_blog();
			}
			return;
		}
		self::install_site();
	}

	public static function deactivate() {
		// Data is kept on deactivation. Cleanup happens in uninstall.php (opt-in).
		Indexables\Sync::unschedule();
		flush_rewrite_rules( false );
		do_action( 'seo_suite_deactivated' );
	}

	public static function on_new_site( $new_site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( SEO_SUITE_BASENAME ) ) {
			return;
		}
		switch_to_blog( (int) $new_site->blog_id );
		self::install_site();
		restore_current_blog();
	}

	public static function install_site() {
		Database::create_tables();
		Capabilities::register();
		Options::ensure();

		// 0.6.5: llms.txt is on by default. Switch it on once for sites installed before this version.
		$previous = get_option( 'seo_suite_version' );
		if ( $previous && version_compare( (string) $previous, '0.6.5', '<' ) && ! get_option( 'seo_suite_llms_default_applied' ) ) {
			$saved = get_option( Options::KEY, array() );
			if ( is_array( $saved ) && isset( $saved['site_features'] ) ) {
				$saved['site_features']['enable_llms_txt'] = true;
				update_option( Options::KEY, $saved, true );
				Options::ensure();
			}
			update_option( 'seo_suite_llms_default_applied', 1, false );
		}

		// 0.8.2: page text is never applied without approval, so "Auto-apply everything" became "Auto-apply SEO fields".
		$ai = get_option( 'seo_suite_ai' );
		if ( is_array( $ai ) && isset( $ai['mode'] ) && 'auto_all' === $ai['mode'] ) {
			$ai['mode'] = 'auto_meta';
			update_option( 'seo_suite_ai', $ai, false );
		}
		// 0.8.2: drafts and trashed pages no longer count as incoming links.
		if ( $previous && version_compare( (string) $previous, '0.8.2', '<' ) ) {
			Indexables\Link_Tracker::refresh_all();
		}

		// 0.11.0: links keep their text, place and state, and categories count as sources. Read them again in the background.
		if ( $previous && version_compare( (string) $previous, '0.11.0', '<' ) ) {
			Indexables\Link_Check::restart();
		}

		// 1.0.2: text of pages with a password and pages hidden from search must leave stored files at once.
		if ( $previous && version_compare( (string) $previous, '1.0.2', '<' ) ) {
			Technical\Llms_Txt::invalidate();
			Technical\Sitemaps::invalidate();
		}

		update_option( 'seo_suite_version', SEO_SUITE_VERSION, false );
		update_option( 'seo_suite_flush_rewrite', 1, false );
		if ( false === get_option( 'seo_suite_first_activated_on', false ) ) {
			update_option( 'seo_suite_first_activated_on', time(), false );
		}
	}

	public static function maybe_upgrade() {
		$needs = get_option( 'seo_suite_version' ) !== SEO_SUITE_VERSION
			|| get_option( 'seo_suite_db_version' ) !== Database::VERSION;
		if ( $needs ) {
			self::install_site();
		}
	}
}
