<?php
/**
 * Outputs titles, meta tags, canonical, social tags and schema in <head>.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Frontend;

use SEO_Suite\Options;
use SEO_Suite\Schema\Graph;

defined( 'ABSPATH' ) || exit;

final class Head {

	public function register() {
		add_action( 'wp', array( $this, 'on_wp' ) );
	}

	public function on_wp() {
		Context::reset();

		remove_action( 'wp_head', 'rel_canonical' );
		add_filter( 'pre_get_document_title', array( $this, 'document_title' ), 15 );
		add_filter( 'document_title_separator', array( $this, 'separator' ), 15 );
		add_filter( 'wp_robots', array( $this, 'robots' ), 20 );
		add_action( 'wp_head', array( $this, 'output' ), 1 );

		if ( Options::get( 'site_basics', 'force_rewrite_title' ) ) {
			ob_start( array( $this, 'rewrite_title_in_buffer' ) );
		}
	}

	public function separator( $sep ) {
		$custom = Replace_Vars::sep();
		return '' !== $custom ? $custom : $sep;
	}

	public function document_title( $title ) {
		$custom = Meta_Resolver::title();
		// WordPress prints this value as it is, and a title can hold decoded text such as "<script>".
		return '' !== $custom ? esc_html( $custom ) : $title;
	}

	/** Replace the first <title> in output for themes without title-tag support. */
	public function rewrite_title_in_buffer( $html ) {
		$title = Meta_Resolver::title();
		if ( '' === $title || false === stripos( $html, '<title' ) ) {
			return $html;
		}
		// A callback: a title such as "Only $10" must not be read as a reference.
		$out = preg_replace_callback(
			'#<title[^>]*>.*?</title>#is',
			static function () use ( $title ) {
				return '<title>' . esc_html( $title ) . '</title>';
			},
			$html,
			1
		);
		return null === $out ? $html : $out;
	}

	public function robots( $robots ) {
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			return $robots; // WordPress already forces noindex for the whole site.
		}
		$r = Meta_Resolver::robots();
		// A restriction set by WordPress or another plugin is kept; the plugin's own choices are only added to it.
		$none        = ! empty( $robots['none'] );
		$r['index']  = $r['index'] && ! $none && empty( $robots['noindex'] );
		$r['follow'] = $r['follow'] && ! $none && empty( $robots['nofollow'] );
		foreach ( array( 'noarchive', 'noimageindex', 'nosnippet' ) as $flag ) {
			$r[ $flag ] = $r[ $flag ] || ! empty( $robots[ $flag ] );
		}
		unset( $robots['none'], $robots['index'], $robots['noindex'], $robots['follow'], $robots['nofollow'], $robots['noarchive'], $robots['noimageindex'], $robots['nosnippet'], $robots['max-image-preview'], $robots['max-snippet'], $robots['max-video-preview'] );

		$out = array();
		if ( $r['index'] ) {
			$out['index'] = true;
		} else {
			$out['noindex'] = true;
		}
		if ( $r['follow'] ) {
			$out['follow'] = true;
		} else {
			$out['nofollow'] = true;
		}
		foreach ( array( 'noarchive', 'noimageindex', 'nosnippet' ) as $flag ) {
			if ( $r[ $flag ] ) {
				$out[ $flag ] = true;
			}
		}
		if ( $r['index'] ) {
			if ( ! $r['nosnippet'] ) {
				$out['max-snippet'] = '-1';
			}
			$out['max-image-preview'] = 'large';
			$out['max-video-preview'] = '-1';
		}
		return array_merge( $out, $robots );
	}

	private static function meta( $name, $content, $attr = 'name' ) {
		if ( '' === (string) $content ) {
			return;
		}
		echo '<meta ' . esc_attr( $attr ) . '="' . esc_attr( $name ) . '" content="' . esc_attr( $content ) . '" />' . "\n";
	}

	public function output() {
		echo self::html( Context::current() ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/** Head markup for any context (used by the headless endpoint too). */
	public static function html( array $ctx ) {
		ob_start();
		echo "\n<!-- SEO Suite " . esc_html( SEO_SUITE_VERSION ) . " -->\n";

		$desc = Meta_Resolver::description_or_fallback( $ctx );
		self::meta( 'description', $desc );

		$canonical = Meta_Resolver::canonical( $ctx );
		if ( '' !== $canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
		}

		if ( Options::enabled( 'enable_opengraph' ) || Options::enabled( 'enable_twitter_card' ) ) {
			$social = Meta_Resolver::social( $ctx );
			if ( Options::enabled( 'enable_opengraph' ) ) {
				foreach ( $social['og'] as $prop => $value ) {
					self::meta( $prop, $value, 'property' );
				}
			}
			if ( Options::enabled( 'enable_twitter_card' ) ) {
				foreach ( $social['twitter'] as $name => $value ) {
					self::meta( $name, $value );
				}
			}
		}

		if ( 'home' === $ctx['type'] || ! empty( $ctx['is_front'] ) ) {
			$map = array(
				'google_verify'    => 'google-site-verification',
				'bing_verify'      => 'msvalidate.01',
				'yandex_verify'    => 'yandex-verification',
				'baidu_verify'     => 'baidu-site-verification',
				'pinterest_verify' => 'p:domain_verify',
				'ahrefs_verify'    => 'ahrefs-site-verification',
			);
			foreach ( $map as $key => $name ) {
				self::meta( $name, Options::get( 'site_connections', $key, '' ) );
			}
		}

		if ( Options::enabled( 'enable_schema' ) ) {
			echo '<script type="application/ld+json" class="seo-suite-schema-graph">' . Graph::json( $ctx ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		echo "<!-- / SEO Suite -->\n\n";
		return ob_get_clean();
	}
}
