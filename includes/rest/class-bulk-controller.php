<?php
/**
 * REST API for the bulk editor.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Capabilities;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Indexables\Builder;
use SEO_Suite\Meta;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Bulk_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function permission() {
		return current_user_can( Capabilities::BULK );
	}

	public function routes() {
		register_rest_route( self::NS, '/bulk', array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => array( $this, 'permission' ) ) );
		register_rest_route( self::NS, '/bulk/(?P<id>\d+)', array( 'methods' => 'POST', 'callback' => array( $this, 'update' ), 'permission_callback' => array( $this, 'permission' ) ) );
	}

	public function index( \WP_REST_Request $r ) {
		$pt = sanitize_key( (string) $r['post_type'] );
		if ( ! in_array( $pt, Options::post_types(), true ) ) {
			$pt = 'post';
		}
		$q = new \WP_Query(
			array(
				'post_type'      => $pt,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 20,
				'paged'          => max( 1, (int) $r['page'] ),
				's'              => sanitize_text_field( (string) $r['search'] ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$items = array();
		foreach ( $q->posts as $post ) {
			$ctx     = Context::for_post( $post );
			$items[] = array(
				'id'        => $post->ID,
				'title'     => wp_strip_all_tags( get_the_title( $post ) ),
				'status'    => $post->post_status,
				'edit'      => get_edit_post_link( $post->ID, 'raw' ),
				'url'       => get_permalink( $post ),
				'seo_title' => Meta::post( $post->ID, 'title' ),
				'metadesc'  => Meta::post( $post->ID, 'metadesc' ),
				'focuskw'   => Meta::post( $post->ID, 'focuskw' ),
				'preview'   => Meta_Resolver::title( $ctx ),
				'can_edit'  => current_user_can( 'edit_post', $post->ID ),
			);
		}
		$response = rest_ensure_response( array( 'items' => $items, 'total' => (int) $q->found_posts, 'pages' => (int) $q->max_num_pages ) );
		return $response;
	}

	public function update( \WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		$body = (array) $r->get_json_params();
		foreach ( array( 'seo_title' => 'title', 'metadesc' => 'metadesc', 'focuskw' => 'focuskw' ) as $in => $key ) {
			if ( array_key_exists( $in, $body ) ) {
				Meta::set_post( $id, $key, $body[ $in ] );
			}
		}
		Builder::build_post( $id );
		do_action( 'seo_suite_content_changed', $id );
		return rest_ensure_response(
			array(
				'saved'   => true,
				'preview' => Meta_Resolver::title( Context::for_post( $id ) ),
			)
		);
	}
}
