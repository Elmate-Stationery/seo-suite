<?php
/**
 * Proposal queue and request log (tables seo_ai_proposals and seo_ai_log).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Store {

	/** Proposal states. */
	const OPEN_STATES = array( 'queued', 'running', 'pending' );

	/** Requests a person made come before background work. */
	const URGENT = "'manual','mcp','insight'";

	/** A running row older than this (seconds) was left behind by a crashed worker. */
	const STALE_AFTER = 1800;

	private static function t( $slug ) {
		return Database::table( $slug );
	}

	private static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/* Proposals ---------------------------------------------------------- */

	public static function insert( $object_id, $status, $run_mode, array $payload = array(), $note = '', $type = 'post' ) {
		global $wpdb;
		$now = self::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			self::t( 'ai_proposals' ),
			array(
				'object_type' => in_array( $type, array( 'term', 'image' ), true ) ? $type : 'post',
				'object_id'   => (int) $object_id,
				'status'      => $status,
				'run_mode'    => $run_mode,
				'payload'     => wp_json_encode( $payload ),
				'note'        => (string) $note,
				'user_id'     => get_current_user_id(),
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function update( $id, array $fields ) {
		global $wpdb;
		if ( isset( $fields['payload'] ) && is_array( $fields['payload'] ) ) {
			$fields['payload'] = wp_json_encode( $fields['payload'] );
		}
		$fields['updated_at'] = self::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->update( self::t( 'ai_proposals' ), $fields, array( 'id' => (int) $id ) );
	}

	private static function decode( $row ) {
		if ( ! is_array( $row ) ) {
			return null;
		}
		$payload        = json_decode( (string) $row['payload'], true );
		$row['payload'] = is_array( $payload ) ? $payload : array();
		foreach ( array( 'id', 'object_id', 'tokens_in', 'tokens_out', 'user_id' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		return $row;
	}

	public static function get( $id ) {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::decode( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", (int) $id ), ARRAY_A ) );
	}

	/** @return array{0:array,1:int} rows and total. */
	public static function search( array $statuses, $page = 1, $per = 20 ) {
		global $wpdb;
		$t     = self::t( 'ai_proposals' );
		$where = '1=1';
		$args  = array();
		if ( $statuses ) {
			$where .= ' AND status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$args   = array_values( $statuses );
		}
		$offset = max( 0, ( (int) $page - 1 ) * (int) $per );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE {$where}", $args ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( (int) $per, $offset ) ) ), ARRAY_A );
		// phpcs:enable
		return array( array_map( array( __CLASS__, 'decode' ), (array) $rows ), $total );
	}

	public static function counts() {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM `{$t}` GROUP BY status", ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['status'] ] = (int) $row['n'];
		}
		return $out;
	}

	/** Queued rows, plus rows a crashed worker left in "running". */
	public static function next_queued( $limit ) {
		global $wpdb;
		// Pages meant for a batch wait for it.
		$skip = Batch::on() ? ' AND NOT ( ' . self::BATCHABLE . ' )' : '';
		$t   = self::t( 'ai_proposals' );
		$cut = gmdate( 'Y-m-d H:i:s', time() - self::STALE_AFTER );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE (status = 'queued' OR (status = 'running' AND updated_at < %s)){$skip} ORDER BY (run_mode IN (" . self::URGENT . ")) DESC, id ASC LIMIT %d", $cut, (int) $limit ), ARRAY_A );
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/**
	 * Take a queued row for this process. The database decides in one statement,
	 * so two workers can never generate (and pay for) the same page.
	 */
	public static function claim( $id ) {
		global $wpdb;
		$t   = self::t( 'ai_proposals' );
		$cut = gmdate( 'Y-m-d H:i:s', time() - self::STALE_AFTER );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = 'running', updated_at = %s WHERE id = %d AND (status = 'queued' OR (status = 'running' AND updated_at < %s))", self::now(), (int) $id, $cut ) );
	}

	const BATCHABLE = "object_type = 'post' AND run_mode IN ('scan','bulk') AND COALESCE(payload,'') NOT LIKE '%%\"nobatch\"%%'";

	/** Queued rows that may go into a batch. */
	public static function for_batch( $limit ) {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( array( __CLASS__, 'decode' ), (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE status = 'queued' AND " . self::BATCHABLE . ' ORDER BY id ASC LIMIT %d', (int) $limit ), ARRAY_A ) );
	}

	/** Rows that only a batch will handle. */
	public static function batch_waiting() {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE status = 'queued' AND " . str_replace( '%%', '%', self::BATCHABLE ) );
	}

	public static function touch( $id ) {
		global $wpdb;
		$wpdb->update( self::t( 'ai_proposals' ), array( 'updated_at' => self::now() ), array( 'id' => (int) $id, 'status' => 'running' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function open_id( $object_id, $type = 'post' ) {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE object_type = %s AND object_id = %d AND status IN ('queued','running','pending') LIMIT 1", $type, (int) $object_id ) );
	}

	/** All open rows of a page, oldest first. */
	public static function open_rows( $object_id, $type = 'post' ) {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE object_type = %s AND object_id = %d AND status IN ('queued','running','pending') ORDER BY id ASC", $type, (int) $object_id ), ARRAY_A );
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/** The newest row of an object in any state, or null. */
	public static function latest( $object_id, $type = 'post' ) {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE object_type = %s AND object_id = %d ORDER BY id DESC LIMIT 1", $type, (int) $object_id ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/** The newest finished row of a page that is still inside its waiting time, or null. */
	public static function cooling_row( $object_id, $days = 30 ) {
		global $wpdb;
		$t   = self::t( 'ai_proposals' );
		$cut = static function ( $d ) {
			return gmdate( 'Y-m-d H:i:s', time() - (int) $d * DAY_IN_SECONDS );
		};
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::decode( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE object_type = 'post' AND object_id = %d AND ( ( status IN ('applied','rejected','skipped','outdated','replaced') AND updated_at >= %s ) OR ( status = 'failed' AND updated_at >= %s ) OR ( status = 'reverted' AND updated_at >= %s ) ) ORDER BY id DESC LIMIT 1", (int) $object_id, $cut( $days ), $cut( 7 ), $cut( 90 ) ), ARRAY_A ) );
	}

	/** True when the page was handled recently (so scans do not keep re-queuing it). */
	public static function recent_exists( $object_id, $days = 30 ) {
		return self::open_id( $object_id ) || null !== self::cooling_row( $object_id, $days );
	}

	/* Log ---------------------------------------------------------------- */

	/** Write a request down before it is sent. @return int 0 when that failed. */
	public static function open_log( array $for, $provider, $model, $cost ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert(
			self::t( 'ai_log' ),
			array(
				'kind'       => substr( (string) $for['kind'], 0, 16 ),
				'object_id'  => (int) $for['object'],
				'provider'   => substr( (string) $provider, 0, 16 ),
				'model'      => substr( (string) $model, 0, 80 ),
				'tokens_in'  => 0,
				'tokens_out' => 0,
				'ok'         => 0,
				'error'      => '',
				'cost'       => null === $cost ? null : (float) $cost,
				'mode'       => substr( (string) Budget::$mode, 0, 16 ),
				'task'       => substr( (string) $for['task'], 0, 40 ),
				'user_id'    => get_current_user_id(),
				'searches'   => 0,
				'state'      => 'open',
				'created_at' => self::now(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/** The request was answered, refused or lost. */
	public static function close_log( $id, array $fields ) {
		global $wpdb;
		$wpdb->update( self::t( 'ai_log' ), $fields, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** It was not sent after all. */
	public static function drop_log( $id ) {
		global $wpdb;
		$wpdb->delete( self::t( 'ai_log' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Was a request of this task sent whose answer never arrived? */
	public static function lost( $task ) {
		global $wpdb;
		$t = self::t( 'ai_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE task = %s AND state = 'open'", $task ) );
	}

	/** Those requests stay counted with the reserved amount. */
	public static function give_up( $task ) {
		global $wpdb;
		$wpdb->update( self::t( 'ai_log' ), array( 'state' => 'unsure', 'error' => 'no answer recorded' ), array( 'task' => $task, 'state' => 'open' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Take back what still waits. @return int */
	public static function cancel_queued( $note ) {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = 'cancelled', next_at = NULL, note = %s, updated_at = %s WHERE status = 'queued' OR (status = 'failed' AND next_at IS NOT NULL)", $note, self::now() ) );
	}

	/** Requests sent since 00:00 UTC: all, of one kind of work, or the connection tests. Each attempt counts. */
	public static function usage_today( $mode = '', $kind = '' ) {
		global $wpdb;
		$t = self::t( 'ai_log' );
		$d = gmdate( 'Y-m-d 00:00:00' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' !== $kind ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE kind = %s AND created_at >= %s", $kind, $d ) );
		}
		if ( '' !== $mode ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE kind NOT IN ('test','keyword') AND created_at >= %s AND mode = %s", $d, $mode ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE kind NOT IN ('test','keyword') AND created_at >= %s", $d ) );
		// phpcs:enable
	}

	/** Background inspections of one page that really used the AI in the last week. */
	public static function auto_runs( $object_id, $days = 7 ) {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE object_type = 'post' AND object_id = %d AND run_mode IN ('scan','publish') AND tokens_in > 0 AND created_at >= %s", (int) $object_id, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}

	/** Pages that failed for a reason of their own get another try after an hour and after a day. */
	public static function retry_due() {
		global $wpdb;
		$t = self::t( 'ai_proposals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = 'queued', next_at = NULL, updated_at = %s WHERE status = 'failed' AND next_at IS NOT NULL AND next_at <= %s", self::now(), self::now() ) );
	}

	public static function tokens_today() {
		global $wpdb;
		$t = self::t( 'ai_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(tokens_in),0) AS i, COALESCE(SUM(tokens_out),0) AS o FROM `{$t}` WHERE created_at >= %s", gmdate( 'Y-m-d 00:00:00' ) ), ARRAY_A );
		return array( (int) $row['i'], (int) $row['o'] );
	}

	public static function recent_log( $limit = 50 ) {
		global $wpdb;
		$t = self::t( 'ai_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` ORDER BY id DESC LIMIT %d", (int) $limit ), ARRAY_A );
	}

	/** Daily housekeeping (hooked to the plugin's daily cron). */
	public static function purge() {
		global $wpdb;
		$log  = self::t( 'ai_log' );
		$prop = self::t( 'ai_proposals' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// Nobody came back for these; what they cost is unknown, so the booked amount stays.
		$wpdb->query( $wpdb->prepare( "UPDATE `{$log}` SET state = 'unsure', error = 'no answer recorded' WHERE state = 'open' AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$log}` WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$prop}` WHERE status IN ('rejected','skipped','failed','outdated','replaced','preview','cancelled') AND updated_at < %s", gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "UPDATE `{$prop}` SET status = 'outdated', note = %s, updated_at = %s WHERE status = 'pending' AND run_mode IN ('scan','publish') AND updated_at < %s", __( 'Waited more than 60 days.', 'seo-suite' ), self::now(), gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$prop}` WHERE status IN ('applied','reverted') AND updated_at < %s", gmdate( 'Y-m-d H:i:s', time() - 730 * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}
}
