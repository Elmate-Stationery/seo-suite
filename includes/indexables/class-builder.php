<?php
/**
 * Builds indexable rows (denormalised SEO data) from posts and terms.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Indexables;

use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Primary_Term;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Builder {

	private static function flag( $value ) {
		return '1' === (string) $value ? 1 : null;
	}

	private static function nn( $value ) {
		return '' === (string) $value ? null : $value;
	}

	public static function build_post( $post_id, $with_extras = true ) {
		$post = get_post( $post_id );
		if ( ! $post || 'auto-draft' === $post->post_status || wp_is_post_revision( $post ) ) {
			return 0;
		}
		if ( ! in_array( $post->post_type, Options::post_types(), true ) ) {
			return 0;
		}

		$ctx    = Context::for_post( $post );
		$robots = Meta_Resolver::robots( $ctx );
		$permalink = get_permalink( $post );
		$locale = get_locale();

		$data = array(
			'permalink'                      => $permalink,
			'permalink_hash'                 => md5( (string) $permalink ),
			'object_sub_type'                => $post->post_type,
			'author_id'                      => (int) $post->post_author,
			'post_parent'                    => (int) $post->post_parent,
			'title'                          => self::nn( Meta::post( $post->ID, 'title' ) ),
			'description'                    => self::nn( Meta::post( $post->ID, 'metadesc' ) ),
			'breadcrumb_title'               => self::nn( Meta::post( $post->ID, 'breadcrumb_title' ) ),
			'post_status'                    => $post->post_status,
			'is_public'                      => ( 'publish' === $post->post_status && $robots['index'] ) ? 1 : 0,
			'is_protected'                   => $post->post_password ? 1 : 0,
			'canonical'                      => self::nn( Meta::post( $post->ID, 'canonical' ) ),
			'primary_focus_keyword'          => self::nn( Meta::post( $post->ID, 'focuskw' ) ),
			'primary_focus_keyword_score'    => self::nn( Meta::post( $post->ID, 'seo_score' ) ),
			'readability_score'              => self::nn( Meta::post( $post->ID, 'readability_score' ) ),
			'inclusive_language_score'       => self::nn( Meta::post( $post->ID, 'inclusive_score' ) ),
			'seo_title_score'                => self::nn( Meta::post( $post->ID, 'title_score' ) ),
			'meta_description_score'         => self::nn( Meta::post( $post->ID, 'desc_score' ) ),
			'is_cornerstone'                 => '1' === Meta::post( $post->ID, 'cornerstone' ) ? 1 : 0,
			'is_robots_noindex'              => '1' === Meta::post( $post->ID, 'noindex' ) ? 1 : ( '2' === Meta::post( $post->ID, 'noindex' ) ? 0 : null ),
			'is_robots_nofollow'             => self::flag( Meta::post( $post->ID, 'nofollow' ) ),
			'is_robots_noarchive'            => self::flag( Meta::post( $post->ID, 'noarchive' ) ),
			'is_robots_noimageindex'         => self::flag( Meta::post( $post->ID, 'noimageindex' ) ),
			'is_robots_nosnippet'            => self::flag( Meta::post( $post->ID, 'nosnippet' ) ),
			'twitter_title'                  => self::nn( Meta::post( $post->ID, 'tw_title' ) ),
			'twitter_description'            => self::nn( Meta::post( $post->ID, 'tw_desc' ) ),
			'twitter_image'                  => self::nn( Meta::post( $post->ID, 'tw_image' ) ),
			'twitter_image_id'               => self::nn( Meta::post( $post->ID, 'tw_image_id' ) ),
			'open_graph_title'               => self::nn( Meta::post( $post->ID, 'og_title' ) ),
			'open_graph_description'         => self::nn( Meta::post( $post->ID, 'og_desc' ) ),
			'open_graph_image'               => self::nn( Meta::post( $post->ID, 'og_image' ) ),
			'open_graph_image_id'            => self::nn( Meta::post( $post->ID, 'og_image_id' ) ),
			'schema_page_type'               => self::nn( Meta::post( $post->ID, 'schema_page' ) ),
			'schema_article_type'            => self::nn( Meta::post( $post->ID, 'schema_article' ) ),
			'language'                       => substr( $locale, 0, 2 ),
			'region'                         => strlen( $locale ) > 3 ? substr( $locale, 3, 2 ) : null,
			'estimated_reading_time_minutes' => Text::reading_minutes( $post->post_content ),
			'version'                        => 1,
		);

		$id = Repository::upsert( 'post', $post->ID, $data );

		if ( $with_extras && $id ) {
			// Hierarchy for hierarchical types.
			if ( is_post_type_hierarchical( $post->post_type ) ) {
				Repository::set_hierarchy( $id, array_values( get_post_ancestors( $post ) ), 'post' );
			}
			// Primary terms.
			$map = array();
			foreach ( Primary_Term::taxonomies_for( $post->post_type ) as $tax ) {
				$tid = Primary_Term::id( $post->ID, $tax );
				if ( $tid ) {
					$map[ $tax ] = $tid;
				}
			}
			Repository::set_primary_terms( $post->ID, $map );

			// Prominent words and links for published content.
			if ( Options::enabled( 'enable_link_suggestions' ) || Options::enabled( 'enable_metabox_insights' ) ) {
				Prominent_Words::store( $id, Prominent_Words::compute( $post->post_content, $post->post_title ) );
				global $wpdb;
				$wpdb->update( \SEO_Suite\Database::table( 'indexables' ), array( 'prominent_words_version' => Prominent_Words::VERSION ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			if ( Options::enabled( 'enable_text_link_counter' ) ) {
				Link_Tracker::process( $post );
			}
		}
		return $id;
	}

	public static function build_term( $term_id, $taxonomy = '' ) {
		$term = get_term( $term_id, $taxonomy ? $taxonomy : '' );
		if ( ! $term || is_wp_error( $term ) || ! in_array( $term->taxonomy, Options::taxonomies(), true ) ) {
			return 0;
		}
		$link   = get_term_link( $term );
		$link   = is_wp_error( $link ) ? '' : $link;
		$robots = Meta_Resolver::robots( Context::for_term( $term ) );
		$locale = get_locale();

		$data = array(
			'permalink'              => $link,
			'permalink_hash'         => md5( (string) $link ),
			'object_sub_type'        => $term->taxonomy,
			'title'                  => self::nn( Meta::term( $term->term_id, 'title' ) ),
			'description'            => self::nn( Meta::term( $term->term_id, 'metadesc' ) ),
			'breadcrumb_title'       => self::nn( Meta::term( $term->term_id, 'breadcrumb_title' ) ),
			'is_public'              => $robots['index'] ? 1 : 0,
			'canonical'              => self::nn( Meta::term( $term->term_id, 'canonical' ) ),
			'primary_focus_keyword'  => self::nn( Meta::term( $term->term_id, 'focuskw' ) ),
			'primary_focus_keyword_score' => self::nn( Meta::term( $term->term_id, 'seo_score' ) ),
			'readability_score'      => self::nn( Meta::term( $term->term_id, 'readability_score' ) ),
			'is_robots_noindex'      => '1' === Meta::term( $term->term_id, 'noindex' ) ? 1 : ( '2' === Meta::term( $term->term_id, 'noindex' ) ? 0 : null ),
			'is_robots_nofollow'     => self::flag( Meta::term( $term->term_id, 'nofollow' ) ),
			'is_robots_noarchive'    => self::flag( Meta::term( $term->term_id, 'noarchive' ) ),
			'twitter_title'          => self::nn( Meta::term( $term->term_id, 'tw_title' ) ),
			'twitter_description'    => self::nn( Meta::term( $term->term_id, 'tw_desc' ) ),
			'twitter_image'          => self::nn( Meta::term( $term->term_id, 'tw_image' ) ),
			'open_graph_title'       => self::nn( Meta::term( $term->term_id, 'og_title' ) ),
			'open_graph_description' => self::nn( Meta::term( $term->term_id, 'og_desc' ) ),
			'open_graph_image'       => self::nn( Meta::term( $term->term_id, 'og_image' ) ),
			'open_graph_image_id'    => self::nn( Meta::term( $term->term_id, 'og_image_id' ) ),
			'language'               => substr( $locale, 0, 2 ),
			'region'                 => strlen( $locale ) > 3 ? substr( $locale, 3, 2 ) : null,
			'version'                => 1,
		);
		$id = Repository::upsert( 'term', $term->term_id, $data );

		if ( $id && Options::enabled( 'enable_text_link_counter' ) ) {
			Link_Tracker::process_term( $term );
		}
		if ( $id && is_taxonomy_hierarchical( $term->taxonomy ) ) {
			Repository::set_hierarchy( $id, array_values( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ), 'term' );
		}
		return $id;
	}

	/** Index one batch of posts; returns [processed, total]. */
	public static function batch_posts( $offset, $limit ) {
		list( $ids, $total ) = Repository::post_ids( $offset, $limit );
		foreach ( $ids as $id ) {
			self::build_post( $id );
		}
		return array( count( $ids ), $total );
	}

	public static function batch_terms( $offset, $limit ) {
		$taxes = Options::taxonomies();
		$terms = get_terms(
			array(
				'taxonomy'   => $taxes,
				'hide_empty' => false,
				'number'     => (int) $limit,
				'offset'     => (int) $offset,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
				'fields'     => 'ids',
			)
		);
		$total = (int) wp_count_terms( array( 'taxonomy' => $taxes, 'hide_empty' => false ) );
		$done  = 0;
		if ( is_array( $terms ) ) {
			foreach ( $terms as $tid ) {
				self::build_term( $tid );
				++$done;
			}
		}
		return array( $done, $total );
	}
}
