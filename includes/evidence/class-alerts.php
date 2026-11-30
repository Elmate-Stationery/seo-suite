<?php
/**
 * One inbox for everything that needs attention: index problems, competitor changes, broken links.
 * The same problem is stored once and only counted up while it is open or inside its quiet time.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Settings;
use SEO_Suite\Capabilities;
use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Alerts {

	const QUIET = 14; // Days.
	const MUTES = 'seo_suite_alert_mutes';

	private static function t() {
		return Database::table( 'alerts' );
	}

	/**
	 * @param string $source   index|competitor|links|gsc|content.
	 * @param int    $severity 1 note, 2 important, 3 urgent.
	 * @param array  $o        type, id, ref (number), key (extra text for telling two alerts apart), quiet (days).
	 * @return int Alert ID, 0 when it was muted or already known.
	 */
	public static function add( $source, $kind, $severity, $title, array $detail = array(), array $o = array() ) {
		global $wpdb;
		$type  = isset( $o['type'] ) ? (string) $o['type'] : '';
		$id    = isset( $o['id'] ) ? (int) $o['id'] : 0;
		$ref   = isset( $o['ref'] ) ? (int) $o['ref'] : 0;
		$key   = isset( $o['key'] ) ? (string) $o['key'] : '';
		$quiet = isset( $o['quiet'] ) ? (int) $o['quiet'] : self::QUIET;
		if ( self::muted( $source, $kind, $ref ) ) {
			return 0;
		}
		$hash = md5( implode( '|', array( $source, $kind, $type, $id, $ref, $key ) ) );
		$now  = gmdate( 'Y-m-d H:i:s' );
		$t    = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$old = $wpdb->get_row( $wpdb->prepare( "SELECT id, hits FROM `{$t}` WHERE dedupe = %s AND ( status IN ('new','watch') OR updated_at > %s ) ORDER BY id DESC LIMIT 1", $hash, gmdate( 'Y-m-d H:i:s', time() - $quiet * DAY_IN_SECONDS ) ) );
		if ( $old ) {
			$wpdb->update( $t, array( 'hits' => (int) $old->hits + 1, 'detail' => wp_json_encode( $detail ), 'updated_at' => $now ), array( 'id' => (int) $old->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return 0;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$t,
			array(
				'source'      => $source,
				'kind'        => $kind,
				'severity'    => max( 1, min( 3, (int) $severity ) ),
				'object_type' => $type,
				'object_id'   => $id,
				'ref_id'      => $ref,
				'title'       => mb_substr( wp_strip_all_tags( (string) $title ), 0, 250 ),
				'detail'      => wp_json_encode( $detail ),
				'dedupe'      => $hash,
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		$new = (int) $wpdb->insert_id;
		if ( $severity >= 3 && ! wp_next_scheduled( 'seo_suite_urgent_mail' ) ) {
			wp_schedule_single_event( time() + 15 * MINUTE_IN_SECONDS, 'seo_suite_urgent_mail' ); // Several at once become one mail.
		}
		return $new;
	}

	/* Muting ---------------------------------------------------------------- */

	private static function mutes() {
		$m = get_option( self::MUTES, array() );
		return is_array( $m ) ? $m : array();
	}

	private static function muted( $source, $kind, $ref ) {
		$m = self::mutes();
		foreach ( array( "{$source}|{$kind}|{$ref}", "{$source}|{$kind}|0", "{$source}|*|{$ref}" ) as $k ) {
			if ( isset( $m[ $k ] ) && ( 0 === $m[ $k ] || $m[ $k ] > time() ) ) {
				return true;
			}
		}
		return false;
	}

	/** Mute a kind of alert (for one competitor when $ref is set). 0 days = until unmuted. */
	public static function mute( $source, $kind, $ref, $days ) {
		$m                                 = self::mutes();
		$m[ "{$source}|{$kind}|{$ref}" ] = $days ? time() + (int) $days * DAY_IN_SECONDS : 0;
		update_option( self::MUTES, $m, false );
	}

	public static function unmute( $key ) {
		$m = self::mutes();
		unset( $m[ $key ] );
		update_option( self::MUTES, $m, false );
	}

	public static function muted_list() {
		$out = array();
		foreach ( self::mutes() as $k => $until ) {
			if ( 0 === $until || $until > time() ) {
				$out[] = array( 'key' => $k, 'until' => $until ? gmdate( 'Y-m-d', $until ) : '' );
			}
		}
		return $out;
	}

	/* Inbox ----------------------------------------------------------------- */

	public static function present( array $r ) {
		$o = '' !== $r['object_type'] ? Urls::describe( $r['object_type'], (int) $r['object_id'] ) : array( 'title' => '', 'url' => '', 'edit' => '' );
		$d = json_decode( (string) $r['detail'], true );
		return array(
			'id'       => (int) $r['id'],
			'source'   => $r['source'],
			'kind'     => $r['kind'],
			'severity' => (int) $r['severity'],
			'title'    => $r['title'],
			'detail'   => is_array( $d ) ? $d : array(),
			'status'   => $r['status'],
			'hits'     => (int) $r['hits'],
			'ref'      => (int) $r['ref_id'],
			'type'     => $r['object_type'],
			'obj'      => (int) $r['object_id'],
			'page'     => $o,
			'created'  => $r['created_at'],
		);
	}

	/** @return array{items:array,total:int,open:int} */
	public static function search( array $f = array(), $page = 1, $per = 25 ) {
		global $wpdb;
		$t     = self::t();
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['source'] ) ) {
			$where[] = 'source = %s';
			$args[]  = $f['source'];
		}
		if ( ! empty( $f['ref'] ) ) {
			$where[] = 'ref_id = %d';
			$args[]  = (int) $f['ref'];
		}
		if ( ! empty( $f['severity'] ) ) {
			$where[] = 'severity >= %d';
			$args[]  = (int) $f['severity'];
		}
		if ( ! empty( $f['status'] ) && 'all' !== $f['status'] ) {
			$where[] = 'status = %s';
			$args[]  = $f['status'];
		}
		$w = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE {$w}", $args ) : "SELECT COUNT(*) FROM `{$t}`" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE {$w} ORDER BY severity DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( max( 1, (int) $page ) - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		return array( 'items' => array_map( array( __CLASS__, 'present' ), (array) $rows ), 'total' => $total, 'open' => self::open() );
	}

	public static function open( $source = '' ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( '' === $source ? "SELECT COUNT(*) FROM `{$t}` WHERE status = 'new'" : $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE status = 'new' AND source = %s", $source ) );
	}

	/** @param string $status acted|watch|dismissed|new */
	public static function set( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'acted', 'watch', 'dismissed', 'new' ), true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->update( self::t(), array( 'status' => $status, 'user_id' => get_current_user_id(), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $id ) );
	}

	public static function get( $id ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", (int) $id ), ARRAY_A );
		return $r ? self::present( $r ) : null;
	}

	/* E-mail ---------------------------------------------------------------- */

	public static function urgent_mail() {
		self::mail( 3, __( 'SEO Suite: urgent', 'seo-suite' ) );
	}

	/** Daily or weekly summary of what has not been mailed yet. */
	public static function digest() {
		$how = (string) Settings::get( 'alert_digest' );
		if ( 'off' === $how || ( 'weekly' === $how && '1' !== wp_date( 'N' ) ) ) {
			return;
		}
		self::mail( 1, __( 'SEO Suite: summary', 'seo-suite' ) );
	}

	private static function mail( $min, $subject ) {
		global $wpdb;
		$to = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) Settings::get( 'alert_email' ) ) ), 'is_email' );
		if ( ! $to ) {
			return 0;
		}
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE emailed_at IS NULL AND status = 'new' AND severity >= %d ORDER BY severity DESC, id ASC LIMIT 100", $min ), ARRAY_A );
		if ( ! $rows ) {
			return 0;
		}
		$lines = array();
		foreach ( array_slice( $rows, 0, 40 ) as $r ) {
			$p       = self::present( $r );
			$lines[] = '- ' . $p['title'] . ( ! empty( $p['detail']['url'] ) ? "\n  " . $p['detail']['url'] : '' );
		}
		if ( count( $rows ) > 40 ) {
			/* translators: %d: number */
			$lines[] = sprintf( __( '… and %d more.', 'seo-suite' ), count( $rows ) - 40 );
		}
		$lines[] = '';
		$lines[] = \SEO_Suite\Admin\Menu::url( 'ai-agent', array( 'tab' => 'results' ) );
		$ok      = wp_mail( $to, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . $subject . ' (' . count( $rows ) . ')', implode( "\n", $lines ) );
		if ( $ok ) {
			$ids = implode( ',', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );
			$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET emailed_at = %s WHERE id IN ({$ids})", gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $ok ? count( $rows ) : 0;
	}

	public static function purge() {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE status IN ('acted','dismissed') AND updated_at < %s", gmdate( 'Y-m-d H:i:s', time() - 365 * DAY_IN_SECONDS ) ) );
	}
}
