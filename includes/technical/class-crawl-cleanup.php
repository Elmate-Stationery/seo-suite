<?php
/**
 * Crawl optimization: removes clutter from <head>, feeds and search, and cleans URLs.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Technical;

use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Crawl_Cleanup {

	/** Parameters of shops, ads and WordPress itself: without them carts, orders, filters and ad measuring break. */
	const KEEP = '/^(?:'
		. 'add-to-cart|quantity|variation_id|product_id|attribute_.+|wc-ajax|wc-api|remove_item|removed_item|undo_item|apply_coupon|coupon-code|'
		. 'key|order|order_id|order_again|pay_for_order|cancel_order|redirect|redirect_status|payment_intent.*|download_file|email|uid|'
		. 'orderby|min_price|max_price|filter_.+|query_type_.+|rating_filter|stock_status|on_sale|product-page|query-.+|'
		. 'login|show-reset-form|reset-link-sent|password-reset|loggedout|action|token|_wpnonce|nonce|currency|lang|'
		. 'utm_.+|gclid|gbraid|wbraid|gad_.+|gclsrc|dclid|fbclid|msclkid|ttclid|twclid|li_fat_id|epik|srsltid|mc_cid|mc_eid|_ga|_gl|'
		. 'replytocom|unapproved|moderation-hash|preview_.+|customize_.+|elementor.*|fl_builder|et_fb|rest_route|doing_wp_cron'
		. ')$/i';

	/** @var array */
	private $o = array();

	public function register() {
		$this->o = Options::section( 'crawl_optimization' );
		$o       = $this->o;

		if ( $o['remove_shortlinks'] ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
		if ( $o['remove_rest_api_links'] ) {
			remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
			remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		}
		if ( $o['remove_rsd_wlw_links'] ) {
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wlwmanifest_link' );
		}
		if ( $o['remove_oembed_links'] ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		}
		if ( $o['remove_generator'] ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( $o['remove_emoji_scripts'] ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		}
		if ( $o['remove_powered_by_header'] ) {
			add_action( 'send_headers', array( $this, 'drop_powered_by' ), 99 );
		}
		if ( $o['remove_pingback_header'] ) {
			add_filter( 'wp_headers', array( $this, 'drop_pingback' ) );
		}

		if ( $o['remove_feed_global'] ) {
			remove_action( 'wp_head', 'feed_links', 2 );
		}
		if ( $o['remove_feed_global_comments'] || $o['remove_feed_post_comments'] || $o['remove_feed_authors'] || $o['remove_feed_categories'] || $o['remove_feed_tags'] || $o['remove_feed_custom_taxonomies'] || $o['remove_feed_post_types'] || $o['remove_feed_search'] ) {
			remove_action( 'wp_head', 'feed_links_extra', 3 );
			add_filter( 'feed_links_show_comments_feed', $o['remove_feed_global_comments'] ? '__return_false' : '__return_true' );
		}
		if ( $o['remove_atom_rdf_feeds'] ) {
			add_action( 'do_feed_atom', array( $this, 'kill_feed' ), 1 );
			add_action( 'do_feed_atom_comments', array( $this, 'kill_feed' ), 1 );
			add_action( 'do_feed_rdf', array( $this, 'kill_feed' ), 1 );
		}

		add_action( 'template_redirect', array( $this, 'redirects' ), 2 );

		if ( $o['search_cleanup'] || $o['search_cleanup_emoji'] || $o['search_cleanup_patterns'] ) {
			add_action( 'pre_get_posts', array( $this, 'clean_search' ), 1 );
		}
	}

	public function drop_powered_by() {
		header_remove( 'X-Powered-By' );
	}

	public function drop_pingback( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/** Redirect (301) a disabled feed to its HTML counterpart. */
	public function kill_feed() {
		$this->redirect_feed_to_html();
	}

	private function redirect_feed_to_html() {
		$target = home_url( '/' );
		if ( is_singular() ) {
			$target = (string) get_permalink( get_queried_object_id() );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$link = get_term_link( get_queried_object() );
			if ( ! is_wp_error( $link ) ) {
				$target = $link;
			}
		} elseif ( is_author() ) {
			$target = get_author_posts_url( get_queried_object_id() );
		} elseif ( is_post_type_archive() ) {
			$link = get_post_type_archive_link( (string) get_query_var( 'post_type' ) );
			$target = $link ? $link : $target;
		} elseif ( is_search() ) {
			$target = home_url( '/?s=' . rawurlencode( get_search_query() ) );
		}
		wp_safe_redirect( $target ? $target : home_url( '/' ), 301, 'SEO Suite' );
		exit;
	}

	public function redirects() {
		if ( is_admin() || is_preview() ) {
			return;
		}
		$o = $this->o;

		if ( is_feed() ) {
			$kill = false;
			if ( is_comment_feed() ) {
				$kill = is_singular() ? $o['remove_feed_post_comments'] : $o['remove_feed_global_comments'];
			} elseif ( is_author() ) {
				$kill = $o['remove_feed_authors'];
			} elseif ( is_category() ) {
				$kill = $o['remove_feed_categories'];
			} elseif ( is_tag() ) {
				$kill = $o['remove_feed_tags'];
			} elseif ( is_tax() ) {
				$kill = $o['remove_feed_custom_taxonomies'];
			} elseif ( is_post_type_archive() ) {
				$kill = $o['remove_feed_post_types'];
			} elseif ( is_search() ) {
				$kill = $o['remove_feed_search'];
			} elseif ( ! is_singular() ) {
				$kill = $o['remove_feed_global'];
			}
			if ( $kill ) {
				$this->redirect_feed_to_html();
			}
		}

		if ( ! is_user_logged_in() && 'GET' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( $o['clean_campaign_tracking_urls'] ) {
				$this->clean_campaign_urls();
			}
			if ( $o['clean_permalinks'] ) {
				$this->clean_unknown_params();
			}
		}

		if ( $o['redirect_search_pretty_urls'] && is_search() && get_option( 'permalink_structure' ) ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( false !== strpos( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/search/' ) ) {
				wp_safe_redirect( home_url( '/?s=' . rawurlencode( get_search_query() ) ), 301, 'SEO Suite' );
				exit;
			}
		}
	}

	private function current_url_parts() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return array( (string) wp_parse_url( $uri, PHP_URL_PATH ), (string) wp_parse_url( $uri, PHP_URL_QUERY ) );
	}

	/** The full address of a request path. The path already holds the folder WordPress is installed in. */
	private static function absolute( $path ) {
		$base = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $base && 0 === stripos( $path . '/', $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		return home_url( '/' . ltrim( (string) $path, '/' ) );
	}

	private function clean_campaign_urls() {
		list( $path, $query ) = $this->current_url_parts();
		if ( '' === $query ) {
			return;
		}
		parse_str( $query, $vars );
		$utm = array();
		foreach ( $vars as $k => $v ) {
			if ( 0 === strpos( (string) $k, 'utm_' ) ) {
				$utm[ $k ] = $v;
				unset( $vars[ $k ] );
			}
		}
		if ( ! $utm ) {
			return;
		}
		$url = self::absolute( $path ) . ( $vars ? '?' . http_build_query( $vars ) : '' ) . '#' . http_build_query( $utm );
		wp_safe_redirect( $url, 301, 'SEO Suite' );
		exit;
	}

	private function clean_unknown_params() {
		if ( ! get_option( 'permalink_structure' ) || is_search() ) {
			return;
		}
		list( $path, $query ) = $this->current_url_parts();
		if ( '' === $query ) {
			return;
		}
		global $wp;
		$allowed = array_merge( (array) $wp->public_query_vars, array( 'p', 'page_id', 'paged', 'preview', 's', 'cpage' ) );
		$allowed = apply_filters( 'seo_suite_allowed_query_vars', $allowed );
		parse_str( $query, $vars );
		$clean = array();
		foreach ( $vars as $k => $v ) {
			if ( in_array( (string) $k, $allowed, true ) || preg_match( self::KEEP, (string) $k ) ) {
				$clean[ $k ] = $v;
			}
		}
		if ( count( $clean ) === count( $vars ) ) {
			return;
		}
		wp_safe_redirect( self::absolute( $path ) . ( $clean ? '?' . http_build_query( $clean ) : '' ), 301, 'SEO Suite' );
		exit;
	}

	/** Trim, strip emoji and spammy patterns from internal search queries. */
	public function clean_search( $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}
		$orig = wp_unslash( (string) $query->get( 's' ) ); // WordPress adds slashes to it.
		$s    = $orig;
		$o    = $this->o;

		if ( $o['search_cleanup_emoji'] ) {
			$s = preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $s );
		}
		if ( $o['search_cleanup_patterns'] ) {
			$s = preg_replace( '#(?:https?://|www\.)\S+#i', '', $s );
			$s = preg_replace( '/[\\\\{}<>\x00-\x1F]/u', '', $s );
		}
		if ( $o['search_cleanup'] ) {
			$limit = max( 10, (int) $o['search_character_limit'] );
			if ( mb_strlen( $s ) > $limit ) {
				$s = mb_substr( $s, 0, $limit );
			}
		}
		$s = trim( preg_replace( '/\s+/u', ' ', $s ) );

		if ( $s !== trim( $orig ) ) {
			$target = '' === $s ? home_url( '/' ) : home_url( '/?s=' . rawurlencode( $s ) );
			wp_safe_redirect( $target, 301, 'SEO Suite' );
			exit;
		}
	}
}
