<?php
/**
 * IndexNow: notifies participating search engines when public content changes.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Technical;

use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Index_Now {

	const VAR        = 'seo_indexnow';
	const KEY_OPTION = 'seo_suite_indexnow_key';

	public function register() {
		add_action( 'init', array( $this, 'rewrites' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'serve_key' ), 0 );
		if ( Options::enabled( 'enable_index_now' ) ) {
			add_action( 'transition_post_status', array( $this, 'on_transition' ), 20, 3 );
		}
	}

	public function rewrites() {
		add_rewrite_rule( '^([a-f0-9]{32})\.txt$', 'index.php?' . self::VAR . '=$matches[1]', 'top' );
	}

	public function query_vars( $vars ) {
		$vars[] = self::VAR;
		return $vars;
	}

	public static function key() {
		$key = get_option( self::KEY_OPTION );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = md5( wp_generate_password( 32, true, true ) . microtime() );
			update_option( self::KEY_OPTION, $key, false );
		}
		return $key;
	}

	public function serve_key() {
		$requested = get_query_var( self::VAR );
		if ( '' === (string) $requested ) {
			return;
		}
		if ( hash_equals( self::key(), (string) $requested ) ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			echo self::key(); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
	}

	public function on_transition( $new, $old, $post ) {
		if ( ! $post instanceof \WP_Post || 'publish' !== $new && 'publish' !== $old ) {
			return;
		}
		if ( ! in_array( $post->post_type, Options::post_types(), true ) || wp_is_post_revision( $post ) ) {
			return;
		}
		if ( '0' === (string) get_option( 'blog_public' ) || 'production' !== wp_get_environment_type() ) {
			return;
		}
		// Only ping for pages search engines may index.
		$robots = Meta_Resolver::robots( Context::for_post( $post ) );
		if ( 'publish' === $new && ! $robots['index'] ) {
			return;
		}
		$transient = 'seo_suite_in_' . $post->ID;
		if ( get_transient( $transient ) ) {
			return;
		}
		set_transient( $transient, 1, 10 * MINUTE_IN_SECONDS );

		$url = get_permalink( $post );
		if ( $url ) {
			self::ping( $url );
		}
	}

	public static function ping( $url ) {
		$key = self::key();
		wp_remote_get(
			add_query_arg(
				array(
					'url'         => rawurlencode( $url ),
					'key'         => $key,
					'keyLocation' => rawurlencode( home_url( '/' . $key . '.txt' ) ),
				),
				'https://api.indexnow.org/indexnow'
			),
			array(
				'blocking' => false,
				'timeout'  => 3,
			)
		);
	}
}
