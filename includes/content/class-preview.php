<?php
/**
 * Shows a draft inside the theme, only to people who may review it.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\Capabilities;
use SEO_Suite\Evidence\Urls;

defined( 'ABSPATH' ) || exit;

final class Preview {

	const ARG = 'seo_content_preview';

	private static $job = null;

	public function register() {
		add_action( 'init', array( $this, 'init' ), 99 );
	}

	/** Address of the preview, '' when the theme can't show it. */
	public static function url( array $job ) {
		if ( ! $job['sections'] ) {
			return '';
		}
		$base = $job['obj'] ? Urls::of( $job['type'], $job['obj'] ) : home_url( '/' );
		return '' === $base ? '' : add_query_arg( array( self::ARG => $job['id'], '_wpnonce' => wp_create_nonce( self::ARG . $job['id'] ) ), $base );
	}

	public function init() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( empty( $_GET[ self::ARG ] ) || is_admin() ) {
			return;
		}
		$id = absint( $_GET[ self::ARG ] );
		if ( ! is_user_logged_in() || ! ( current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::REVIEW ) ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::ARG . $id ) ) {
			return;
		}
		// phpcs:enable
		$job = Jobs::get( $id );
		if ( ! $job || ( $job['obj'] && ! Urls::can_edit( $job['type'], $job['obj'] ) ) ) {
			return;
		}
		self::$job = $job;
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		add_filter( 'the_content', array( $this, 'content' ), 5 );
		add_filter( 'term_description', array( $this, 'term' ), 99 );
		add_filter( 'get_the_archive_description', array( $this, 'term' ), 99 );
		if ( ! $job['obj'] ) {
			add_filter( 'posts_pre_query', array( $this, 'fake' ), 10, 2 );
			add_action( 'parse_query', array( $this, 'query' ) );
			add_filter( 'redirect_canonical', '__return_false' );
		}
		add_action( 'wp_footer', array( $this, 'bar' ) );
	}

	private static function html() {
		return Generator::render( self::$job['sections'], 'blocks' === self::$job['format'] ? 'blocks' : 'html' );
	}

	public function content( $c ) {
		if ( 'post' !== self::$job['type'] || ( self::$job['obj'] && get_the_ID() !== self::$job['obj'] ) ) {
			return $c;
		}
		if ( ! self::$job['obj'] ) {
			return $c; // The invented post already holds the text.
		}
		return 'expand' === self::$job['mode'] && 'copy' !== self::$job['format'] ? rtrim( get_post( self::$job['obj'] )->post_content ) . "\n\n" . self::html() : self::html();
	}

	public function term( $d ) {
		return 'term' === self::$job['type'] && get_queried_object_id() === self::$job['obj'] ? ( 'expand' === self::$job['mode'] ? $d : '' ) . Generator::html( self::$job['sections'] ) : $d;
	}

	public function query( $q ) {
		if ( $q->is_main_query() ) {
			$q->is_home       = false;
			$q->is_front_page = false;
			$q->is_page       = true;
			$q->is_singular   = true;
			$q->is_archive    = false;
			$q->is_404        = false;
		}
	}

	public function fake( $posts, $q ) {
		if ( ! $q->is_main_query() ) {
			return $posts;
		}
		$p = new \WP_Post( (object) array( 'ID' => -1, 'post_author' => get_current_user_id(), 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => self::$job['title'], 'post_name' => 'preview', 'post_content' => self::html(), 'post_excerpt' => '', 'post_date' => current_time( 'mysql' ), 'post_date_gmt' => current_time( 'mysql', true ), 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ), 'comment_status' => 'closed', 'ping_status' => 'closed', 'post_password' => '', 'post_parent' => 0, 'comment_count' => 0, 'filter' => 'raw', 'guid' => '' ) );
		wp_cache_set( -1, $p, 'posts', 60 );
		$q->found_posts       = 1;
		$q->max_num_pages     = 1;
		$q->queried_object    = $p;
		$q->queried_object_id = -1;
		return array( $p );
	}

	public function bar() {
		echo '<div style="position:fixed;bottom:0;left:0;right:0;background:#1d2327;color:#fff;padding:8px 16px;z-index:99999;font:14px sans-serif">' . esc_html__( 'Preview of a draft. Visitors don\'t see this text.', 'seo-suite' ) . '</div>';
	}
}
