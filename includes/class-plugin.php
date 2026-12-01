<?php
/**
 * Main plugin orchestrator.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	/** @var bool */
	private $booted = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ) );
		// Priority 1 on init: translations used while creating roles are safe by then.
		add_action( 'init', array( 'SEO_Suite\Installer', 'maybe_upgrade' ), 1 );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 999 );

		Installer::register_hooks();

		$modules = array(
			new Rest\Settings_Controller(),
			new Rest\Editor_Controller(),
			new Rest\Redirects_Controller(),
			new Rest\Bulk_Controller(),
			new Rest\Tools_Controller(),
			new Rest\AI_Controller(),
			new Rest\AI_Insights_Controller(),
			new AI\Mcp(),
			new AI\Agent(),
			new Evidence\Runner(),
			new Evidence\Index_Status(),
			new Evidence\Stability(),
			new Evidence\Changes(),
			new Evidence\Validator(),
			new Evidence\Diagnosis(),
			new Rest\Evidence_Controller(),
			new Competitors\Crawler(),
			new Rest\Competitors_Controller(),
			new Content\Inventory(),
			new Content\Term_Watch(),
			new Content\Jobs(),
			new Content\Preview(),
			new Rest\Content_Controller(),
			new Content\Links(),
			new Rest\Links_Controller(),
			new Rest\Strategy_Controller(),
			new Competitors\Analyst(),
			new Content\Keyword_Data(),
			new Evidence\Report(),
			new Evidence\Clicks(),
			new Evidence\Analytics(),
			new AI\Learning(),
			new AI\Visibility(),
			new Rest\Assistant_Controller(),
			new Indexables\Sync(),
			new Indexables\Link_Check(),
			new Redirects\Manager(),
			new Frontend\Head(),
			new Frontend\Redirects_Misc(),
			new Frontend\Rss(),
			new Technical\Crawl_Cleanup(),
			new Technical\Robots_Txt(),
			new Technical\Sitemaps(),
			new Technical\Llms_Txt(),
			new Technical\Change_Tracker(),
			new Technical\Index_Now(),
			new Technical\Headless(),
			new Blocks\Blocks(),
			new Integrations\Woocommerce(),
			new Integrations\Wpml(),
			new Integrations\Extra_Content(),
			new Admin\Admin_Bar(),
		);
		foreach ( $modules as $module ) {
			$module->register();
		}

		if ( is_admin() ) {
			( new Admin\Menu() )->register();
			( new Admin\Assets() )->register();
			( new Admin\Dashboard_Widget() )->register();
			( new Admin\Network_Admin() )->register();
			( new Editor\User_Fields() )->register();

			// These need every post type and taxonomy to be registered first.
			add_action(
				'init',
				static function () {
					( new Editor\Metabox() )->register();
					( new Editor\Term_Fields() )->register();
					( new Editor\List_Columns() )->register();
				},
				99
			);
		}

		/**
		 * Fires once the plugin has finished booting. Extensions hook in here.
		 */
		do_action( 'seo_suite_loaded' );
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'seo-suite', false, dirname( SEO_SUITE_BASENAME ) . '/languages' );
	}

	/** Rewrite rules (sitemaps, llms.txt, IndexNow key) need a flush after install or upgrade. */
	public function maybe_flush_rewrites() {
		if ( get_option( 'seo_suite_flush_rewrite' ) ) {
			delete_option( 'seo_suite_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}
}
