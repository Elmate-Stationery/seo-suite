<?php
/**
 * Who wrote a field: a person, the agent, an import, or nobody yet.
 *
 * The agent remembers a hash of every value it wrote. A value that no longer matches was edited by a person,
 * so anything that cannot be proven to be the agent's own text counts as human.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Ownership {

	const META = '_seo_ai_own';

	/** Alt text belongs to the image, everything else to the page. */
	private static function holder( $key, $post_id ) {
		return 0 === strpos( $key, 'alt:' ) ? (int) substr( $key, 4 ) : (int) $post_id;
	}

	private static function all( $id, $type = 'post' ) {
		$raw = 'term' === $type ? get_term_meta( $id, self::META, true ) : get_post_meta( $id, self::META, true );
		$arr = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		return is_array( $arr ) ? $arr : array();
	}

	/** @return string empty|ai|imported|human */
	public static function state( $key, $post_id, $value = null, $type = 'post' ) {
		$value = null === $value ? Applier::current( $key, $post_id, $type ) : (string) $value;
		if ( '' === trim( $value ) ) {
			return 'empty';
		}
		$own = self::all( self::holder( $key, $post_id ), $type );
		if ( isset( $own[ $key ] ) ) {
			if ( md5( $value ) === $own[ $key ] ) {
				return 'ai';
			}
			if ( 'i:' . md5( $value ) === $own[ $key ] ) {
				return 'imported';
			}
		}
		return 'human';
	}

	public static function is_ai( $key, $post_id ) {
		return 'ai' === self::state( $key, $post_id );
	}

	/** Remember who wrote the current value. */
	public static function mark( $key, $post_id, $value, $who = 'ai', $type = 'post' ) {
		$id  = self::holder( $key, $post_id );
		$own = self::all( $id, $type );
		if ( 'human' === $who || '' === trim( (string) $value ) ) {
			if ( ! isset( $own[ $key ] ) ) {
				return;
			}
			unset( $own[ $key ] );
		} else {
			$own[ $key ] = ( 'imported' === $who ? 'i:' : '' ) . md5( (string) $value );
		}
		if ( 'term' === $type ) {
			if ( $own ) {
				update_term_meta( $id, self::META, wp_slash( wp_json_encode( $own ) ) );
			} else {
				delete_term_meta( $id, self::META );
			}
		} elseif ( $own ) {
			update_post_meta( $id, self::META, wp_slash( wp_json_encode( $own ) ) );
		} else {
			delete_post_meta( $id, self::META );
		}
	}
}
