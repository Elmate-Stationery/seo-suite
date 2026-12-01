<?php
/**
 * Data access for seo_indexables and related tables.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Indexables;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Repository {

	/** Longest text of the short columns. */
	const LENGTHS = array(
		'title'                 => 400,
		'breadcrumb_title'      => 400,
		'twitter_title'         => 400,
		'open_graph_title'      => 400,
		'primary_focus_keyword' => 191,
		'twitter_image_id'      => 191,
		'open_graph_image_id'   => 191,
		'schema_page_type'      => 64,
		'schema_article_type'   => 64,
	);

	public static function find( $object_type, $object_id ) {
		global $wpdb;
		$table = Database::table( 'indexables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE object_type = %s AND object_id = %d LIMIT 1", $object_type, $object_id ), ARRAY_A );
	}

	/** Insert or update, returns the indexable id. */
	public static function upsert( $object_type, $object_id, array $data ) {
		global $wpdb;
		$table = Database::table( 'indexables' );
		$now   = current_time( 'mysql', true );
		// The database refuses the whole row when one value is too long for its column.
		foreach ( self::LENGTHS as $column => $max ) {
			if ( isset( $data[ $column ] ) && mb_strlen( (string) $data[ $column ] ) > $max ) {
				$data[ $column ] = mb_substr( (string) $data[ $column ], 0, $max );
			}
		}
		$data['object_type'] = $object_type;
		$data['object_id']   = (int) $object_id;
		$data['updated_at']  = $now;
		$data['blog_id']     = get_current_blog_id();

		$existing = self::find( $object_type, $object_id );
		if ( $existing ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $existing['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return (int) $existing['id'];
		}
		$data['created_at'] = $now;
		$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	public static function delete( $object_type, $object_id ) {
		global $wpdb;
		$row = self::find( $object_type, $object_id );
		if ( ! $row ) {
			return;
		}
		$id = (int) $row['id'];
		$wpdb->delete( Database::table( 'indexables' ), array( 'id' => $id ) );                       // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Database::table( 'indexable_hierarchy' ), array( 'indexable_id' => $id ) );    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Database::table( 'prominent_words' ), array( 'indexable_id' => $id ) );        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function set_hierarchy( $indexable_id, array $ancestor_object_ids, $object_type ) {
		global $wpdb;
		$h = Database::table( 'indexable_hierarchy' );
		$wpdb->delete( $h, array( 'indexable_id' => (int) $indexable_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$depth = 1;
		foreach ( $ancestor_object_ids as $ancestor ) {
			$anc = self::find( $object_type, $ancestor );
			if ( $anc ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$h,
					array(
						'indexable_id' => (int) $indexable_id,
						'ancestor_id'  => (int) $anc['id'],
						'depth'        => $depth,
						'blog_id'      => get_current_blog_id(),
					)
				);
			}
			++$depth;
		}
	}

	public static function set_primary_terms( $post_id, array $map ) {
		global $wpdb;
		$t = Database::table( 'primary_terms' );
		$wpdb->delete( $t, array( 'post_id' => (int) $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $map as $taxonomy => $term_id ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t,
				array(
					'post_id'  => (int) $post_id,
					'term_id'  => (int) $term_id,
					'taxonomy' => $taxonomy,
					'blog_id'  => get_current_blog_id(),
				)
			);
		}
	}

	/** Posts that can have an indexable. */
	public static function post_statuses() {
		return array( 'publish', 'draft', 'pending', 'private', 'future' );
	}

	public static function post_ids( $offset, $limit ) {
		$q = new \WP_Query(
			array(
				'post_type'              => \SEO_Suite\Options::post_types(),
				'post_status'            => self::post_statuses(),
				'posts_per_page'         => (int) $limit,
				'offset'                 => (int) $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'suppress_filters'       => true,
			)
		);
		return array( $q->posts, (int) $q->found_posts );
	}

	public static function indexed_counts() {
		global $wpdb;
		$table = Database::table( 'indexables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT object_type, COUNT(*) AS c FROM `{$table}` GROUP BY object_type", OBJECT_K );
		return array(
			'post' => isset( $rows['post'] ) ? (int) $rows['post']->c : 0,
			'term' => isset( $rows['term'] ) ? (int) $rows['term']->c : 0,
		);
	}
}
