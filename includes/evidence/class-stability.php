<?php
/**
 * Protects pages that work and gives every change time to show its effect.
 *
 * Optional rewrites wait until the last change could be measured; protected pages need a reason. Technical fixes,
 * image texts and keyphrases are never held back.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Gsc;
use SEO_Suite\Database;
use SEO_Suite\Meta;

defined( 'ABSPATH' ) || exit;

final class Stability {

	/** Days a kind of change is left alone. */
	const DAYS = array(
		'title'   => 28,
		'links'   => 28,
		'content' => 56,
		'rewrite' => 90,
		'new'     => 90,
	);

	/** Extra days while waiting for Google to fetch the changed page. */
	const CRAWL_WAIT = 21;

	public function register() {
		add_filter( 'seo_suite_ai_hold', array( $this, 'filter_hold' ), 10, 5 );
		add_filter( 'seo_suite_ai_wait_until', array( $this, 'filter_wait' ), 10, 3 );
		add_action( 'seo_suite_ai_bundle', array( __CLASS__, 'bundle' ), 10, 4 );
	}

	public function filter_hold( $hold, $type, $id, $key, $filling ) {
		return $hold ? $hold : self::hold( $type, $id, array( $key ), $filling );
	}

	public function filter_wait( $until, $type, $id ) {
		$w = self::window( $type, $id );
		return $w ? $w['stable_until'] : $until;
	}

	private static function t() {
		return Database::table( 'item_state' );
	}

	/* State rows ------------------------------------------------------------ */

	public static function state( $type, $id ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE object_type = %s AND object_id = %d", $type, (int) $id ), ARRAY_A );
	}

	public static function save( $type, $id, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$row = self::state( $type, $id );
		if ( $row ) {
			$wpdb->update( self::t(), $fields, array( 'id' => (int) $row['id'] ) );
		} else {
			$wpdb->insert( self::t(), array_merge( array( 'object_type' => $type, 'object_id' => (int) $id ), $fields ) );
		}
		// phpcs:enable
	}

	/* Importance ------------------------------------------------------------ */

	/** @return array{level:int,why:string} 0 normal, 1 important, 2 protected by its results, 3 protected by a person. */
	public static function protection( $type, $id ) {
		$s = self::state( $type, $id );
		$l = $s ? (int) $s['protection'] : 0;
		$w = $s ? $s['protect_why'] : '';
		if ( $l < 1 && 'post' === $type && Meta::post( $id, 'cornerstone' ) ) {
			return array( 'level' => 1, 'why' => __( 'Cornerstone content', 'seo-suite' ) );
		}
		return array( 'level' => $l, 'why' => $w );
	}

	public static function important( $type, $id ) {
		return 'home' === $type || self::protection( $type, $id )['level'] > 0;
	}

	/** A person protects a page, or takes their own protection back. */
	public static function set_by_hand( $type, $id, $on, $why = '' ) {
		$why = mb_substr( trim( sanitize_text_field( (string) $why ) ), 0, 190 );
		self::save( $type, (int) $id, array( 'protection' => $on ? 3 : 0, 'protect_why' => $on ? ( '' !== $why ? $why : __( 'Protected by hand', 'seo-suite' ) ) : '' ) );
		Audit::log( 'protection', array( 'level' => $on ? 3 : 0, 'why' => $why ), $type, (int) $id );
		return self::protection( $type, $id );
	}

	/** Find the pages that already do well. Runs daily. Without enough Search Console data nothing is protected. */
	public static function refresh_protection() {
		global $wpdb;
		list( $s, $e )   = Stats::window( 90 );
		if ( ! Stats::covers( $s, $e ) ) {
			return 0;
		}
		list( $s1, $e1 ) = Stats::window( 28 );
		list( $s2, $e2 ) = Stats::window( 28, 28 );
		$all = Stats::objects( $s, $e );
		$a   = Stats::objects( $s1, $e1 );
		$b   = Stats::objects( $s2, $e2 );
		if ( is_wp_error( $all ) || is_wp_error( $a ) || is_wp_error( $b ) ) {
			return 0;
		}
		$clicks = array_filter( array_map( static function ( $o ) {
			return $o['clicks'];
		}, $all ) );
		arsort( $clicks );
		$top = array_slice( $clicks, 0, (int) ceil( count( $clicks ) * 0.1 ), true );
		$new = array();
		foreach ( $all as $k => $o ) {
			if ( 'home' === $o['type'] ) {
				continue;
			}
			$stable = isset( $a[ $k ], $b[ $k ] ) && $a[ $k ]['impressions'] >= 100 && $b[ $k ]['impressions'] >= 100 && $a[ $k ]['position'] <= 3.5 && $b[ $k ]['position'] <= 3.5;
			if ( isset( $top[ $k ] ) && $o['clicks'] >= 30 ) {
				/* translators: %d: clicks */
				$new[ $k ] = array( 2, sprintf( __( 'One of your strongest pages (%d clicks in 90 days)', 'seo-suite' ), $o['clicks'] ) );
			} elseif ( $stable ) {
				/* translators: %s: position */
				$new[ $k ] = array( 2, sprintf( __( 'Stable position %s for two months', 'seo-suite' ), number_format_i18n( $a[ $k ]['position'], 1 ) ) );
			}
		}
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( "SELECT object_type, object_id FROM `{$t}` WHERE protection = 2" ) as $r ) {
			if ( ! isset( $new[ $r->object_type . ':' . $r->object_id ] ) ) {
				self::save( $r->object_type, $r->object_id, array( 'protection' => 0, 'protect_why' => '' ) );
			}
		}
		foreach ( $new as $k => $v ) {
			list( $type, $id ) = explode( ':', $k );
			$old               = self::state( $type, $id );
			if ( $old && 3 === (int) $old['protection'] ) {
				continue; // Protected by a person: stays that way until a person removes it.
			}
			self::save( $type, (int) $id, array( 'protection' => $v[0], 'protect_why' => mb_substr( $v[1], 0, 190 ) ) );
		}
		return count( $new );
	}

	/* Windows --------------------------------------------------------------- */

	/** What kind of change a list of field keys is. */
	public static function strategy( array $keys ) {
		$out = 'minor';
		foreach ( $keys as $k ) {
			if ( in_array( $k, array( 'post:post_content', 'term:description' ), true ) ) {
				return 'rewrite';
			}
			if ( 'content:new' === $k ) {
				return 'new';
			}
			if ( 'content:expand' === $k || 'faq:append' === $k || 'post:post_excerpt' === $k ) {
				$out = 'content';
			} elseif ( in_array( $k, array( 'meta:title', 'meta:metadesc', 'post:post_title' ), true ) && 'content' !== $out ) {
				$out = 'title';
			} elseif ( 0 === strpos( $k, 'link:' ) && 'minor' === $out ) {
				$out = 'links';
			}
		}
		return $out;
	}

	public static function until( $applied, $strategy, $recrawled = null ) {
		if ( ! isset( self::DAYS[ $strategy ] ) ) {
			return null;
		}
		$start = $recrawled ? strtotime( $recrawled . ' UTC' ) : strtotime( $applied . ' UTC' ) + ( Gsc::configured() ? self::CRAWL_WAIT : 0 ) * DAY_IN_SECONDS;
		return gmdate( 'Y-m-d H:i:s', $start + self::DAYS[ $strategy ] * DAY_IN_SECONDS );
	}

	/** The change that is still being given time, or null. Steps within the same day belong to one change. */
	public static function window( $type, $id ) {
		global $wpdb;
		$t = Database::table( 'changes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, strategy, source, applied_at, recrawled_at, stable_until FROM `{$t}` WHERE object_type = %s AND object_id = %d AND stable_until > %s AND applied_at < %s AND reverted_at IS NULL ORDER BY stable_until DESC LIMIT 1", $type, (int) $id, gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), ARRAY_A );
	}

	/**
	 * May these fields be changed now?
	 *
	 * @param bool $filling All of the fields are empty today (a first text is never a rewrite).
	 * @return array{kind:string,until:string,text:string}|null Null when nothing speaks against it.
	 */
	public static function hold( $type, $id, array $keys, $filling = false ) {
		$strategy = self::strategy( $keys );
		if ( ! isset( self::DAYS[ $strategy ] ) ) {
			return null;
		}
		$w = self::window( $type, $id );
		if ( $w ) {
			$until = substr( $w['stable_until'], 0, 10 );
			return array(
				'kind'  => 'window',
				'until' => $until,
				/* translators: 1: date of the last change, 2: date */
				'text'  => sprintf( __( 'This page was changed on %1$s. Another change before %2$s would make it impossible to tell which one worked.', 'seo-suite' ), substr( $w['applied_at'], 0, 10 ), $until ),
			);
		}
		$p = self::protection( $type, $id );
		if ( $p['level'] >= 2 && ! $filling ) {
			return array(
				'kind'  => 'protected',
				'until' => '',
				/* translators: %s: reason */
				'text'  => sprintf( __( 'This page is protected: %s. Changing it needs a reason.', 'seo-suite' ), $p['why'] ),
			);
		}
		return null;
	}

	/* Bundles --------------------------------------------------------------- */

	/** Remember work for later. All reasons for one page are done together, once. */
	public static function bundle( $type, $id, $reason, $until ) {
		$s    = self::state( $type, $id );
		$list = $s && $s['bundle'] ? (array) json_decode( $s['bundle'], true ) : array();
		if ( ! in_array( $reason, $list, true ) ) {
			$list[] = mb_substr( (string) $reason, 0, 190 );
		}
		self::save( $type, $id, array( 'bundle' => wp_json_encode( array_slice( $list, -10 ) ), 'due_at' => $until . ( 10 === strlen( $until ) ? ' 00:00:00' : '' ), 'due_reason' => 'bundle' ) );
	}

	/** Pages whose waiting time is over. */
	public static function due( $limit = 20 ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE due_at IS NOT NULL AND due_at <= %s ORDER BY due_at ASC LIMIT %d", gmdate( 'Y-m-d H:i:s' ), $limit ), ARRAY_A );
	}

	public static function clear_due( $type, $id ) {
		self::save( $type, $id, array( 'bundle' => null, 'due_at' => null, 'due_reason' => '' ) );
	}

	/** Delete rows of content that no longer exists. */
	public static function purge() {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE s FROM `{$t}` s LEFT JOIN {$wpdb->posts} p ON p.ID = s.object_id WHERE s.object_type = 'post' AND p.ID IS NULL" );
	}
}
