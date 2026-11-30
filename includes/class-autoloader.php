<?php
/**
 * PSR-4 style autoloader following WordPress file naming.
 *
 * SEO_Suite\Admin\Menu  => includes/admin/class-menu.php
 * SEO_Suite\Installer   => includes/class-installer.php
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	const ROOT = 'SEO_Suite\\';

	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	public static function load( $class ) {
		if ( strpos( $class, self::ROOT ) !== 0 ) {
			return;
		}
		$relative = substr( $class, strlen( self::ROOT ) );
		$parts    = explode( '\\', $relative );
		$name     = array_pop( $parts );
		$dirs     = array_map(
			static function ( $p ) {
				return strtolower( str_replace( '_', '-', $p ) );
			},
			$parts
		);
		$file     = 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		$path     = SEO_SUITE_DIR . 'includes/' . ( $dirs ? implode( '/', $dirs ) . '/' : '' ) . $file;

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
