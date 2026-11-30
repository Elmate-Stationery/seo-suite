<?php
/**
 * Content before/after each RSS item.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Frontend;

use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Rss {

	public function register() {
		add_filter( 'the_content_feed', array( $this, 'wrap' ), 1 );
		add_filter( 'the_excerpt_rss', array( $this, 'wrap' ), 1 );
	}

	private function expand( $template ) {
		$post = get_post();
		if ( '' === trim( $template ) || ! $post ) {
			return '';
		}
		$author = get_userdata( $post->post_author );
		$map    = array(
			'%%POSTLINK%%'     => '<a rel="nofollow" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>',
			'%%BLOGLINK%%'     => '<a rel="nofollow" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>',
			'%%BLOGDESCLINK%%' => '<a rel="nofollow" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) . ' - ' . get_bloginfo( 'description' ) ) . '</a>',
			'%%AUTHORLINK%%'   => $author ? '<a rel="nofollow" href="' . esc_url( get_author_posts_url( $author->ID ) ) . '">' . esc_html( $author->display_name ) . '</a>' : '',
		);
		return wp_kses_post( strtr( $template, $map ) );
	}

	public function wrap( $content ) {
		if ( ! is_feed() ) {
			return $content;
		}
		$before = $this->expand( (string) Options::get( 'rss', 'rss_before', '' ) );
		$after  = $this->expand( (string) Options::get( 'rss', 'rss_after', '' ) );
		return ( '' !== $before ? '<p>' . $before . '</p>' : '' ) . $content . ( '' !== $after ? '<p>' . $after . '</p>' : '' );
	}
}
