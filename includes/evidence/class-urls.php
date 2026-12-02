<?php
/**
 * Finds out which page or category an address belongs to, including its variants.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\Database;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Urls {

	/** Parameters that never change what a page is. */
	const NOISE = '/^(utm_.*|gclid|gbraid|wbraid|fbclid|msclkid|srsltid|yclid|dclid|mc_(cid|eid)|_gl|_ga|ref|source|campaign|replytocom|share|amp|noamp|add-to-cart|orderby|variant|attribute_.*)$/i';

	/** One spelling for an address: lower-case host, no fragment, no tracking parameters. */
	public static function normalise( $url ) {
		$p = wp_parse_url( trim( (string) $url ) );
		if ( ! is_array( $p ) || empty( $p['host'] ) ) {
			return '';
		}
		$path = isset( $p['path'] ) ? $p['path'] : '/';
		$path = preg_replace( '#/(amp|feed|page/\d+|comment-page-\d+)/?$#i', '/', $path );
		$path = preg_replace( '#/index\.php$#i', '/', $path );
		$args = array();
		if ( ! empty( $p['query'] ) ) {
			parse_str( $p['query'], $raw );
			foreach ( $raw as $k => $v ) {
				if ( is_scalar( $v ) && ! preg_match( self::NOISE, (string) $k ) ) {
					$args[ $k ] = $v;
				}
			}
			ksort( $args );
		}
		$scheme = isset( $p['scheme'] ) ? strtolower( $p['scheme'] ) : 'https';
		return $scheme . '://' . strtolower( $p['host'] ) . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) . ( '' === $path ? '/' : $path ) . ( $args ? '?' . http_build_query( $args ) : '' );
	}

	public static function hash( $url ) {
		return md5( self::normalise( $url ) );
	}

	/** Same page, ignoring scheme, www and the last slash. */
	public static function same( $a, $b ) {
		return '' !== self::key( $a ) && self::key( $a ) === self::key( $b );
	}

	private static function key( $url ) {
		$n = preg_replace( '#^https?://(www\.)?#', '', self::normalise( $url ) );
		$q = strpos( $n, '?' );
		return false === $q ? rtrim( $n, '/' ) : rtrim( substr( $n, 0, $q ), '/' ) . substr( $n, $q );
	}

	public static function is_own( $url ) {
		$strip = static function ( $u ) {
			return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
		};
		return $strip( $url ) === $strip( home_url() );
	}

	/** @return array{0:string,1:int} type (post|term|home|'') and ID */
	public static function map( $url ) {
		$n = self::normalise( $url );
		if ( '' === $n || ! self::is_own( $n ) ) {
			return array( '', 0 );
		}
		if ( self::same( $n, home_url( '/' ) ) ) {
			$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			return $front ? array( 'post', $front ) : array( 'home', 0 );
		}
		$hit = self::from_index( $n );
		if ( ! $hit && false !== strpos( $n, '?' ) && ! preg_match( '/[?&](p|page_id|s|cat|tag|post_type|product_cat)=/', $n ) ) {
			$hit = self::from_index( strtok( $n, '?' ) );
		}
		if ( $hit ) {
			return $hit;
		}
		$id = (int) url_to_postid( $n );
		if ( $id && 'publish' === get_post_status( $id ) ) {
			return array( 'post', $id );
		}
		return self::term_of( $n );
	}

	private static function from_index( $n ) {
		global $wpdb;
		$path  = preg_replace( '#^https?://[^/]+#', '', $n );
		$home  = preg_replace( '#^(https?://[^/]+).*$#', '$1', home_url( '/' ) );
		$tries = array();
		foreach ( array( $path, untrailingslashit( $path ), trailingslashit( $path ) ) as $p ) {
			$tries[] = md5( $home . $p );
		}
		$tries = array_values( array_unique( $tries ) );
		$t     = Database::table( 'indexables' );
		$in    = implode( ',', array_fill( 0, count( $tries ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT object_type, object_id, object_sub_type, post_status FROM `{$t}` WHERE permalink_hash IN ({$in}) AND object_type IN ('post','term') LIMIT 1", $tries ) );
		if ( ! $row || ( 'post' === $row->object_type && 'publish' !== $row->post_status ) ) {
			return null;
		}
		return array( $row->object_type, (int) $row->object_id );
	}

	private static function term_of( $n ) {
		$path = trim( (string) wp_parse_url( $n, PHP_URL_PATH ), '/' );
		$slug = sanitize_title( basename( $path ) );
		if ( '' === $slug ) {
			return array( '', 0 );
		}
		$terms = get_terms( array( 'taxonomy' => Options::taxonomies(), 'slug' => $slug, 'hide_empty' => false, 'number' => 10 ) );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
			$link = get_term_link( $t );
			if ( ! is_wp_error( $link ) && self::same( $link, strtok( $n, '?' ) ) ) {
				return array( 'term', (int) $t->term_id );
			}
		}
		return array( '', 0 );
	}

	/** Public address of an object, '' when it has none. */
	public static function of( $type, $id ) {
		if ( 'post' === $type || 'image' === $type ) {
			$u = get_permalink( (int) $id );
			return $u ? (string) $u : '';
		}
		if ( 'term' === $type ) {
			$t = get_term( (int) $id );
			$u = $t && ! is_wp_error( $t ) ? get_term_link( $t ) : '';
			return is_wp_error( $u ) ? '' : (string) $u;
		}
		return 'home' === $type ? home_url( '/' ) : '';
	}

	/** @return array{title:string,url:string,edit:string,kind:string} */
	public static function describe( $type, $id ) {
		$out = array( 'title' => __( '(deleted)', 'seo-suite' ), 'url' => self::of( $type, $id ), 'edit' => '', 'kind' => $type );
		if ( ( 'post' === $type || 'image' === $type ) && get_post( $id ) ) {
			$out['title'] = wp_strip_all_tags( get_the_title( $id ) );
			$out['kind']  = 'image' === $type ? 'image' : get_post_type( $id );
			$out['edit']  = current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id, 'raw' ) : '';
		} elseif ( 'term' === $type ) {
			$t = get_term( (int) $id );
			if ( $t && ! is_wp_error( $t ) ) {
				$out['title'] = wp_strip_all_tags( $t->name );
				$out['kind']  = $t->taxonomy;
				$out['edit']  = current_user_can( 'edit_term', $t->term_id ) ? (string) get_edit_term_link( $t->term_id, $t->taxonomy ) : '';
			}
		} elseif ( 'home' === $type ) {
			$out['title'] = __( 'Home page', 'seo-suite' );
		}
		return $out;
	}

	/** Can the current user edit this object? */
	public static function can_edit( $type, $id ) {
		if ( 'term' === $type ) {
			return current_user_can( 'edit_term', (int) $id );
		}
		return ( 'post' === $type || 'image' === $type ) && current_user_can( 'edit_post', (int) $id );
	}
}
