<?php
/**
 * Post and term meta access. Every key is stored as "_seo_{key}".
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Meta {

	const PREFIX = '_seo_';

	/** key => type. */
	public static function schema() {
		return array(
			'title'            => 'template',
			'metadesc'         => 'template',
			'focuskw'          => 'text',
			'kw_synonyms'      => 'text',
			'extra_kw'         => 'json',
			'canonical'        => 'url',
			'noindex'          => 'tri',
			'sitemap_exclude'  => 'flag',
			'nofollow'         => 'flag',
			'noarchive'        => 'flag',
			'noimageindex'     => 'flag',
			'nosnippet'        => 'flag',
			'breadcrumb_title' => 'text',
			'cornerstone'      => 'flag',
			'og_title'         => 'template',
			'og_desc'          => 'template',
			'og_image'         => 'url',
			'og_image_id'      => 'int',
			'tw_title'         => 'template',
			'tw_desc'          => 'template',
			'tw_image'         => 'url',
			'tw_image_id'      => 'int',
			'schema_page'      => 'text',
			'schema_article'   => 'text',
			'primary_category' => 'int',
			'seo_score'        => 'score',
			'readability_score' => 'score',
			'inclusive_score'  => 'score',
			'title_score'      => 'score',
			'desc_score'       => 'score',
			'u_facebook'       => 'url',
			'u_twitter'        => 'text',
			'u_instagram'      => 'url',
			'u_linkedin'       => 'url',
		);
	}

	public static function sanitize( $key, $value ) {
		$types = self::schema();
		$type  = isset( $types[ $key ] ) ? $types[ $key ] : 'text';
		switch ( $type ) {
			case 'template':
				return Text::template( $value );
			case 'url':
				return esc_url_raw( trim( (string) $value ) );
			case 'int':
				return absint( $value );
			case 'score':
				return '' === (string) $value ? '' : max( 0, min( 100, (int) $value ) );
			case 'flag':
				return filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ? '1' : '';
			case 'tri':
				$value = (string) $value;
				return in_array( $value, array( '1', '2' ), true ) ? $value : '';
			case 'json':
				$arr = is_array( $value ) ? $value : json_decode( (string) $value, true );
				if ( ! is_array( $arr ) ) {
					return '';
				}
				$clean = array();
				foreach ( array_slice( $arr, 0, 4 ) as $row ) {
					if ( is_array( $row ) && ! empty( $row['keyword'] ) ) {
						$clean[] = array(
							'keyword'  => sanitize_text_field( $row['keyword'] ),
							'synonyms' => isset( $row['synonyms'] ) ? sanitize_text_field( $row['synonyms'] ) : '',
						);
					}
				}
				return $clean ? wp_json_encode( $clean ) : '';
			case 'text':
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/* Posts ---------------------------------------------------------------- */

	public static function post( $post_id, $key, $default = '' ) {
		$v = get_post_meta( $post_id, self::PREFIX . $key, true );
		return ( '' === $v || false === $v || null === $v ) ? $default : $v;
	}

	public static function set_post( $post_id, $key, $value ) {
		$value = self::sanitize( $key, $value );
		if ( '' === $value ) {
			delete_post_meta( $post_id, self::PREFIX . $key );
		} else {
			// WordPress removes one level of slashes, also those inside JSON.
			update_post_meta( $post_id, self::PREFIX . $key, is_string( $value ) ? wp_slash( $value ) : $value );
		}
	}

	/* Terms ---------------------------------------------------------------- */

	public static function term( $term_id, $key, $default = '' ) {
		$v = get_term_meta( $term_id, self::PREFIX . $key, true );
		return ( '' === $v || false === $v || null === $v ) ? $default : $v;
	}

	public static function set_term( $term_id, $key, $value ) {
		$value = self::sanitize( $key, $value );
		if ( '' === $value ) {
			delete_term_meta( $term_id, self::PREFIX . $key );
		} else {
			// WordPress removes one level of slashes, also those inside JSON.
			update_term_meta( $term_id, self::PREFIX . $key, is_string( $value ) ? wp_slash( $value ) : $value );
		}
	}

	/* Users ---------------------------------------------------------------- */

	public static function user( $user_id, $key, $default = '' ) {
		$v = get_user_meta( $user_id, self::PREFIX . $key, true );
		return ( '' === $v || false === $v || null === $v ) ? $default : $v;
	}

	public static function set_user( $user_id, $key, $value ) {
		$value = self::sanitize( $key, $value );
		if ( '' === $value ) {
			delete_user_meta( $user_id, self::PREFIX . $key );
		} else {
			// WordPress removes one level of slashes, also those inside JSON.
			update_user_meta( $user_id, self::PREFIX . $key, is_string( $value ) ? wp_slash( $value ) : $value );
		}
	}

	/** All editable keys that the metabox/term form may submit. */
	public static function editable_keys() {
		return array_values( array_diff( array_keys( self::schema() ), array() ) );
	}
}
