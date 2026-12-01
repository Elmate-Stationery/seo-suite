<?php
/**
 * IndexNow: tells participating search engines (Bing, Yandex, Seznam, Naver …; not Google) which addresses changed.
 *
 * Addresses wait in a small queue, are sent together, and every answer is kept. An accepted notice means the engine
 * received the address. It is never treated as proof that a page was indexed.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Technical;

use SEO_Suite\Database;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Index_Now {

	const VAR        = 'seo_indexnow';
	const KEY_OPTION = 'seo_suite_indexnow_key';
	const CRON       = 'seo_suite_indexnow';
	const ENDPOINT   = 'https://api.indexnow.org/indexnow';
	const BATCH      = 500;
	const TRIES      = 5;

	public function register() {
		add_action( 'init', array( $this, 'rewrites' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'serve_key' ), 0 );
		if ( Options::enabled( 'enable_index_now' ) ) {
			add_action( 'seo_suite_url_changed', array( __CLASS__, 'add' ), 10, 3 );
			add_action( self::CRON, array( __CLASS__, 'send' ) );
		}
		add_action( 'seo_suite_daily', array( __CLASS__, 'purge' ) );
	}

	public function rewrites() {
		add_rewrite_rule( '^([a-f0-9]{32})\.txt$', 'index.php?' . self::VAR . '=$matches[1]', 'top' );
	}

	public function query_vars( $vars ) {
		$vars[] = self::VAR;
		return $vars;
	}

	public static function key() {
		$key = get_option( self::KEY_OPTION );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = md5( wp_generate_password( 32, true, true ) . microtime() );
			update_option( self::KEY_OPTION, $key, false );
		}
		return $key;
	}

	public function serve_key() {
		$requested = get_query_var( self::VAR );
		if ( '' === (string) $requested ) {
			return;
		}
		if ( hash_equals( self::key(), (string) $requested ) ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			echo self::key(); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
	}

	/* Queue ----------------------------------------------------------------- */

	/** Public, live sites only. */
	public static function allowed() {
		return '0' !== (string) get_option( 'blog_public' ) && 'production' === wp_get_environment_type();
	}

	/** Put an address in the queue. An address already waiting, or sent in the last 10 minutes, is not repeated. */
	public static function add( $url, $reason = 'updated', $post_id = 0 ) {
		global $wpdb;
		$url = (string) $url;
		if ( '' === $url || ! self::allowed() ) {
			return false;
		}
		$t    = Database::table( 'indexnow' );
		$hash = md5( $url );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$busy = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, reason FROM `{$t}` WHERE url_hash = %s AND ( status = 'queued' OR ( status = 'sent' AND sent_at > %s ) ) ORDER BY id DESC LIMIT 1", $hash, gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		// phpcs:enable
		if ( $busy && ( 'queued' === $busy['status'] || $busy['reason'] === $reason ) ) {
			return false;
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$t,
			array(
				'url'        => $url,
				'url_hash'   => $hash,
				'post_id'    => (int) $post_id,
				'reason'     => substr( $reason, 0, 20 ),
				'status'     => 'queued',
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'next_at'    => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		self::schedule( 60 );
		return (bool) $ok;
	}

	private static function schedule( $in ) {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + $in, self::CRON );
		}
	}

	/** Send what is due. @return array{sent:int,code:int} */
	public static function send() {
		$out = self::send_due();
		self::plan();
		return $out;
	}

	/** Come back when the next queued address is due: after a failed try, or when more waited than fit in one request. */
	private static function plan() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$due = $wpdb->get_var( 'SELECT MIN(next_at) FROM `' . Database::table( 'indexnow' ) . "` WHERE status = 'queued'" );
		if ( ! $due || ! self::allowed() ) {
			return;
		}
		$in   = max( MINUTE_IN_SECONDS, strtotime( $due . ' UTC' ) - time() + 1 );
		$next = wp_next_scheduled( self::CRON );
		if ( $next && $next > time() + $in ) {
			wp_unschedule_event( $next, self::CRON );
		}
		self::schedule( $in );
	}

	private static function send_due() {
		global $wpdb;
		$t   = Database::table( 'indexnow' );
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url, tries FROM `{$t}` WHERE status = 'queued' AND next_at <= %s ORDER BY id ASC LIMIT %d", $now, self::BATCH ), ARRAY_A );
		if ( ! $rows || ! self::allowed() ) {
			return array( 'sent' => 0, 'code' => 0 );
		}
		$res  = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
						'key'         => self::key(),
						'keyLocation' => home_url( '/' . self::key() . '.txt' ),
						'urlList'     => array_values( wp_list_pluck( $rows, 'url' ) ),
					)
				),
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$note = is_wp_error( $res ) ? $res->get_error_message() : self::explain( $code );
		$ids  = implode( ',', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 200 === $code || 202 === $code ) {
			$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = 'sent', code = %d, note = %s, sent_at = %s, tries = tries + 1 WHERE id IN ({$ids})", $code, $note, $now ) );
			return array( 'sent' => count( $rows ), 'code' => $code );
		}
		$retry = 0 === $code || 429 === $code || $code >= 500;
		foreach ( $rows as $r ) {
			$tries = (int) $r['tries'] + 1;
			$again = $retry && $tries < self::TRIES;
			$wait  = min( DAY_IN_SECONDS, 10 * MINUTE_IN_SECONDS * pow( 3, $tries - 1 ) );
			$after = 429 === $code ? (int) wp_remote_retrieve_header( $res, 'retry-after' ) : 0;
			$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = %s, code = %d, note = %s, tries = %d, next_at = %s WHERE id = %d", $again ? 'queued' : 'failed', $code, substr( $note, 0, 190 ), $tries, gmdate( 'Y-m-d H:i:s', time() + max( $wait, $after ) ), (int) $r['id'] ) );
		}
		// phpcs:enable
		return array( 'sent' => 0, 'code' => $code );
	}

	private static function explain( $code ) {
		$map = array(
			200 => __( 'Received by IndexNow. This does not mean the page is indexed.', 'seo-suite' ),
			202 => __( 'Received; the key is still being checked. This does not mean the page is indexed.', 'seo-suite' ),
			400 => __( 'The request was not accepted (invalid format).', 'seo-suite' ),
			403 => __( 'The key file could not be verified. Check that it opens in a browser.', 'seo-suite' ),
			422 => __( 'The addresses do not belong to this site, or the key does not match.', 'seo-suite' ),
			429 => __( 'Too many requests. Will try again later.', 'seo-suite' ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : 'HTTP ' . $code;
	}

	/** @return array[] newest first */
	public static function log( $limit = 100 ) {
		global $wpdb;
		$t = Database::table( 'indexnow' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url, post_id, reason, status, code, note, tries, created_at, sent_at FROM `{$t}` ORDER BY id DESC LIMIT %d", (int) $limit ), ARRAY_A );
	}

	/** Try a failed address again. */
	public static function retry( $id ) {
		global $wpdb;
		$t = Database::table( 'indexnow' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = 'queued', tries = 0, next_at = %s WHERE id = %d AND status = 'failed'", gmdate( 'Y-m-d H:i:s' ), (int) $id ) );
		self::schedule( 5 );
		return (bool) $n;
	}

	public static function purge() {
		global $wpdb;
		$t = Database::table( 'indexnow' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
	}
}
