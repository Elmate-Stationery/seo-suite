<?php
/**
 * REST helpers for the editor: keyphrase usage, related posts and insights.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Indexables\Prominent_Words;
use SEO_Suite\Meta;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Editor_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function can_edit( \WP_REST_Request $req ) {
		$id = (int) $req->get_param( 'post_id' );
		return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' );
	}

	public function routes() {
		register_rest_route(
			self::NS,
			'/editor/keyphrase-usage',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'keyphrase_usage' ),
				'permission_callback' => array( $this, 'can_edit' ),
			)
		);
		register_rest_route(
			self::NS,
			'/editor/insights',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'insights' ),
				'permission_callback' => array( $this, 'can_edit' ),
			)
		);
	}

	public function keyphrase_usage( \WP_REST_Request $req ) {
		global $wpdb;
		$kw   = trim( sanitize_text_field( (string) $req->get_param( 'keyphrase' ) ) );
		$self = (int) $req->get_param( 'post_id' );
		if ( '' === $kw ) {
			return rest_ensure_response( array( 'count' => 0, 'posts' => array() ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND LOWER(pm.meta_value) = %s AND pm.post_id <> %d AND p.post_status NOT IN ('trash','auto-draft') LIMIT 5",
				Meta::PREFIX . 'focuskw',
				mb_strtolower( $kw ),
				$self
			)
		);
		$posts = array();
		foreach ( $ids as $id ) {
			$posts[] = array(
				'id'    => (int) $id,
				'title' => wp_strip_all_tags( get_the_title( (int) $id ) ),
				'edit'  => get_edit_post_link( (int) $id, 'raw' ),
			);
		}
		return rest_ensure_response( array( 'count' => count( $posts ), 'posts' => $posts ) );
	}

	public function insights( \WP_REST_Request $req ) {
		$body    = $req->get_json_params();
		$content = isset( $body['content'] ) ? (string) $body['content'] : '';
		$title   = isset( $body['title'] ) ? sanitize_text_field( $body['title'] ) : '';
		$post_id = isset( $body['post_id'] ) ? (int) $body['post_id'] : 0;

		$words   = Prominent_Words::compute( $content, $title, 20 );
		$related = Prominent_Words::related( $words, $post_id, 8 );
		return rest_ensure_response(
			array(
				'words'   => array_slice( array_keys( $words ), 0, 10 ),
				'reading' => Text::reading_minutes( $content ),
				'count'   => Text::word_count( $content ),
				'related' => $related,
			)
		);
	}
}
