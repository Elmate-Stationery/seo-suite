<?php
/**
 * Plugin Name:       SEO Suite
 * Description:       All-in-one SEO toolkit: titles & meta, social, schema, sitemaps, redirects, content analysis and an AI SEO Agent (Claude / ChatGPT).
 * Version:           0.8.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            SEO Suite
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seo-suite
 * Domain Path:       /languages
 *
 * @package SEO_Suite
 */

defined( 'ABSPATH' ) || exit;

define( 'SEO_SUITE_VERSION', '0.8.0' );
define( 'SEO_SUITE_FILE', __FILE__ );
define( 'SEO_SUITE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SEO_SUITE_URL', plugin_dir_url( __FILE__ ) );
define( 'SEO_SUITE_BASENAME', plugin_basename( __FILE__ ) );
define( 'SEO_SUITE_MIN_PHP', '7.4' );

if ( version_compare( PHP_VERSION, SEO_SUITE_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( 'SEO Suite requires PHP %s or higher.', SEO_SUITE_MIN_PHP ) ) . '</p></div>';
		}
	);
	return;
}

require_once SEO_SUITE_DIR . 'includes/class-autoloader.php';
SEO_Suite\Autoloader::register();
require_once SEO_SUITE_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'SEO_Suite\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SEO_Suite\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		SEO_Suite\Plugin::instance()->boot();
	}
);
