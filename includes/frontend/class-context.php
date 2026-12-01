<?php
/**
 * Describes what the current request (or a given object) is, for titles, meta and schema.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Frontend;

defined( 'ABSPATH' ) || exit;

final class Context {

	/** @var array|null */
	private static $cache = null;

	public static function reset() {
		self::$cache = null;
	}

	public static function blank() {
		return array(
			'type'      => 'other',
			'post'      => null,
			'term'      => null,
			'user'      => null,
			'post_type' => '',
			'is_front'  => false,
			'paged'     => 1,
		);
	}

	public static function current() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$c = self::blank();

		$paged = (int) get_query_var( 'paged' );
		if ( ! $paged ) {
			$paged = (int) get_query_var( 'page' );
		}
		$c['paged'] = max( 1, $paged );

		if ( is_404() ) {
			$c['type'] = '404';
		} elseif ( is_search() ) {
			$c['type'] = 'search';
		} elseif ( is_front_page() && is_home() ) {
			$c['type'] = 'home';
		} elseif ( is_home() ) {
			$o = get_queried_object();
			if ( $o instanceof \WP_Post ) {
				$c['type']      = 'post';
				$c['post']      = $o;
				$c['post_type'] = $o->post_type;
			} else {
				$c['type'] = 'home';
			}
		} elseif ( is_singular() ) {
			$o = get_queried_object();
			if ( $o instanceof \WP_Post ) {
				$c['type']      = 'post';
				$c['post']      = $o;
				$c['post_type'] = $o->post_type;
				$c['is_front']  = is_front_page();
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$o = get_queried_object();
			if ( $o instanceof \WP_Term ) {
				$c['type'] = 'term';
				$c['term'] = $o;
			}
		} elseif ( is_post_type_archive() ) {
			$pt              = get_query_var( 'post_type' );
			$c['type']       = 'archive';
			$c['post_type']  = is_array( $pt ) ? reset( $pt ) : $pt;
		} elseif ( is_author() ) {
			$o = get_queried_object();
			if ( $o instanceof \WP_User ) {
				$c['type'] = 'author';
				$c['user'] = $o;
			}
		} elseif ( is_date() ) {
			$c['type'] = 'date';
		}

		self::$cache = $c;
		return $c;
	}

	/** The text of a page with a password must not be shown anywhere else. */
	public static function has_password( $post ) {
		return $post && '' !== (string) $post->post_password;
	}

	public static function for_post( $post ) {
		$post = get_post( $post );
		$c    = self::blank();
		if ( $post ) {
			$c['type']      = 'post';
			$c['post']      = $post;
			$c['post_type'] = $post->post_type;
			$c['is_front']  = ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID );
		}
		return $c;
	}

	public static function for_term( $term ) {
		$c = self::blank();
		if ( $term instanceof \WP_Term ) {
			$c['type'] = 'term';
			$c['term'] = $term;
		}
		return $c;
	}

	public static function for_user( $user ) {
		$c = self::blank();
		if ( $user instanceof \WP_User ) {
			$c['type'] = 'author';
			$c['user'] = $user;
		}
		return $c;
	}
}
