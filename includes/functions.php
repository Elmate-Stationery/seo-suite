<?php
/**
 * Public template functions.
 *
 * @package SEO_Suite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'seo_suite_breadcrumbs' ) ) {
	/**
	 * Output (or return) the breadcrumb trail for the current request.
	 *
	 * @param bool $echo Echo the markup when true, return it when false.
	 * @return string
	 */
	function seo_suite_breadcrumbs( $echo = true ) {
		if ( ! SEO_Suite\Options::get( 'breadcrumbs', 'enable', true ) ) {
			return '';
		}
		$html = SEO_Suite\Frontend\Breadcrumbs::render();
		if ( $echo ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		return $html;
	}
}

if ( ! function_exists( 'seo_suite_get_title' ) ) {
	/** SEO title of the current request ('' if none). */
	function seo_suite_get_title() {
		return SEO_Suite\Frontend\Meta_Resolver::title();
	}
}

if ( ! function_exists( 'seo_suite_get_description' ) ) {
	/** Meta description of the current request ('' if none). */
	function seo_suite_get_description() {
		return SEO_Suite\Frontend\Meta_Resolver::description();
	}
}
