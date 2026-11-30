<?php
/**
 * Minimal MCP (Model Context Protocol) server over HTTP so an external AI agent can read SEO data
 * and propose changes. Proposals are never applied here: they wait in the review queue.
 *
 * Auth is standard WordPress REST auth (use an Application Password with HTTP Basic auth).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Admin\Menu;
use SEO_Suite\Capabilities;
use SEO_Suite\Meta;

defined( 'ABSPATH' ) || exit;

final class Mcp {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes() {
		register_rest_route(
			self::NS,
			'/mcp',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	public function permission() {
		if ( ! Settings::get( 'enable_mcp' ) ) {
			return new \WP_Error( 'seo_suite_mcp_off', __( 'The agent endpoint is switched off in the AI Agent settings.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		return current_user_can( Capabilities::MANAGE ) ? true : new \WP_Error( 'rest_forbidden', __( 'Authentication required.', 'seo-suite' ), array( 'status' => 401 ) );
	}

	private static function rpc( $id, array $payload ) {
		return new \WP_REST_Response( array_merge( array( 'jsonrpc' => '2.0', 'id' => $id ), $payload ), 200 );
	}

	private static function error( $id, $code, $message ) {
		return self::rpc( $id, array( 'error' => array( 'code' => $code, 'message' => $message ) ) );
	}

	public function handle( \WP_REST_Request $request ) {
		$msg = $request->get_json_params();
		if ( ! is_array( $msg ) || ! isset( $msg['method'] ) || ! is_string( $msg['method'] ) ) {
			return self::error( null, -32700, 'Invalid JSON-RPC request' );
		}
		if ( ! array_key_exists( 'id', $msg ) ) {
			return new \WP_REST_Response( null, 202 ); // Notification.
		}
		$id     = $msg['id'];
		$params = isset( $msg['params'] ) && is_array( $msg['params'] ) ? $msg['params'] : array();

		switch ( $msg['method'] ) {
			case 'initialize':
				return self::rpc(
					$id,
					array(
						'result' => array(
							'protocolVersion' => isset( $params['protocolVersion'] ) && is_string( $params['protocolVersion'] ) ? $params['protocolVersion'] : '2025-03-26',
							'capabilities'    => array( 'tools' => new \stdClass() ),
							'serverInfo'      => array( 'name' => 'seo-suite', 'version' => SEO_SUITE_VERSION ),
						),
					)
				);
			case 'ping':
				return self::rpc( $id, array( 'result' => new \stdClass() ) );
			case 'tools/list':
				return self::rpc( $id, array( 'result' => array( 'tools' => self::tools() ) ) );
			case 'tools/call':
				$name = isset( $params['name'] ) ? (string) $params['name'] : '';
				$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
				$out  = $this->call( $name, $args );
				if ( null === $out ) {
					return self::error( $id, -32602, 'Unknown tool' );
				}
				$is_err = is_wp_error( $out );
				$data   = $is_err ? array( 'error' => $out->get_error_message() ) : $out;
				return self::rpc(
					$id,
					array(
						'result' => array(
							'content' => array( array( 'type' => 'text', 'text' => wp_json_encode( $data ) ) ),
							'isError' => $is_err,
						),
					)
				);
		}
		return self::error( $id, -32601, 'Method not found' );
	}

	private static function tools() {
		$obj = static function ( array $props, array $req = array() ) {
			return array( 'type' => 'object', 'properties' => $props ? $props : new \stdClass(), 'required' => $req );
		};
		return array(
			array(
				'name'        => 'list_pages_needing_seo',
				'description' => 'List published pages, posts and products whose SEO title, meta description, keyphrase or image alt text are missing or weak.',
				'inputSchema' => $obj( array( 'limit' => array( 'type' => 'integer', 'description' => 'Max results (1-50, default 20)' ) ) ),
			),
			array(
				'name'        => 'get_page_seo',
				'description' => 'Get the current SEO fields, images and a text excerpt of one page.',
				'inputSchema' => $obj( array( 'post_id' => array( 'type' => 'integer' ) ), array( 'post_id' ) ),
			),
			array(
				'name'        => 'propose_seo_changes',
				'description' => 'Propose SEO changes for a page. Nothing is published: the proposal waits for human approval in the SEO Suite review queue. SEO title max ~45-60 chars, meta description 120-155 chars.',
				'inputSchema' => $obj(
					array(
						'post_id'          => array( 'type' => 'integer' ),
						'seo_title'        => array( 'type' => 'string' ),
						'meta_description' => array( 'type' => 'string' ),
						'focus_keyphrase'  => array( 'type' => 'string' ),
						'image_alts'       => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'id' => array( 'type' => 'integer' ), 'alt' => array( 'type' => 'string' ) ) ) ),
					),
					array( 'post_id' )
				),
			),
			array(
				'name'        => 'get_search_opportunities',
				'description' => 'Pages with many impressions but a low click-through rate (needs Search Console to be connected).',
				'inputSchema' => $obj( array() ),
			),
			array(
				'name'        => 'list_pending_proposals',
				'description' => 'Proposals currently waiting in the review queue.',
				'inputSchema' => $obj( array() ),
			),
		);
	}

	/** @return array|\WP_Error|null Null when the tool does not exist. */
	private function call( $name, array $a ) {
		switch ( $name ) {
			case 'list_pages_needing_seo':
				$limit = max( 1, min( 50, isset( $a['limit'] ) ? (int) $a['limit'] : 20 ) );
				$types = Settings::post_types();
				if ( ! $types ) {
					return array( 'pages' => array() );
				}
				$posts = get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'modified', 'order' => 'DESC', 'suppress_filters' => true ) );
				$out   = array();
				foreach ( $posts as $p ) {
					$needs = Optimizer::allowed( $p ) ? Optimizer::needs( $p ) : array();
					if ( $needs ) {
						$out[] = array( 'post_id' => $p->ID, 'title' => wp_strip_all_tags( $p->post_title ), 'url' => get_permalink( $p ), 'type' => $p->post_type, 'needs' => $needs );
					}
					if ( count( $out ) >= $limit ) {
						break;
					}
				}
				return array( 'pages' => $out );

			case 'get_page_seo':
				$p = get_post( isset( $a['post_id'] ) ? (int) $a['post_id'] : 0 );
				if ( ! $p || ! current_user_can( 'edit_post', $p->ID ) ) {
					return new \WP_Error( 'seo_suite_forbidden', 'Page not found or not editable.' );
				}
				$images = array();
				foreach ( Optimizer::images( $p, true ) as $img ) {
					$images[] = array( 'id' => $img['id'], 'file' => $img['file'], 'alt' => $img['alt'] );
				}
				return array(
					'post_id'          => $p->ID,
					'type'             => $p->post_type,
					'url'              => get_permalink( $p ),
					'title'            => wp_strip_all_tags( $p->post_title ),
					'seo_title'        => (string) Meta::post( $p->ID, 'title' ),
					'meta_description' => (string) Meta::post( $p->ID, 'metadesc' ),
					'focus_keyphrase'  => (string) Meta::post( $p->ID, 'focuskw' ),
					'images'           => $images,
					'text_excerpt'     => \SEO_Suite\Text::truncate( $p->post_content, 1500 ),
				);

			case 'propose_seo_changes':
				$p = get_post( isset( $a['post_id'] ) ? (int) $a['post_id'] : 0 );
				if ( ! $p || ! current_user_can( 'edit_post', $p->ID ) || ! Optimizer::allowed( $p, true ) ) {
					return new \WP_Error( 'seo_suite_forbidden', 'Page not found, not editable, or its content type is not enabled for the agent.' );
				}
				$changes = Optimizer::changes_from_data( $p, $a );
				if ( ! $changes ) {
					return new \WP_Error( 'seo_suite_nochange', 'No valid change: fields are empty, identical to the current values, or disabled in the AI Agent settings.' );
				}
				$open = Store::open_id( $p->ID );
				if ( $open ) {
					Store::update( $open, array( 'status' => 'skipped', 'note' => 'Replaced by a newer proposal.' ) );
				}
				$id = Store::insert( $p->ID, 'pending', 'mcp', array( 'items' => $changes, 'rationale' => 'Proposed by an external agent.' ) );
				return array( 'proposal_id' => $id, 'changes' => count( $changes ), 'review_url' => Menu::url( 'ai-agent', array( 'tab' => 'review' ) ) );

			case 'get_search_opportunities':
				if ( ! Gsc::configured() ) {
					return new \WP_Error( 'seo_suite_gsc_off', 'Search Console is not connected.' );
				}
				$rows = Insights::opportunities();
				return is_wp_error( $rows ) ? $rows : array( 'pages' => array_slice( $rows, 0, 15 ) );

			case 'list_pending_proposals':
				list( $rows ) = Store::search( array( 'pending' ), 1, 20 );
				$out          = array();
				foreach ( $rows as $r ) {
					$out[] = array( 'id' => $r['id'], 'post_id' => $r['object_id'], 'title' => wp_strip_all_tags( get_the_title( $r['object_id'] ) ), 'items' => count( isset( $r['payload']['items'] ) ? $r['payload']['items'] : array() ), 'mode' => $r['run_mode'] );
				}
				return array( 'proposals' => $out );
		}
		return null;
	}
}
