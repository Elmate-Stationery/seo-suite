<?php
/**
 * REST API: settings, import/export and maintenance tools.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Rest;

use SEO_Suite\Capabilities;
use SEO_Suite\Database;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Settings_Controller {

	const NS = 'seo-suite/v1';

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function permission() {
		return current_user_can( Capabilities::MANAGE );
	}

	public function routes() {
		$perm = array( $this, 'permission' );

		register_rest_route(
			self::NS,
			'/settings',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_all' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/settings/(?P<section>[a-z0-9_]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'update_section' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'import' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/tools/reinstall-tables',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reinstall_tables' ),
				'permission_callback' => $perm,
			)
		);
	}

	public function get_all() {
		return rest_ensure_response( Options::all() );
	}

	public function update_section( \WP_REST_Request $request ) {
		$values = $request->get_json_params();
		if ( ! is_array( $values ) ) {
			return new \WP_Error( 'seo_suite_bad_body', __( 'Invalid request body.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$result = Options::update_section( (string) $request['section'], $values );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response(
			array(
				'saved'  => true,
				'values' => $result,
			)
		);
	}

	public function export() {
		return rest_ensure_response(
			array(
				'plugin'      => 'seo-suite',
				'version'     => SEO_SUITE_VERSION,
				'exported_at' => gmdate( 'c' ),
				'settings'    => Options::all(),
			)
		);
	}

	public function import( \WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || ! isset( $body['plugin'], $body['settings'] ) || 'seo-suite' !== $body['plugin'] || ! is_array( $body['settings'] ) ) {
			return new \WP_Error( 'seo_suite_bad_import', __( 'This is not a valid SEO Suite export file.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$result = Options::replace_all( $body['settings'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'imported' => true ) );
	}

	public function reinstall_tables() {
		Database::create_tables();
		return rest_ensure_response(
			array(
				'ok'     => true,
				'tables' => Database::status(),
			)
		);
	}
}
