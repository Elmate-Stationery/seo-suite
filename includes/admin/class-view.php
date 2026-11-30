<?php
/**
 * Minimal template loader for admin screens.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

defined( 'ABSPATH' ) || exit;

final class View {

	/**
	 * Include includes/admin/views/{$name}.php with $vars in scope.
	 *
	 * @param string $name Template name (letters, digits, dash, slash).
	 * @param array  $vars Template variables.
	 */
	public static function render( $name, array $vars = array() ) {
		if ( ! preg_match( '#^[a-z0-9\-/]+$#', $name ) ) {
			return;
		}
		$file = SEO_SUITE_DIR . 'includes/admin/views/' . $name . '.php';
		if ( ! is_readable( $file ) ) {
			return;
		}
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		include $file;
	}
}
