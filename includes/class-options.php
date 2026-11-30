<?php
/**
 * Options storage. One option row (seo_suite_options) holding named sections.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Options {

	const KEY = 'seo_suite_options';

	/** Sections holding one entry per post type / taxonomy. */
	const MAP_SECTIONS = array( 'content_types', 'taxonomies' );

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		static $defaults = null;
		if ( null === $defaults ) {
			$defaults = require SEO_SUITE_DIR . 'includes/config/defaults.php';
		}
		return $defaults;
	}

	/** Make sure the option exists with every default present. */
	public static function ensure() {
		$saved  = get_option( self::KEY, array() );
		$merged = self::merge( is_array( $saved ) ? $saved : array() );
		if ( $saved !== $merged ) {
			update_option( self::KEY, $merged, true );
		}
		self::$cache = null;
	}

	/** Merge saved values onto defaults, dropping unknown sections/keys. */
	private static function merge( array $saved ) {
		$out = array();
		foreach ( self::defaults() as $section => $defaults ) {
			if ( in_array( $section, self::MAP_SECTIONS, true ) ) {
				$out[ $section ] = isset( $saved[ $section ] ) && is_array( $saved[ $section ] ) ? $saved[ $section ] : array();
				continue;
			}
			$values = isset( $saved[ $section ] ) && is_array( $saved[ $section ] ) ? $saved[ $section ] : array();
			$out[ $section ] = array();
			foreach ( $defaults as $key => $default ) {
				$out[ $section ][ $key ] = array_key_exists( $key, $values ) ? $values[ $key ] : $default;
			}
		}
		return $out;
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::KEY, array() );
			self::$cache = self::merge( is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	public static function section( $section ) {
		$all = self::all();
		return isset( $all[ $section ] ) ? $all[ $section ] : array();
	}

	public static function get( $section, $key, $fallback = null ) {
		$all = self::all();
		return isset( $all[ $section ][ $key ] ) ? $all[ $section ][ $key ] : $fallback;
	}

	public static function enabled( $key ) {
		return (bool) self::get( 'site_features', $key, false );
	}

	/**
	 * Update one section with sanitized values.
	 *
	 * @param string $section Section id.
	 * @param array  $values  Raw values keyed by field key.
	 * @return array|\WP_Error Saved section values.
	 */
	public static function update_section( $section, array $values ) {
		$defaults = self::defaults();
		if ( in_array( $section, self::MAP_SECTIONS, true ) ) {
			return self::update_map_section( $section, $values );
		}
		if ( ! isset( $defaults[ $section ] ) ) {
			return new \WP_Error( 'seo_suite_unknown_section', __( 'Unknown settings section.', 'seo-suite' ), array( 'status' => 404 ) );
		}

		$all = self::all();
		$old = $all[ $section ];
		$new = $old;

		foreach ( $values as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults[ $section ] ) ) {
				continue;
			}
			$new[ $key ] = Settings_Schema::sanitize( $section, $key, $value, $defaults[ $section ][ $key ] );
		}

		$all[ $section ] = $new;
		update_option( self::KEY, $all, true );
		self::$cache = null;

		/**
		 * Fires after a settings section is saved.
		 *
		 * @param string $section Section id.
		 * @param array  $new     New values.
		 * @param array  $old     Old values.
		 */
		do_action( 'seo_suite_options_updated', $section, $new, $old );

		return $new;
	}

	/* ---- per post type / taxonomy settings ---------------------------------- */

	public static function post_type_defaults( $post_type ) {
		return array(
			'title'               => '%%title%% %%page%% %%sep%% %%sitename%%',
			'description'         => '',
			'noindex'             => false,
			'include_in_sitemap'  => true,
			'display_metabox'     => true,
			'schema_page_type'    => '',
			'schema_article_type' => 'post' === $post_type ? 'Article' : 'None',
			'archive_title'       => '%%pt_plural%% Archive %%page%% %%sep%% %%sitename%%',
			'archive_description' => '',
			'archive_noindex'     => false,
		);
	}

	public static function taxonomy_defaults( $taxonomy ) {
		return array(
			'title'           => '%%term_title%% Archives %%page%% %%sep%% %%sitename%%',
			'description'     => '',
			'noindex'         => 'post_format' === $taxonomy,
			'include_in_sitemap' => true,
			'display_metabox' => true,
		);
	}

	public static function post_type( $post_type ) {
		$all   = self::section( 'content_types' );
		$entry = isset( $all[ $post_type ] ) && is_array( $all[ $post_type ] ) ? $all[ $post_type ] : array();
		return array_merge( self::post_type_defaults( $post_type ), $entry );
	}

	public static function taxonomy( $taxonomy ) {
		$all   = self::section( 'taxonomies' );
		$entry = isset( $all[ $taxonomy ] ) && is_array( $all[ $taxonomy ] ) ? $all[ $taxonomy ] : array();
		return array_merge( self::taxonomy_defaults( $taxonomy ), $entry );
	}

	/** Public post types handled by the plugin (attachments have their own settings). */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		return array_values( $types );
	}

	public static function taxonomies() {
		return array_values( get_taxonomies( array( 'public' => true ), 'names' ) );
	}

	private static function update_map_section( $section, array $values ) {
		$valid = 'content_types' === $section ? self::post_types() : self::taxonomies();
		$all   = self::all();
		$old   = $all[ $section ];
		$new   = $old;

		foreach ( $values as $slug => $entry ) {
			if ( ! in_array( $slug, $valid, true ) || ! is_array( $entry ) ) {
				continue;
			}
			$current        = isset( $new[ $slug ] ) && is_array( $new[ $slug ] ) ? $new[ $slug ] : array();
			$new[ $slug ]   = array_merge( $current, Settings_Schema::sanitize_entry( $section, $slug, $entry ) );
		}

		$all[ $section ] = $new;
		update_option( self::KEY, $all, true );
		self::$cache = null;
		do_action( 'seo_suite_options_updated', $section, $new, $old );
		return $new;
	}

	/** Replace every section (used by import). Unknown data is ignored. */
	public static function replace_all( array $data ) {
		foreach ( array_keys( self::defaults() ) as $section ) {
			if ( isset( $data[ $section ] ) && is_array( $data[ $section ] ) ) {
				$result = self::update_section( $section, $data[ $section ] );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}
		return self::all();
	}
}
