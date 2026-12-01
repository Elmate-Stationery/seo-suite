<?php
/**
 * Replacement variables such as %%title%% and %%sitename%%.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Frontend;

use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Primary_Term;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Replace_Vars {

	public static function site_name() {
		$name = Options::get( 'site_basics', 'site_name', '' );
		return '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	public static function sep() {
		return (string) Options::get( 'site_basics', 'title_separator', '-' );
	}

	/** Replace all %%variables%% in a template. Unknown variables become empty. */
	public static function replace( $string, array $ctx = array() ) {
		$string = (string) $string;
		if ( false !== strpos( $string, '%%' ) ) {
			$string = preg_replace_callback(
				'/%%([a-zA-Z0-9_\-]+)%%/',
				static function ( $m ) use ( $ctx ) {
					return self::resolve( $m[1], $ctx );
				},
				$string
			);
		}
		return self::tidy( $string );
	}

	/** Collapse whitespace and remove orphaned separators left by empty variables. */
	private static function tidy( $s ) {
		$s   = trim( preg_replace( '/\s+/u', ' ', $s ) );
		$sep = self::sep();
		if ( '' !== $sep ) {
			$q = preg_quote( $sep, '/' );
			$s = preg_replace( '/(?:\s*' . $q . '\s+){2,}/u', ' ' . $sep . ' ', $s );
			$s = preg_replace( '/^\s*' . $q . '(?=\s|$)\s*/u', '', $s );
			$s = preg_replace( '/(?:^|\s)' . $q . '\s*$/u', '', $s );
		}
		return trim( $s );
	}

	private static function page_info( array $ctx ) {
		$paged = isset( $ctx['paged'] ) ? (int) $ctx['paged'] : 1;
		$total = 1;
		if ( ! empty( $ctx['post'] ) ) {
			$total = 1 + substr_count( $ctx['post']->post_content, '<!--nextpage-->' );
		} else {
			global $wp_query;
			if ( $wp_query && ! empty( $wp_query->max_num_pages ) ) {
				$total = max( 1, (int) $wp_query->max_num_pages );
			}
		}
		return array( $paged, $total );
	}

	private static function resolve( $name, array $ctx ) {
		$post = isset( $ctx['post'] ) ? $ctx['post'] : null;
		$term = isset( $ctx['term'] ) ? $ctx['term'] : null;
		$user = isset( $ctx['user'] ) ? $ctx['user'] : null;
		$type = isset( $ctx['type'] ) ? $ctx['type'] : '';

		switch ( $name ) {
			case 'sitename':
				return self::site_name();
			case 'sitedesc':
				return wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
			case 'sep':
				return self::sep();
			case 'title':
				if ( $post ) {
					return wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
				}
				return $term ? $term->name : '';
			case 'parent_title':
				if ( $post && $post->post_parent ) {
					return wp_specialchars_decode( get_the_title( $post->post_parent ), ENT_QUOTES );
				}
				return '';
			case 'excerpt':
				if ( ! $post ) {
					return '';
				}
				if ( Context::has_password( $post ) ) {
					return '';
				}
				return '' !== trim( $post->post_excerpt ) ? Text::plain( $post->post_excerpt ) : Text::truncate( $post->post_content, 156 );
			case 'excerpt_only':
				return $post && ! Context::has_password( $post ) ? Text::plain( $post->post_excerpt ) : '';
			case 'primary_category':
				if ( $post ) {
					$t = Primary_Term::term( $post->ID, 'category' );
					return $t ? $t->name : '';
				}
				return '';
			case 'category':
				return self::term_names( $post, 'category' );
			case 'tag':
				return self::term_names( $post, 'post_tag' );
			case 'date':
				if ( $post ) {
					return get_the_date( '', $post );
				}
				if ( 'date' === $type ) {
					return self::archive_date();
				}
				return '';
			case 'modified':
				return $post ? get_the_modified_date( '', $post ) : '';
			case 'post_year':
				return $post ? get_the_date( 'Y', $post ) : '';
			case 'post_month':
				return $post ? get_the_date( 'F', $post ) : '';
			case 'post_day':
				return $post ? get_the_date( 'j', $post ) : '';
			case 'id':
				return $post ? (string) $post->ID : '';
			case 'name':
				if ( $user ) {
					return $user->display_name;
				}
				return $post ? get_the_author_meta( 'display_name', $post->post_author ) : '';
			case 'userid':
				return $user ? (string) $user->ID : ( $post ? (string) $post->post_author : '');
			case 'user_description':
				return $user ? Text::plain( $user->description ) : '';
			case 'searchphrase':
				return get_search_query();
			case 'currentyear':
				return wp_date( 'Y' );
			case 'currentdate':
				return wp_date( get_option( 'date_format' ) );
			case 'currentmonth':
				return wp_date( 'F' );
			case 'currentday':
				return wp_date( 'j' );
			case 'currenttime':
				return wp_date( get_option( 'time_format' ) );
			case 'page':
				list( $paged, $total ) = self::page_info( $ctx );
				/* translators: 1: current page, 2: total pages. */
				return $paged > 1 ? sprintf( __( 'Page %1$d of %2$d', 'seo-suite' ), $paged, $total ) : '';
			case 'pagenumber':
				list( $paged ) = self::page_info( $ctx );
				return $paged > 1 ? (string) $paged : '';
			case 'pagetotal':
				list( , $total ) = self::page_info( $ctx );
				return $total > 1 ? (string) $total : '';
			case 'focuskw':
				if ( $post ) {
					return (string) Meta::post( $post->ID, 'focuskw' );
				}
				return $term ? (string) Meta::term( $term->term_id, 'focuskw' ) : '';
			case 'term_title':
				return $term ? $term->name : '';
			case 'term_description':
				return $term ? Text::plain( $term->description ) : '';
			case 'pt_single':
			case 'pt_plural':
				$pt  = isset( $ctx['post_type'] ) ? $ctx['post_type'] : '';
				$obj = $pt ? get_post_type_object( $pt ) : null;
				if ( ! $obj ) {
					return '';
				}
				return 'pt_single' === $name ? $obj->labels->singular_name : $obj->labels->name;
			case 'caption':
				return ( $post && 'attachment' === $post->post_type && ! Context::has_password( $post ) ) ? Text::plain( $post->post_excerpt ) : '';
			case 'archive_title':
				return wp_strip_all_tags( get_the_archive_title() );
			default:
				if ( 0 === strpos( $name, 'cf_' ) && $post ) {
					$v = get_post_meta( $post->ID, substr( $name, 3 ), true );
					return is_scalar( $v ) ? Text::plain( (string) $v ) : '';
				}
				if ( 0 === strpos( $name, 'ct_desc_' ) && $post ) {
					$terms = get_the_terms( $post->ID, substr( $name, 8 ) );
					return ( $terms && ! is_wp_error( $terms ) ) ? Text::plain( reset( $terms )->description ) : '';
				}
				if ( 0 === strpos( $name, 'ct_' ) && $post ) {
					return self::term_names( $post, substr( $name, 3 ) );
				}
		}
		return '';
	}

	private static function term_names( $post, $taxonomy ) {
		if ( ! $post || ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}
		$terms = get_the_terms( $post->ID, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}
		return implode( ', ', wp_list_pluck( $terms, 'name' ) );
	}

	private static function archive_date() {
		if ( is_day() ) {
			return get_the_date();
		}
		if ( is_month() ) {
			return get_the_date( 'F Y' );
		}
		return (string) get_query_var( 'year' );
	}
}
