<?php
/**
 * Free checks right after a change was written. They report, they never change anything.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\Database;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Frontend\Replace_Vars;
use SEO_Suite\Meta;

defined( 'ABSPATH' ) || exit;

final class Validator {

	public function register() {
		add_filter( 'seo_suite_ai_checks', array( $this, 'filter' ), 10, 4 );
	}

	public function filter( $checks, $type, $id, $items ) {
		$now = array();
		foreach ( $items as $i ) {
			$now[ $i['key'] ] = \SEO_Suite\AI\Applier::current( $i['key'], $id, $type );
		}
		return array_merge( $checks, self::check( $type, $id, $items, $now ) );
	}

	/**
	 * @param array $items Items that were just written (key, new, hash).
	 * @param array $now   key => value stored now.
	 * @return array[] key, level (ok|warn|error), text
	 */
	public static function check( $type, $id, array $items, array $now ) {
		$out = array();
		$add = static function ( $key, $level, $text ) use ( &$out ) {
			$out[] = array( 'key' => $key, 'level' => $level, 'text' => $text );
		};
		$ctx  = 'post' === $type ? Context::for_post( (int) $id ) : ( 'term' === $type ? Context::for_term( get_term( (int) $id ) ) : null );
		foreach ( $items as $i ) {
			$v = isset( $now[ $i['key'] ] ) ? (string) $now[ $i['key'] ] : '';
			if ( '' === trim( $v ) && '' !== trim( (string) $i['new'] ) && 'faq:append' !== $i['key'] ) {
				$add( $i['key'], 'error', __( 'The value is empty after saving. Another plugin may have removed it.', 'seo-suite' ) );
				continue;
			}
			if ( ! in_array( $i['key'], array( 'meta:title', 'meta:metadesc' ), true ) || ! $ctx ) {
				continue;
			}
			$is_title = 'meta:title' === $i['key'];
			$shown    = trim( wp_strip_all_tags( Replace_Vars::replace( $v, $ctx ) ) );
			$len      = mb_strlen( $shown );
			if ( false !== strpos( $shown, '%%' ) ) {
				$add( $i['key'], 'error', __( 'An unknown %%variable%% is left in the text.', 'seo-suite' ) );
			}
			if ( $is_title && ( $len < 15 || $len > 70 ) ) {
				/* translators: %d: characters */
				$add( $i['key'], 'warn', sprintf( __( 'The title has %d characters; Google usually shows about 50 to 60.', 'seo-suite' ), $len ) );
			} elseif ( ! $is_title && ( $len < 50 || $len > 170 ) ) {
				/* translators: %d: characters */
				$add( $i['key'], 'warn', sprintf( __( 'The description has %d characters; Google usually shows about 120 to 160.', 'seo-suite' ), $len ) );
			}
			$dup = self::duplicates( $is_title ? 'title' : 'description', $v, $type, $id );
			if ( $dup ) {
				/* translators: %d: pages */
				$add( $i['key'], 'warn', sprintf( __( 'The same text is used on %d other page(s).', 'seo-suite' ), $dup ) );
			}
			$kw = 'post' === $type ? (string) Meta::post( $id, 'focuskw' ) : '';
			if ( $is_title && '' !== $kw && false === mb_stripos( $shown, $kw ) ) {
				$add( $i['key'], 'warn', __( 'The focus keyphrase is not in the title word for word.', 'seo-suite' ) );
			}
			if ( $ctx && ! Meta_Resolver::robots( $ctx )['index'] ) {
				$add( $i['key'], 'warn', __( 'This page is set to noindex, so the text cannot appear in search results.', 'seo-suite' ) );
			}
		}
		return $out;
	}

	private static function duplicates( $col, $value, $type, $id ) {
		global $wpdb;
		if ( '' === trim( $value ) ) {
			return 0;
		}
		$t = Database::table( 'indexables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE {$col} = %s AND NOT ( object_type = %s AND object_id = %d ) AND ( object_type <> 'post' OR post_status = 'publish' )", $value, $type, (int) $id ) );
	}
}
