<?php
/**
 * Redirects for pages the site owner chose to disable (attachments, author, date, format archives).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Frontend;

use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Redirects_Misc {

	public function register() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
	}

	public function maybe_redirect() {
		if ( is_admin() || is_feed() || is_preview() ) {
			return;
		}

		if ( Options::get( 'media_pages', 'disable_attachment' ) && is_attachment() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$target = '';
				if ( $post->post_parent && 'publish' === get_post_status( $post->post_parent ) ) {
					$target = get_permalink( $post->post_parent );
				}
				if ( ! $target ) {
					$target = wp_get_attachment_url( $post->ID );
				}
				if ( $target ) {
					wp_safe_redirect( $target, 301, 'SEO Suite' );
					exit;
				}
			}
		}

		$home = false;
		if ( is_author() && Options::get( 'author_archives', 'disable_author' ) ) {
			$home = true;
		} elseif ( is_date() && Options::get( 'date_archives', 'disable_date' ) ) {
			$home = true;
		} elseif ( is_tax( 'post_format' ) && Options::get( 'format_archives', 'disable_post_format' ) ) {
			$home = true;
		}

		if ( $home ) {
			wp_safe_redirect( home_url( '/' ), 301, 'SEO Suite' );
			exit;
		}
	}
}
