<?php
/**
 * Multisite network admin screen: status per site and bulk repair.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

use SEO_Suite\Installer;

defined( 'ABSPATH' ) || exit;

final class Network_Admin {

	/** Sites shown at once. */
	const PER_PAGE = 100;

	public function register() {
		if ( ! is_multisite() ) {
			return;
		}
		add_action( 'network_admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_seo_suite_network_repair', array( $this, 'repair' ) );
	}

	public function menu() {
		add_menu_page( __( 'SEO Suite', 'seo-suite' ), __( 'SEO Suite', 'seo-suite' ), 'manage_network_options', 'seo-suite-network', array( $this, 'render' ), 'dashicons-search', 99 );
	}

	public function render() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return;
		}
		$total = (int) get_sites( array( 'count' => true ) );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page  = min( $pages, max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$sites = get_sites( array( 'number' => self::PER_PAGE, 'offset' => ( $page - 1 ) * self::PER_PAGE, 'orderby' => 'id' ) );
		echo '<div class="wrap"><h1>' . esc_html__( 'SEO Suite network overview', 'seo-suite' ) . '</h1>';
		echo '<p>' . esc_html__( 'Each site keeps its own settings and its own seo_ tables.', 'seo-suite' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Site', 'seo-suite' ) . '</th><th>' . esc_html__( 'Plugin version', 'seo-suite' ) . '</th><th>' . esc_html__( 'Database version', 'seo-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $sites as $site ) {
			$id  = (int) $site->blog_id;
			$ver = get_blog_option( $id, 'seo_suite_version', '' );
			$db  = get_blog_option( $id, 'seo_suite_db_version', '' );
			echo '<tr><td>' . esc_html( $site->domain . $site->path ) . '</td><td>' . esc_html( $ver ? $ver : '-' ) . '</td><td>' . esc_html( $db ? $db : '-' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $pages > 1 ) {
			/* translators: %d: number of sites */
			echo '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( sprintf( _n( '%d site', '%d sites', $total, 'seo-suite' ), $total ) ) . '</span> ';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( array( 'page' => 'seo-suite-network', 'paged' => '%#%' ), network_admin_url( 'admin.php' ) ),
						'format'  => '',
						'current' => $page,
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px">';
		wp_nonce_field( 'seo_suite_network_repair' );
		echo '<input type="hidden" name="action" value="seo_suite_network_repair" />';
		submit_button( __( 'Create or repair tables on all sites', 'seo-suite' ), 'primary', 'submit', false );
		echo '</form></div>';
	}

	public function repair() {
		check_admin_referer( 'seo_suite_network_repair' );
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'seo-suite' ) );
		}
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
			switch_to_blog( $blog_id );
			Installer::install_site();
			restore_current_blog();
		}
		wp_safe_redirect( add_query_arg( 'page', 'seo-suite-network', network_admin_url( 'admin.php' ) ) );
		exit;
	}
}
