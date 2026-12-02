<?php
/**
 * Headless support, schema aggregation endpoint and /schemamap.xml.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Technical;

use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Head;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Options;
use SEO_Suite\Schema\Graph;

defined( 'ABSPATH' ) || exit;

final class Headless {

	const NS  = 'seo-suite/v1';
	const VAR = 'seo_schemamap';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'init', array( $this, 'rewrites' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'serve_map' ), 0 );
		if ( Options::enabled( 'enable_headless_rest_endpoints' ) ) {
			add_action( 'rest_api_init', array( $this, 'register_fields' ) );
		}
	}

	public function rewrites() {
		add_rewrite_rule( '^schemamap\.xml$', 'index.php?' . self::VAR . '=1', 'top' );
	}

	public function query_vars( $vars ) {
		$vars[] = self::VAR;
		return $vars;
	}

	public function routes() {
		if ( Options::enabled( 'enable_headless_rest_endpoints' ) ) {
			register_rest_route(
				self::NS,
				'/head',
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'head' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'url'     => array( 'type' => 'string' ),
						'post_id' => array( 'type' => 'integer' ),
						'term_id' => array( 'type' => 'integer' ),
					),
				)
			);
		}
		if ( Options::enabled( 'enable_schema_aggregation' ) ) {
			register_rest_route(
				self::NS,
				'/schema/(?P<type>[a-z0-9_\-]+)',
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'schema_page' ),
					'permission_callback' => '__return_true',
					'args'                => array( 'page' => array( 'type' => 'integer', 'default' => 1 ) ),
				)
			);
		}
	}

	/** Head data for one URL / post / term. */
	private function data_for( array $ctx ) {
		$social = Meta_Resolver::social( $ctx );
		return array(
			'title'       => Meta_Resolver::title( $ctx ),
			'description' => Meta_Resolver::description_or_fallback( $ctx ),
			'canonical'   => Meta_Resolver::canonical( $ctx ),
			'robots'      => Meta_Resolver::robots( $ctx ),
			'og'          => $social['og'],
			'twitter'     => $social['twitter'],
			'schema'      => Graph::build( $ctx ),
			'html'        => Head::html( $ctx ),
		);
	}

	/** Only what any visitor may open. */
	private static function viewable( $post ) {
		return $post && is_post_publicly_viewable( $post );
	}

	public function head( \WP_REST_Request $req ) {
		$ctx = null;
		if ( $req['post_id'] ) {
			$post = get_post( (int) $req['post_id'] );
			if ( self::viewable( $post ) ) {
				$ctx = Context::for_post( $post );
			}
		} elseif ( $req['term_id'] ) {
			$term = get_term( (int) $req['term_id'] );
			if ( $term && ! is_wp_error( $term ) && is_taxonomy_viewable( $term->taxonomy ) ) {
				$ctx = Context::for_term( $term );
			}
		} elseif ( $req['url'] ) {
			$url = esc_url_raw( (string) $req['url'] );
			if ( trailingslashit( $url ) === trailingslashit( home_url() ) && 'page' !== get_option( 'show_on_front' ) ) {
				$ctx = array_merge( Context::blank(), array( 'type' => 'home' ) );
			} else {
				$id = url_to_postid( $url );
				if ( $id && self::viewable( get_post( $id ) ) ) {
					$ctx = Context::for_post( $id );
				}
			}
		}
		if ( ! $ctx ) {
			return new \WP_Error( 'seo_suite_not_found', __( 'No public content found for that request.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $this->data_for( $ctx ) );
	}

	/** Adds `seo_suite` to REST post responses. */
	public function register_fields() {
		foreach ( Options::post_types() as $pt ) {
			register_rest_field(
				$pt,
				'seo_suite',
				array(
					'get_callback' => function ( $obj ) {
						$post = get_post( (int) $obj['id'] );
						if ( ! $post || 'publish' !== $post->post_status ) {
							return null;
						}
						return $this->data_for( Context::for_post( $post ) );
					},
					'schema'       => array( 'type' => 'object', 'context' => array( 'view' ) ),
				)
			);
		}
	}

	public function schema_page( \WP_REST_Request $req ) {
		$type = (string) $req['type'];
		if ( ! in_array( $type, Options::post_types(), true ) ) {
			return new \WP_Error( 'seo_suite_bad_type', __( 'Unknown content type.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$per   = 50;
		$q     = new \WP_Query(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'posts_per_page' => $per,
				'paged'          => max( 1, (int) $req['page'] ),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'has_password'   => false,
			)
		);
		$items = array();
		foreach ( $q->posts as $post ) {
			$ctx = Context::for_post( $post );
			if ( ! Meta_Resolver::robots( $ctx )['index'] ) {
				continue;
			}
			$items[] = array(
				'url'    => get_permalink( $post ),
				'schema' => Graph::build( $ctx ),
			);
		}
		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-TotalPages', (int) $q->max_num_pages );
		return $response;
	}

	public function serve_map() {
		if ( ! get_query_var( self::VAR ) ) {
			return;
		}
		if ( ! Options::enabled( 'enable_schema_aggregation' ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<schemamap xmlns="https://schemamap.org/schemas/0.1">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( Options::post_types() as $pt ) {
			$count = (int) wp_count_posts( $pt )->publish;
			$pages = max( 1, (int) ceil( $count / 50 ) );
			for ( $i = 1; $i <= $pages && $count; $i++ ) {
				echo '<schema><loc>' . esc_url( add_query_arg( 'page', $i, rest_url( self::NS . '/schema/' . $pt ) ) ) . "</loc></schema>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '</schemamap>';
		exit;
	}
}
