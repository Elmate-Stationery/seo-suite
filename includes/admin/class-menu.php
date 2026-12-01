<?php
/**
 * Admin menu and page routing.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

use SEO_Suite\Capabilities;
use SEO_Suite\Database;
use SEO_Suite\Options;
use SEO_Suite\Settings_Schema;

defined( 'ABSPATH' ) || exit;

final class Menu {

	const SLUG = 'seo-suite';

	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menus' ) );
		add_filter( 'plugin_action_links_' . SEO_SUITE_BASENAME, array( $this, 'action_links' ) );
	}

	/** Page registry: key => slug, title, capability. */
	public static function pages() {
		return array(
			'general'      => array( self::SLUG, __( 'General', 'seo-suite' ), Capabilities::MANAGE ),
			'settings'     => array( self::SLUG . '-settings', __( 'Settings', 'seo-suite' ), Capabilities::MANAGE ),
			'integrations' => array( self::SLUG . '-integrations', __( 'Integrations', 'seo-suite' ), Capabilities::MANAGE ),
			'tools'        => array( self::SLUG . '-tools', __( 'Tools', 'seo-suite' ), Capabilities::MANAGE ),
			'redirects'    => array( self::SLUG . '-redirects', __( 'Redirects', 'seo-suite' ), Capabilities::REDIRECTS ),
			'bulk-editor'  => array( self::SLUG . '-bulk-editor', __( 'Bulk editor', 'seo-suite' ), Capabilities::BULK ),
			'ai-agent'     => array( self::SLUG . '-ai-agent', __( 'AI Agent', 'seo-suite' ), current_user_can( Capabilities::MANAGE ) ? Capabilities::MANAGE : Capabilities::REVIEW ),
			'support'      => array( self::SLUG . '-support', __( 'Support', 'seo-suite' ), Capabilities::MANAGE ),
			'help'         => array( self::SLUG . '-help', __( 'Help', 'seo-suite' ), self::any_cap() ),
		);
	}

	/** For screens every user of SEO Suite may open: the first of its capabilities this user has. */
	private static function any_cap() {
		foreach ( array( Capabilities::MANAGE, Capabilities::BULK, Capabilities::REDIRECTS, Capabilities::REVIEW ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return $cap;
			}
		}
		return Capabilities::MANAGE;
	}

	public static function url( $page = 'general', array $args = array() ) {
		$pages = self::pages();
		$slug  = isset( $pages[ $page ] ) ? $pages[ $page ][0] : self::SLUG;
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	public function add_menus() {
		$badge = Alerts::badge_count();
		$label = 'SEO' . ( $badge ? ' <span class="update-plugins count-' . (int) $badge . '"><span class="plugin-count">' . (int) $badge . '</span></span>' : '' );

		add_menu_page(
			__( 'SEO Suite', 'seo-suite' ),
			$label,
			self::any_cap(),
			self::SLUG,
			array( $this, 'render_general' ),
			self::icon(),
			99
		);

		foreach ( self::pages() as $key => $page ) {
			add_submenu_page(
				self::SLUG,
				$page[1] . ' - ' . __( 'SEO Suite', 'seo-suite' ),
				$page[1],
				$page[2],
				$page[0],
				'general' === $key ? array( $this, 'render_general' ) : array( $this, 'render_' . str_replace( '-', '_', $key ) )
			);
		}
	}

	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'seo-suite' ) . '</a>',
			'<a href="' . esc_url( Help::url() ) . '">' . esc_html__( 'Help', 'seo-suite' ) . '</a>'
		);
		return $links;
	}

	private static function icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" fill-rule="evenodd" d="M8.5 1a7.5 7.5 0 1 0 4.6 13.4l4.5 4.5 1.4-1.4-4.5-4.5A7.5 7.5 0 0 0 8.5 1zm0 2.2a5.3 5.3 0 1 1 0 10.6 5.3 5.3 0 0 1 0-10.6z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/** Current value of a whitelisted query arg. */
	private static function arg( $name, array $allowed, $default ) {
		// phpcs:ignore WordPress.Security.NonceVerification
		$value = isset( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/* ---------------------------------------------------------------- pages */

	public function render_general() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			// Users with only a narrower SEO capability land on their own tool.
			if ( current_user_can( Capabilities::BULK ) ) {
				$this->render_bulk_editor();
			} elseif ( current_user_can( Capabilities::REDIRECTS ) ) {
				$this->render_redirects();
			} else {
				$this->render_ai_agent();
			}
			return;
		}

		$tab    = self::arg( 'tab', array( 'dashboard', 'alerts', 'wizard' ), 'dashboard' );
		$alerts = Alerts::get();
		View::render(
			'general',
			array(
				'tab'      => $tab,
				'alerts'   => $alerts,
				'counts'   => Alerts::counts( $alerts ),
				'tables'   => Database::status(),
				'schema'   => Settings_Schema::sections(),
				'features' => Options::section( 'site_features' ),
				'tasks'    => Options::enabled( 'enable_task_list' ) ? Tasks::all() : array(),
				'wizard_done' => (bool) Options::get( 'tools', 'wizard_completed', false ),
			)
		);
	}

	public function render_settings() {
		$sections = array();
		foreach ( Settings_Schema::sections() as $id => $section ) {
			if ( empty( $section['hidden'] ) ) {
				$sections[ $id ] = $section;
			}
		}
		$active = self::arg( 'section', array_merge( array_keys( $sections ), array( 'content_types', 'taxonomies' ) ), 'site_features' );
		View::render(
			'settings',
			array(
				'sections' => $sections,
				'active'   => $active,
			)
		);
	}

	public function render_integrations() {
		View::render( 'integrations', array( 'integrations' => Integrations::all() ) );
	}

	public function render_tools() {
		View::render(
			'tools',
			array(
				'tab'    => self::arg( 'tab', array( 'import-export', 'health', 'indexing', 'importers', 'files', 'database' ), 'import-export' ),
				'tables' => Database::status(),
			)
		);
	}

	public function render_redirects() {
		View::render(
			'redirects',
			array(
				'tab'          => self::arg( 'tab', array( 'redirects', '404' ), 'redirects' ),
				'default_type' => (string) Options::get( 'redirects', 'default_type', '301' ),
			)
		);
	}

	public function render_bulk_editor() {
		$types = array();
		foreach ( Options::post_types() as $slug ) {
			$types[] = array( 'slug' => $slug, 'label' => get_post_type_object( $slug )->labels->name );
		}
		View::render( 'bulk-editor', array( 'types' => $types ) );
	}

	public function render_ai_agent() {
		$all = current_user_can( Capabilities::MANAGE );
		View::render(
			'ai-agent',
			array(
				'tab' => $all ? self::arg( 'tab', array_merge( array( 'dashboard', 'review', 'research', 'settings', 'log' ), array_keys( \SEO_Suite\AI\Agent::SCREENS ) ), 'dashboard' ) : self::arg( 'tab', array( 'content', 'links', 'review' ), 'content' ),
			)
		);
	}

	public function render_support() {
		View::render( 'support', array( 'tables' => Database::status() ) );
	}

	public function render_help() {
		// phpcs:ignore WordPress.Security.NonceVerification
		$query = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? Help::query( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
		View::render(
			'help',
			array(
				'doc'     => self::arg( 'doc', array_keys( Help::visible() ), Help::HOME ),
				'query'   => $query,
				'results' => Help::search( $query ),
			)
		);
	}
}
