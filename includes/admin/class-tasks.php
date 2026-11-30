<?php
/**
 * Setup task list shown on the dashboard.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

use SEO_Suite\Indexables\Repository;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Tasks {

	/** @return array<int,array{id:string,label:string,done:bool,url:string}> */
	public static function all() {
		$basics = Options::section( 'site_basics' );
		$rep    = Options::section( 'site_representation' );
		$conn   = Options::section( 'site_connections' );

		$social = false;
		foreach ( array( 'facebook_url', 'instagram_url', 'linkedin_url', 'youtube_url', 'twitter_site' ) as $k ) {
			if ( '' !== $rep[ $k ] ) {
				$social = true;
			}
		}

		$total_posts = 0;
		foreach ( Options::post_types() as $pt ) {
			$counts       = wp_count_posts( $pt );
			$total_posts += isset( $counts->publish ) ? (int) $counts->publish : 0;
		}
		$indexed = Repository::indexed_counts();

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$verified = '' !== $conn['google_verify'] || is_plugin_active( 'google-site-kit/google-site-kit.php' );

		return array(
			array(
				'id'    => 'name',
				'label' => __( 'Add your site name and who runs the site', 'seo-suite' ),
				'done'  => '' !== $basics['site_name'] || '' !== $rep['company_name'] || ( 'person' === $rep['company_or_person'] && $rep['person_user_id'] ),
				'url'   => Menu::url( 'settings', array( 'section' => 'site_representation' ) ),
			),
			array(
				'id'    => 'logo',
				'label' => __( 'Add a logo or default social image', 'seo-suite' ),
				'done'  => '' !== $rep['company_logo'] || '' !== $rep['og_default_image'],
				'url'   => Menu::url( 'settings', array( 'section' => 'site_representation' ) ),
			),
			array(
				'id'    => 'social',
				'label' => __( 'Connect your social profiles', 'seo-suite' ),
				'done'  => $social,
				'url'   => Menu::url( 'settings', array( 'section' => 'site_representation' ) ),
			),
			array(
				'id'    => 'visibility',
				'label' => __( 'Let search engines index your site', 'seo-suite' ),
				'done'  => '0' !== (string) get_option( 'blog_public' ),
				'url'   => admin_url( 'options-reading.php' ),
			),
			array(
				'id'    => 'sitemap',
				'label' => __( 'Turn on XML sitemaps', 'seo-suite' ),
				'done'  => Options::enabled( 'enable_xml_sitemap' ),
				'url'   => Menu::url( 'settings', array( 'section' => 'site_features' ) ),
			),
			array(
				'id'    => 'verify',
				'label' => __( 'Verify your site with Google Search Console', 'seo-suite' ),
				'done'  => $verified,
				'url'   => Menu::url( 'settings', array( 'section' => 'site_connections' ) ),
			),
			array(
				'id'    => 'indexing',
				'label' => __( 'Run SEO data indexing for existing content', 'seo-suite' ),
				'done'  => 0 === $total_posts || $indexed['post'] > 0,
				'url'   => Menu::url( 'tools', array( 'tab' => 'indexing' ) ),
			),
		);
	}
}
