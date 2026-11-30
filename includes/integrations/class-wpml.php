<?php
/**
 * WPML: language-aware Open Graph locale.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Integrations;

use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Wpml {

	public function register() {
		add_action( 'plugins_loaded', array( $this, 'maybe_hook' ), 20 );
	}

	public function maybe_hook() {
		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) || ! Options::get( 'integrations', 'wpml', true ) ) {
			return;
		}
		add_filter( 'seo_suite_social', array( $this, 'locale' ), 10, 2 );
	}

	public function locale( $result ) {
		$langs   = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		$current = apply_filters( 'wpml_current_language', null );
		if ( is_array( $langs ) && $current && isset( $langs[ $current ]['default_locale'] ) && $langs[ $current ]['default_locale'] ) {
			$result['og']['og:locale'] = $langs[ $current ]['default_locale'];
		}
		return $result;
	}
}
