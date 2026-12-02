<?php
/**
 * AI SEO Agent module: wires queue, editor panel, assets and the posts-list bulk action.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Capabilities;
use SEO_Suite\Admin\Menu;

defined( 'ABSPATH' ) || exit;

final class Agent {

	/** Screens with their own script: tab => file in assets/js. */
	const SCREENS = array(
		'assistant'   => 'ai-assistant',
		'insights' => 'ai-insights',
		'results'  => 'ai-results',
		'competitors' => 'ai-competitors',
		'content'     => 'ai-content',
		'links'       => 'ai-links',
	);

	public function register() {
		( new Queue() )->register();

		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'assets' ), 20 );
			add_action( 'init', array( $this, 'bulk_actions' ), 99 );
			add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
			add_action( 'add_meta_boxes', array( 'SEO_Suite\AI\Metabox', 'add' ), 20 );
			add_action( 'admin_enqueue_scripts', array( 'SEO_Suite\AI\Metabox', 'assets' ), 30 );
			( new Media() )->register();
		}
	}

	public function assets() {
		// phpcs:ignore WordPress.Security.NonceVerification
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( Menu::SLUG . '-ai-agent' !== $page ) {
			return;
		}
		wp_enqueue_style( 'seo-suite-ai', SEO_SUITE_URL . 'assets/css/ai.css', array( 'seo-suite-admin' ), SEO_SUITE_VERSION );
		wp_enqueue_style( 'seo-suite-ai-ui', SEO_SUITE_URL . 'assets/css/ai-ui.css', array( 'seo-suite-ai' ), SEO_SUITE_VERSION );
		wp_enqueue_script( 'seo-suite-ai-agent', SEO_SUITE_URL . 'assets/js/ai-agent.js', array( 'seo-suite-admin', 'wp-i18n' ), SEO_SUITE_VERSION, true );
		wp_set_script_translations( 'seo-suite-ai-agent', 'seo-suite' );
		// phpcs:ignore WordPress.Security.NonceVerification
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( '' === $tab && ! current_user_can( Capabilities::MANAGE ) ) {
			$tab = 'content';
		}
		if ( isset( self::SCREENS[ $tab ] ) ) {
			wp_enqueue_script( 'seo-suite-ai-kit', SEO_SUITE_URL . 'assets/js/ai-kit.js', array( 'seo-suite-ai-agent', 'wp-i18n' ), SEO_SUITE_VERSION, true );
			wp_enqueue_script( 'seo-suite-' . self::SCREENS[ $tab ], SEO_SUITE_URL . 'assets/js/' . self::SCREENS[ $tab ] . '.js', array( 'seo-suite-ai-kit', 'wp-i18n' ), SEO_SUITE_VERSION, true );
			wp_set_script_translations( 'seo-suite-' . self::SCREENS[ $tab ], 'seo-suite' );
		}
	}

	/* "Optimize with AI" bulk action on posts, pages and products ---------- */

	public function bulk_actions() {
		if ( ! current_user_can( Capabilities::BULK ) || ! Settings::is_configured() ) {
			return;
		}
		foreach ( Settings::post_types() as $pt ) {
			add_filter( "bulk_actions-edit-{$pt}", array( $this, 'add_bulk' ) );
			add_filter( "handle_bulk_actions-edit-{$pt}", array( $this, 'handle_bulk' ), 10, 3 );
		}
	}

	public function add_bulk( $actions ) {
		$actions['seo_suite_ai'] = __( 'Optimize SEO with AI (add to queue)', 'seo-suite' );
		return $actions;
	}

	public function handle_bulk( $redirect, $action, $ids ) {
		if ( 'seo_suite_ai' !== $action ) {
			return $redirect;
		}
		$queued = 0;
		foreach ( (array) $ids as $id ) {
			if ( current_user_can( 'edit_post', (int) $id ) && Queue::enqueue( (int) $id, 'manual' ) ) {
				$queued++;
			}
		}
		return add_query_arg( 'seo_suite_ai_queued', $queued, $redirect );
	}

	public function bulk_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $_GET['seo_suite_ai_queued'] ) ) {
			return;
		}
		$n   = (int) $_GET['seo_suite_ai_queued']; // phpcs:ignore WordPress.Security.NonceVerification
		$url = Menu::url( 'ai-agent', array( 'tab' => 'dashboard' ) );
		echo '<div class="notice notice-success is-dismissible"><p>';
		echo esc_html( sprintf( /* translators: %d: number of items */ _n( '%d item added to the AI SEO queue.', '%d items added to the AI SEO queue.', $n, 'seo-suite' ), $n ) );
		$e = $n > 0 ? Budget::estimate( $n ) : array();
		if ( isset( $e['low'] ) ) {
			/* translators: 1: USD, 2: USD */
			echo ' ' . esc_html( sprintf( __( 'Expected cost: $%1$s to $%2$s.', 'seo-suite' ), $e['low'], $e['high'] ) );
		}
		if ( isset( $e['max'] ) ) {
			/* translators: %s: USD */
			echo ' ' . esc_html( sprintf( __( 'The limits allow at most $%s today.', 'seo-suite' ), $e['max'] ) );
		}
		if ( current_user_can( Capabilities::MANAGE ) ) {
			echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open AI Agent', 'seo-suite' ) . '</a>';
		}
		echo '</p></div>';
	}
}
