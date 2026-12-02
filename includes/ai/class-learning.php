<?php
/**
 * What reviewers did with suggestions: approved, edited, rejected or taken back. Shown as counts, and a few recent
 * corrections are given to the AI as examples of style.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Database;
use SEO_Suite\Indexables\Sync;

defined( 'ABSPATH' ) || exit;

final class Learning {

	const MIN = 5; // Fewer decisions than this say nothing about a rate.

	public function register() {
		add_action( 'seo_suite_ai_applied', array( __CLASS__, 'applied' ), 20, 4 );
		add_action( 'seo_suite_ai_rejected', array( __CLASS__, 'rejected' ), 20, 4 );
		add_action( 'seo_suite_ai_reverted', array( __CLASS__, 'reverted' ), 20, 3 );
		add_action( 'seo_suite_review', array( __CLASS__, 'review' ), 20, 5 );
		add_action( Sync::CRON, array( __CLASS__, 'purge' ) );
	}

	private static function t() {
		return Database::table( 'reviews' );
	}

	private static function add( $decision, $kind, $field, $type, $id, $before = '', $after = '', $reason = '' ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::t(),
			array(
				'decision'    => $decision,
				'kind'        => $kind,
				'field'       => mb_substr( self::field( $field, $type ), 0, 24 ),
				'object_type' => substr( (string) $type, 0, 8 ),
				'object_id'   => (int) $id,
				'before_v'    => mb_substr( (string) $before, 0, 600 ),
				'after_v'     => mb_substr( (string) $after, 0, 600 ),
				'reason'      => mb_substr( (string) $reason, 0, 500 ),
				'user_id'     => get_current_user_id(),
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/** Image texts of the Media Library, kept apart from the same fields of pages. */
	const IMAGE_FIELDS = array( 'post:post_title' => 'img:title', 'alt' => 'img:alt', 'post:post_excerpt' => 'img:caption', 'post:post_content' => 'img:description' );

	/** alt:12 and alt:13 are the same kind of text. */
	public static function field( $key, $type = 'post' ) {
		$key = 0 === strpos( (string) $key, 'alt:' ) ? 'alt' : (string) $key;
		return 'image' === $type && isset( self::IMAGE_FIELDS[ $key ] ) ? self::IMAGE_FIELDS[ $key ] : $key;
	}

	public static function applied( $type, $id, $items, $ctx = array() ) {
		if ( ! empty( $ctx['auto'] ) ) {
			return; // Nobody looked at it.
		}
		foreach ( (array) $items as $i ) {
			$edited = isset( $i['ai'] ) && $i['ai'] !== $i['new'];
			self::add( $edited ? 'edited' : 'approved', 'field', $i['key'], $type, $id, $edited ? $i['ai'] : '', $edited ? $i['new'] : '' );
		}
	}

	public static function rejected( $type, $id, $items, $reason = '' ) {
		foreach ( (array) $items as $i ) {
			self::add( 'rejected', 'field', $i['key'], $type, $id, $i['new'], '', $reason );
		}
	}

	public static function reverted( $type, $id, $proposal ) {
		$row = Store::get( $proposal );
		foreach ( $row && isset( $row['payload']['items'] ) ? $row['payload']['items'] : array() as $i ) {
			if ( 'reverted' === $i['status'] ) {
				self::add( 'reverted', 'field', $i['key'], $type, $id, $i['new'] );
			}
		}
	}

	public static function review( $decision, $kind, $type, $id, $info = array() ) {
		$edited = 'approve' === $decision && ! empty( $info['edited'] );
		self::add( 'reject' === $decision ? 'rejected' : ( $edited ? 'edited' : 'approved' ), substr( (string) $kind, 0, 8 ), isset( $info['mode'] ) ? (string) $info['mode'] : '', $type, $id, '', '', isset( $info['why'] ) && is_scalar( $info['why'] ) ? (string) $info['why'] : '' );
	}

	public static function purge() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . self::t() . '` WHERE created_at < %s', gmdate( 'Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/** Share of decisions, or null when there are too few. */
	public static function rate( $part, $n ) {
		return $n >= self::MIN ? round( $part / $n, 2 ) : null;
	}

	/** @return array{days:int,rows:array[],min:int} */
	public static function stats( $days = 180 ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kind, field, decision, COUNT(*) n FROM `' . self::t() . '` WHERE created_at >= %s GROUP BY kind, field, decision', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( $rows as $r ) {
			$k = $r['kind'] . '|' . $r['field'];
			if ( ! isset( $out[ $k ] ) ) {
				$out[ $k ] = array( 'kind' => $r['kind'], 'field' => $r['field'], 'approved' => 0, 'edited' => 0, 'rejected' => 0, 'reverted' => 0 );
			}
			$out[ $k ][ $r['decision'] ] = (int) $r['n'];
		}
		foreach ( $out as $k => $r ) {
			$n               = $r['approved'] + $r['edited'] + $r['rejected'];
			$out[ $k ]['n']    = $n;
			$out[ $k ]['rate'] = self::rate( $r['approved'], $n );
		}
		return array( 'days' => $days, 'rows' => array_values( $out ), 'min' => self::MIN );
	}

	/** @return array[] Latest decisions that changed or refused something. */
	public static function recent( $limit = 30 ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . self::t() . "` WHERE decision <> 'approved' ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Examples for the AI. Facts in them belong to other pages, so they are marked as style only.
	 *
	 * @param string[] $fields Item keys.
	 */
	public static function lessons( array $fields, $limit = 5 ) {
		global $wpdb;
		if ( ! Settings::get( 'learn' ) || ! $fields ) {
			return '';
		}
		$ph   = implode( ',', array_fill( 0, count( $fields ), '%s' ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT decision, field, before_v, after_v, reason FROM `' . self::t() . "` WHERE kind = 'field' AND field IN ({$ph}) AND ( decision = 'edited' OR ( decision = 'rejected' AND reason <> '' ) ) ORDER BY id DESC LIMIT %d", array_merge( array_values( $fields ), array( $limit ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return self::words( $rows );
	}

	/** @internal */
	public static function words( array $rows ) {
		$out = array();
		foreach ( $rows as $r ) {
			$b = Guard::data( $r['before_v'], 200 );
			if ( 'edited' === $r['decision'] ) {
				$out[] = '- ' . $r['field'] . ': suggested "' . $b . '", the reviewer changed it to "' . Guard::data( $r['after_v'], 200 ) . '"';
			} else {
				$out[] = '- ' . $r['field'] . ': suggested "' . $b . '", rejected because: ' . Guard::data( $r['reason'], 200 );
			}
		}
		return implode( "\n", $out );
	}

	public static function clear() {
		global $wpdb;
		return (int) $wpdb->query( 'DELETE FROM `' . self::t() . '`' ); // phpcs:ignore WordPress.DB
	}
}
