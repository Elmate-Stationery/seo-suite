<?php
/**
 * Extracts links from post content into seo_links and maintains link counts.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Indexables;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Link_Tracker {

	/** @return array<int,array{url:string,type:string,target:int}> */
	public static function extract( $html ) {
		if ( '' === trim( (string) $html ) ) {
			return array();
		}
		preg_match_all( '/<a\s[^>]*href\s*=\s*(["\'])(.*?)\1/is', $html, $m );
		$links = array();

		foreach ( $m[2] as $href ) {
			$href = trim( html_entity_decode( $href ) );
			if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto|tel|javascript|sms):#i', $href ) ) {
				continue;
			}
			if ( 0 === strpos( $href, '//' ) ) {
				$href = set_url_scheme( $href );
			} elseif ( '/' === $href[0] ) {
				$href = home_url( $href );
			} elseif ( ! preg_match( '#^https?://#i', $href ) ) {
				continue;
			}
			$internal = self::is_own( $href );
			$links[]  = array(
				'url'    => $href,
				'type'   => $internal ? 'internal' : 'external',
				'target' => $internal ? (int) url_to_postid( $href ) : 0,
			);
		}
		return $links;
	}

	/** This website, with or without www. */
	public static function is_own( $url ) {
		$strip = static function ( $u ) {
			return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
		};
		$host = $strip( $url );
		return '' !== $host && $host === $strip( home_url() );
	}

	public static function process( \WP_Post $post ) {
		global $wpdb;
		$links_t = Database::table( 'links' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$old_targets = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT target_post_id FROM `{$links_t}` WHERE post_id = %d AND target_post_id > 0", $post->ID ) );
		$wpdb->delete( $links_t, array( 'post_id' => $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$own = Repository::find( 'post', $post->ID );
		$internal_count = 0;
		$new_targets    = array();

		foreach ( self::extract( $post->post_content ) as $link ) {
			$target_ix = 0;
			if ( $link['target'] ) {
				$t = Repository::find( 'post', $link['target'] );
				$target_ix = $t ? (int) $t['id'] : 0;
				$new_targets[] = $link['target'];
			}
			if ( 'internal' === $link['type'] ) {
				++$internal_count;
			}
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$links_t,
				array(
					'url'                 => mb_substr( $link['url'], 0, 255 ),
					'post_id'             => $post->ID,
					'target_post_id'      => $link['target'],
					'type'                => $link['type'],
					'indexable_id'        => $own ? (int) $own['id'] : null,
					'target_indexable_id' => $target_ix ? $target_ix : null,
				)
			);
		}

		if ( $own ) {
			$wpdb->update( Database::table( 'indexables' ), array( 'link_count' => $internal_count ), array( 'id' => (int) $own['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		self::refresh_incoming( array_unique( array_merge( array_map( 'intval', $old_targets ), $new_targets ) ) );
	}

	public static function remove_post( $post_id ) {
		global $wpdb;
		$links_t = Database::table( 'links' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$targets = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT target_post_id FROM `{$links_t}` WHERE post_id = %d AND target_post_id > 0", $post_id ) );
		$wpdb->delete( $links_t, array( 'post_id' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::refresh_incoming( array_map( 'intval', $targets ) );
	}

	/** Recompute every incoming link count in one query. */
	public static function refresh_all() {
		global $wpdb;
		$links_t = Database::table( 'links' );
		$ix_t    = Database::table( 'indexables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE `{$ix_t}` i LEFT JOIN ( SELECT l.target_post_id AS id, COUNT(DISTINCT l.post_id) AS n FROM `{$links_t}` l INNER JOIN {$wpdb->posts} p ON p.ID = l.post_id AND p.post_status = 'publish' WHERE l.type = 'internal' AND l.target_post_id > 0 AND l.post_id <> l.target_post_id GROUP BY l.target_post_id ) c ON c.id = i.object_id SET i.incoming_link_count = COALESCE( c.n, 0 ) WHERE i.object_type = 'post'" );
	}

	/** Recompute incoming_link_count for the given post ids. Only published pages count: a draft passes no link to anyone. */
	public static function refresh_incoming( array $post_ids ) {
		global $wpdb;
		$links_t = Database::table( 'links' );
		$ix_t    = Database::table( 'indexables' );
		foreach ( $post_ids as $id ) {
			if ( ! $id ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT l.post_id) FROM `{$links_t}` l INNER JOIN {$wpdb->posts} p ON p.ID = l.post_id AND p.post_status = 'publish' WHERE l.target_post_id = %d AND l.type = 'internal' AND l.post_id <> %d", $id, $id ) );
			$wpdb->update( $ix_t, array( 'incoming_link_count' => $count ), array( 'object_type' => 'post', 'object_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
