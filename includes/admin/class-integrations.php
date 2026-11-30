<?php
/**
 * Integration catalogue and plugin detection.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

defined( 'ABSPATH' ) || exit;

final class Integrations {

	/**
	 * @return array<string,array{name:string,desc:string,plugins:string[],toggle:bool,active:bool}>
	 */
	public static function all() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// key => name, description, plugin files, has a toggle that changes behavior.
		$catalogue = array(
			'site_kit'    => array( __( 'Google Site Kit', 'seo-suite' ), __( 'Detected automatically. Counts as a verified Search Console connection in the task list.', 'seo-suite' ), array( 'google-site-kit/google-site-kit.php' ), false ),
			'elementor'   => array( __( 'Elementor', 'seo-suite' ), __( 'Includes Elementor text in the content analysis.', 'seo-suite' ), array( 'elementor/elementor.php' ), true ),
			'woocommerce' => array( __( 'WooCommerce', 'seo-suite' ), __( 'Product schema, product Open Graph data and noindex for cart, checkout and account pages.', 'seo-suite' ), array( 'woocommerce/woocommerce.php' ), true ),
			'wpml'        => array( __( 'WPML', 'seo-suite' ), __( 'Uses the language of each page for the Open Graph locale.', 'seo-suite' ), array( 'sitepress-multilingual-cms/sitepress.php' ), true ),
			'acf'         => array( __( 'Advanced Custom Fields', 'seo-suite' ), __( 'Includes custom field text in the content analysis.', 'seo-suite' ), array( 'advanced-custom-fields/acf.php', 'advanced-custom-fields-pro/acf.php' ), true ),
		);

		$out = array();
		foreach ( $catalogue as $key => $row ) {
			$active = false;
			foreach ( $row[2] as $plugin ) {
				if ( is_plugin_active( $plugin ) ) {
					$active = true;
					break;
				}
			}
			$out[ $key ] = array(
				'name'     => $row[0],
				'desc'     => $row[1],
				'plugins'  => $row[2],
				'toggle'   => $row[3],
				'active'   => $active,
			);
		}
		return $out;
	}
}
