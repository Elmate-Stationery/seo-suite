<?php
/**
 * Toolbar menu with quick links, external testing tools and a front-end SEO inspector.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

use SEO_Suite\Capabilities;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Options;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Admin_Bar {

	public function register() {
		add_action( 'admin_bar_menu', array( $this, 'menu' ), 100 );
	}

	private function node( $bar, $id, $title, $href = '', $parent = 'seo-suite', $meta = array() ) {
		$bar->add_node(
			array(
				'id'     => $id,
				'parent' => $parent,
				'title'  => $title,
				'href'   => $href,
				'meta'   => $meta,
			)
		);
	}

	public function menu( $bar ) {
		if ( ! Options::enabled( 'enable_admin_bar_menu' ) || ! current_user_can( Capabilities::MANAGE ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'seo-suite',
				'title' => '<span class="ab-icon dashicons dashicons-search" aria-hidden="true" style="margin-top:2px"></span><span class="ab-label">SEO</span>',
				'href'  => Menu::url( 'general' ),
			)
		);
		$this->node( $bar, 'seo-suite-general', esc_html__( 'General', 'seo-suite' ), Menu::url( 'general' ) );
		$this->node( $bar, 'seo-suite-settings', esc_html__( 'Settings', 'seo-suite' ), Menu::url( 'settings' ) );
		if ( current_user_can( Capabilities::REDIRECTS ) ) {
			$this->node( $bar, 'seo-suite-redirects', esc_html__( 'Redirects', 'seo-suite' ), Menu::url( 'redirects' ) );
		}
		if ( current_user_can( Capabilities::BULK ) ) {
			$this->node( $bar, 'seo-suite-bulk', esc_html__( 'Bulk editor', 'seo-suite' ), Menu::url( 'bulk-editor' ) );
		}

		if ( is_admin() ) {
			return;
		}

		// Front-end inspector and external checks for the current URL.
		$ctx = Context::current();
		if ( 'other' !== $ctx['type'] ) {
			$this->node( $bar, 'seo-suite-inspector', esc_html__( 'Page SEO details', 'seo-suite' ) );

			$robots = Meta_Resolver::robots( $ctx );
			$rows   = array(
				__( 'Title', 'seo-suite' )       => Meta_Resolver::title( $ctx ),
				__( 'Description', 'seo-suite' ) => Meta_Resolver::description_or_fallback( $ctx ),
				__( 'Robots', 'seo-suite' )      => ( $robots['index'] ? 'index' : 'noindex' ) . ', ' . ( $robots['follow'] ? 'follow' : 'nofollow' ),
				__( 'Canonical', 'seo-suite' )   => Meta_Resolver::canonical( $ctx ),
			);
			$i = 0;
			foreach ( $rows as $label => $value ) {
				$this->node(
					$bar,
					'seo-suite-inspector-' . ( ++$i ),
					esc_html( $label . ': ' . ( '' !== $value ? Text::truncate( $value, 80 ) : '-' ) ),
					'',
					'seo-suite-inspector',
					array( 'title' => $value )
				);
			}

			$url = rawurlencode( ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$this->node( $bar, 'seo-suite-tools', esc_html__( 'Analyze this page', 'seo-suite' ) );
			$tools = array(
				'rich'    => array( __( 'Google Rich Results Test', 'seo-suite' ), 'https://search.google.com/test/rich-results?url=' . $url ),
				'speed'   => array( __( 'PageSpeed Insights', 'seo-suite' ), 'https://pagespeed.web.dev/report?url=' . $url ),
				'schema'  => array( __( 'Schema Markup Validator', 'seo-suite' ), 'https://validator.schema.org/#url=' . $url ),
				'fb'      => array( __( 'Facebook Sharing Debugger', 'seo-suite' ), 'https://developers.facebook.com/tools/debug/?q=' . $url ),
			);
			foreach ( $tools as $k => $t ) {
				$this->node( $bar, 'seo-suite-tool-' . $k, esc_html( $t[0] ), $t[1], 'seo-suite-tools', array( 'target' => '_blank', 'rel' => 'noopener noreferrer' ) );
			}
		}
	}
}
