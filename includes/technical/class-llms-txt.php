<?php
/**
 * /llms.txt - a Markdown guide to the site for large language models.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Technical;

use SEO_Suite\Expiring_Store;
use SEO_Suite\Frontend\Replace_Vars;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Llms_Txt {

	const VAR = 'seo_llms';
	const KEY = 'llms:v1';

	public function register() {
		// Serve before WordPress runs the main query or loads a template: fast, and independent of rewrite rules.
		add_action( 'init', array( $this, 'serve_early' ), 0 );
		add_action( 'init', array( $this, 'rewrites' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'serve' ), 0 );
		add_action( 'seo_suite_content_changed', array( __CLASS__, 'invalidate' ) );
		add_action( 'seo_suite_options_updated', array( __CLASS__, 'invalidate' ) );
		add_action( 'seo_suite_content_changed', array( $this, 'mark_dirty' ) );
		add_action( 'seo_suite_options_updated', array( $this, 'mark_dirty' ) );
		add_action( 'shutdown', array( $this, 'sync_static' ) );
	}

	public function rewrites() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?' . self::VAR . '=1', 'top' );
	}

	public function query_vars( $vars ) {
		$vars[] = self::VAR;
		return $vars;
	}

	public static function invalidate() {
		Expiring_Store::delete( self::KEY );
	}

	/** @var bool */
	private $dirty = false;

	const HASH_OPTION = 'seo_suite_llms_static_hash';

	public function mark_dirty() {
		$this->dirty = true;
	}

	private static function static_path() {
		return trailingslashit( ABSPATH ) . 'llms.txt';
	}

	/**
	 * Keep a physical llms.txt in sync (the web server then serves it without PHP).
	 * Only files this plugin wrote are ever overwritten or deleted.
	 */
	public function sync_static() {
		if ( ! $this->dirty || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$this->dirty = false;
		$path        = self::static_path();
		$stored      = (string) get_option( self::HASH_OPTION, '' );
		$exists      = file_exists( $path );
		$ours        = $exists && '' !== $stored && md5_file( $path ) === $stored;

		$wanted = Options::enabled( 'enable_llms_txt' ) && Options::get( 'llms_txt', 'static_file', false ) && '0' !== (string) get_option( 'blog_public' );

		if ( ! $wanted ) {
			if ( $ours ) {
				wp_delete_file( $path );
				delete_option( self::HASH_OPTION );
			}
			return;
		}
		if ( ( $exists && ! $ours ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			return; // Never overwrite a file the site owner wrote.
		}
		$body = $this->build();
		if ( false !== file_put_contents( $path, $body, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			update_option( self::HASH_OPTION, md5( $body ), false );
		}
	}

	/** Handle /llms.txt directly from the request path. */
	public function serve_early() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( strtolower( $uri ) === strtolower( $base . 'llms.txt' ) ) {
			$this->respond();
		}
	}

	/** Fallback through the rewrite rule (kept for sites that rewrite the URL before PHP sees it). */
	public function serve() {
		if ( get_query_var( self::VAR ) ) {
			$this->respond();
		}
	}

	private function respond() {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		if ( ! Options::enabled( 'enable_llms_txt' ) || '0' === (string) get_option( 'blog_public' ) ) {
			status_header( 404 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			header( 'Cache-Control: no-cache' );
			echo "Not found\n";
			exit;
		}

		$body = Expiring_Store::get( self::KEY );
		if ( ! is_string( $body ) || '' === $body ) {
			$body = $this->build();
			Expiring_Store::set( self::KEY, $body, 12 * HOUR_IN_SECONDS );
		}

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'X-Robots-Tag: noindex', true );
		header( 'Content-Length: ' . strlen( $body ) );
		if ( 'HEAD' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		exit;
	}

	private function line( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'publish' !== $post->post_status || '' !== (string) $post->post_password || '1' === Meta::post( $post->ID, 'noindex' ) ) {
			return '';
		}
		$desc = Meta::post( $post->ID, 'metadesc' );
		$desc = '' !== $desc ? Replace_Vars::replace( $desc, array( 'type' => 'post', 'post' => $post, 'post_type' => $post->post_type ) ) : Text::truncate( $post->post_excerpt ? $post->post_excerpt : $post->post_content, 140 );
		$title = wp_strip_all_tags( get_the_title( $post ) );
		return '- [' . str_replace( array( '[', ']' ), '', $title ) . '](' . get_permalink( $post ) . ')' . ( '' !== $desc ? ': ' . $desc : '' );
	}

	private function build() {
		$cfg  = Options::section( 'llms_txt' );
		$name = trim( Replace_Vars::site_name() );
		if ( '' === $name ) {
			$name = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		}
		$out = '# ' . $name . "\n\n";
		$tag  = Options::get( 'homepage', 'home_description', '' );
		$tag  = '' !== $tag ? Replace_Vars::replace( $tag, array( 'type' => 'home' ) ) : wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		if ( '' !== $tag ) {
			$out .= '> ' . $tag . "\n\n";
		}

		$ids = array();
		foreach ( array( 'about_us_page', 'contact_page', 'terms_page', 'privacy_policy_page', 'shop_page' ) as $key ) {
			if ( ! empty( $cfg[ $key ] ) ) {
				$ids[] = (int) $cfg[ $key ];
			}
		}
		if ( 'auto' === $cfg['selection_mode'] ) {
			$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
			if ( $privacy ) {
				$ids[] = $privacy;
			}
			$shop = (int) get_option( 'woocommerce_shop_page_id' );
			if ( $shop ) {
				$ids[] = $shop;
			}
			$pages = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_parent'    => 0,
					'has_password'   => false,
					'posts_per_page' => 12,
					'orderby'        => 'menu_order title',
					'order'          => 'ASC',
					'fields'         => 'ids',
				)
			);
			$ids = array_merge( $ids, $pages );
		}
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $cfg['other_included_pages'] ) as $line ) {
			if ( (int) $line ) {
				$ids[] = (int) $line;
			}
		}
		$ids = array_values( array_unique( $ids ) );

		$lines = array();
		foreach ( $ids as $id ) {
			$l = $this->line( $id );
			if ( '' !== $l ) {
				$lines[] = $l;
			}
		}
		if ( $lines ) {
			$out .= "## Key pages\n\n" . implode( "\n", $lines ) . "\n\n";
		}

		if ( 'auto' === $cfg['selection_mode'] ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 20,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'has_password'   => false,
				)
			);
			$lines = array();
			foreach ( $posts as $p ) {
				$l = $this->line( $p );
				if ( '' !== $l ) {
					$lines[] = $l;
				}
			}
			if ( $lines ) {
				$out .= "## Latest posts\n\n" . implode( "\n", $lines ) . "\n\n";
			}
		}

		$out .= "## Optional\n\n- [Sitemap](" . home_url( '/sitemap_index.xml' ) . ")\n";
		return apply_filters( 'seo_suite_llms_txt', $out );
	}
}
