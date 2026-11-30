<?php
/**
 * Breadcrumb trail builder and renderer.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Frontend;

use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Primary_Term;

defined( 'ABSPATH' ) || exit;

final class Breadcrumbs {

	/**
	 * @return array<int,array{text:string,url:string}> The last crumb has an empty URL when it is the current page.
	 */
	public static function trail( ?array $ctx = null ) {
		$ctx = $ctx ? $ctx : Context::current();
		$cfg = Options::section( 'breadcrumbs' );

		$crumbs   = array();
		$crumbs[] = array(
			'text' => $cfg['home_text'],
			'url'  => home_url( '/' ),
		);

		switch ( $ctx['type'] ) {
			case 'post':
				$post = $ctx['post'];
				if ( ! empty( $ctx['is_front'] ) ) {
					return array( array( 'text' => $cfg['home_text'], 'url' => '' ) );
				}
				$crumbs = array_merge( $crumbs, self::post_ancestors( $post, $cfg ) );
				$own    = Meta::post( $post->ID, 'breadcrumb_title' );
				$crumbs[] = array(
					'text' => '' !== $own ? $own : wp_strip_all_tags( get_the_title( $post ) ),
					'url'  => '',
				);
				break;

			case 'term':
				$term = $ctx['term'];
				$tax  = get_taxonomy( $term->taxonomy );
				if ( $tax && 'category' === $term->taxonomy && $cfg['display_blog_page'] ) {
					$blog = self::blog_crumb();
					if ( $blog ) {
						$crumbs[] = $blog;
					}
				}
				foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $anc_id ) {
					$anc = get_term( $anc_id, $term->taxonomy );
					if ( $anc && ! is_wp_error( $anc ) ) {
						$crumbs[] = array( 'text' => $anc->name, 'url' => get_term_link( $anc ) );
					}
				}
				$own      = Meta::term( $term->term_id, 'breadcrumb_title' );
				$crumbs[] = array( 'text' => '' !== $own ? $own : $term->name, 'url' => '' );
				break;

			case 'archive':
				$obj      = get_post_type_object( $ctx['post_type'] );
				$crumbs[] = array(
					'text' => trim( $cfg['archive_prefix'] . ' ' . ( $obj ? $obj->labels->name : '' ) ),
					'url'  => '',
				);
				break;

			case 'author':
				$crumbs[] = array(
					'text' => trim( $cfg['archive_prefix'] . ' ' . $ctx['user']->display_name ),
					'url'  => '',
				);
				break;

			case 'date':
				$crumbs[] = array(
					'text' => trim( $cfg['archive_prefix'] . ' ' . wp_strip_all_tags( get_the_archive_title() ) ),
					'url'  => '',
				);
				break;

			case 'search':
				$crumbs[] = array(
					'text' => trim( $cfg['search_prefix'] . ' "' . get_search_query() . '"' ),
					'url'  => '',
				);
				break;

			case '404':
				$crumbs[] = array( 'text' => $cfg['crumb_404'], 'url' => '' );
				break;

			case 'home':
				return array( array( 'text' => $cfg['home_text'], 'url' => '' ) );
		}

		/**
		 * Filter the breadcrumb trail.
		 *
		 * @param array $crumbs Crumbs: text + url.
		 * @param array $ctx    Request context.
		 */
		return apply_filters( 'seo_suite_breadcrumb_trail', $crumbs, $ctx );
	}

	private static function blog_crumb() {
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$blog_id = (int) get_option( 'page_for_posts' );
			if ( $blog_id ) {
				return array( 'text' => wp_strip_all_tags( get_the_title( $blog_id ) ), 'url' => get_permalink( $blog_id ) );
			}
		}
		return null;
	}

	private static function post_ancestors( \WP_Post $post, array $cfg ) {
		$out = array();
		$obj = get_post_type_object( $post->post_type );

		if ( 'post' === $post->post_type && $cfg['display_blog_page'] ) {
			$blog = self::blog_crumb();
			if ( $blog ) {
				$out[] = $blog;
			}
		} elseif ( $obj && $obj->has_archive ) {
			$link = get_post_type_archive_link( $post->post_type );
			if ( $link ) {
				$out[] = array( 'text' => $obj->labels->name, 'url' => $link );
			}
		}

		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $anc_id ) {
				$out[] = array( 'text' => wp_strip_all_tags( get_the_title( $anc_id ) ), 'url' => get_permalink( $anc_id ) );
			}
		} else {
			$taxes = Primary_Term::taxonomies_for( $post->post_type );
			if ( $taxes ) {
				$term = Primary_Term::term( $post->ID, $taxes[0] );
				if ( $term ) {
					foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $anc_id ) {
						$anc = get_term( $anc_id, $term->taxonomy );
						if ( $anc && ! is_wp_error( $anc ) ) {
							$out[] = array( 'text' => $anc->name, 'url' => get_term_link( $anc ) );
						}
					}
					$out[] = array( 'text' => $term->name, 'url' => get_term_link( $term ) );
				}
			}
		}
		return $out;
	}

	/** Render the trail as HTML. */
	public static function render( ?array $ctx = null ) {
		$trail = self::trail( $ctx );
		if ( count( $trail ) < 1 ) {
			return '';
		}
		$cfg  = Options::section( 'breadcrumbs' );
		$sep  = ' <span class="seo-breadcrumbs__sep" aria-hidden="true">' . esc_html( $cfg['separator'] ) . '</span> ';
		$last = count( $trail ) - 1;
		$out  = array();

		foreach ( $trail as $i => $crumb ) {
			if ( $i === $last || '' === $crumb['url'] ) {
				$text  = esc_html( $crumb['text'] );
				$text  = $cfg['bold_last'] ? '<strong>' . $text . '</strong>' : $text;
				$out[] = '<span class="seo-breadcrumbs__current" aria-current="page">' . $text . '</span>';
			} else {
				$out[] = '<span><a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['text'] ) . '</a></span>';
			}
		}

		$prefix = '' !== $cfg['prefix'] ? '<span class="seo-breadcrumbs__prefix">' . esc_html( $cfg['prefix'] ) . '</span> ' : '';
		return '<nav class="seo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'seo-suite' ) . '">' . $prefix . implode( $sep, $out ) . '</nav>';
	}
}
