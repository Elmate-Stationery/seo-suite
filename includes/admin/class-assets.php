<?php
/**
 * Admin CSS/JS, loaded only on SEO Suite screens.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

defined( 'ABSPATH' ) || exit;

final class Assets {

	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	public static function is_plugin_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 0 === strpos( $page, 'seo-suite' );
	}

	public function body_class( $classes ) {
		return self::is_plugin_screen() ? $classes . ' seo-suite-admin' : $classes;
	}

	public function enqueue() {
		if ( ! self::is_plugin_screen() ) {
			return;
		}

		wp_enqueue_style( 'seo-suite-admin', SEO_SUITE_URL . 'assets/css/admin.css', array(), SEO_SUITE_VERSION );
		wp_enqueue_script( 'seo-suite-admin', SEO_SUITE_URL . 'assets/js/admin.js', array(), SEO_SUITE_VERSION, true );

		// phpcs:ignore WordPress.Security.NonceVerification
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$extra = array(
			'seo-suite-redirects'   => 'redirects',
			'seo-suite-bulk-editor' => 'bulk-editor',
			'seo-suite-tools'       => 'tools',
			'seo-suite'             => 'wizard',
		);
		if ( isset( $extra[ $page ] ) ) {
			$handle = 'seo-suite-' . $extra[ $page ];
			wp_enqueue_script( $handle, SEO_SUITE_URL . 'assets/js/' . $extra[ $page ] . '.js', array( 'seo-suite-admin', 'wp-i18n' ), SEO_SUITE_VERSION, true );
			wp_set_script_translations( $handle, 'seo-suite' );
		}
		wp_localize_script(
			'seo-suite-admin',
			'seoSuiteAdmin',
			array(
				'restUrl' => esc_url_raw( rest_url( 'seo-suite/v1/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'saving'        => __( 'Saving…', 'seo-suite' ),
					'saved'         => __( 'Saved', 'seo-suite' ),
					'error'         => __( 'Something went wrong. Please try again.', 'seo-suite' ),
					'copied'        => __( 'Copied', 'seo-suite' ),
					'importOk'      => __( 'Settings imported. Reloading…', 'seo-suite' ),
					'importNoFile'  => __( 'Choose an export file first.', 'seo-suite' ),
					'importInvalid' => __( 'That file could not be read.', 'seo-suite' ),
					'tablesOk'      => __( 'Tables checked. Reloading…', 'seo-suite' ),
					'confirmTables' => __( 'Create any missing tables now?', 'seo-suite' ),
				),
			)
		);
	}
}
