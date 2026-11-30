<?php
/**
 * Primary term per post/taxonomy (used by breadcrumbs, variables and schema).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Primary_Term {

	const META = '_seo_primary_term_';

	/** Stored term id if valid and still attached to the post. */
	public static function id( $post_id, $taxonomy = 'category' ) {
		$id = (int) get_post_meta( $post_id, self::META . $taxonomy, true );
		if ( $id && has_term( $id, $taxonomy, $post_id ) ) {
			return $id;
		}
		return 0;
	}

	/** Primary term or, when none is chosen, the first attached term. */
	public static function term( $post_id, $taxonomy = 'category' ) {
		$id = self::id( $post_id, $taxonomy );
		if ( $id ) {
			$term = get_term( $id, $taxonomy );
			return ( $term && ! is_wp_error( $term ) ) ? $term : null;
		}
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return null;
		}
		usort(
			$terms,
			static function ( $a, $b ) {
				return $a->term_id - $b->term_id;
			}
		);
		return reset( $terms );
	}

	public static function set( $post_id, $taxonomy, $term_id ) {
		$term_id = absint( $term_id );
		if ( $term_id && has_term( $term_id, $taxonomy, $post_id ) ) {
			update_post_meta( $post_id, self::META . $taxonomy, $term_id );
		} else {
			delete_post_meta( $post_id, self::META . $taxonomy );
		}
	}

	/** Hierarchical public taxonomies where a primary term makes sense. */
	public static function taxonomies_for( $post_type ) {
		$out = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( $tax->public && $tax->hierarchical && 'post_format' !== $tax->name ) {
				$out[] = $tax->name;
			}
		}
		return $out;
	}
}
