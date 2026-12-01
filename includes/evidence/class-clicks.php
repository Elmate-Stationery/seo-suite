<?php
/**
 * Counts clicks on links, per day, page and target. Nothing about the visitor is kept. The counter is public, so the
 * figures are approximate.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Settings;
use SEO_Suite\Database;
use SEO_Suite\Indexables\Sync;

defined( 'ABSPATH' ) || exit;

final class Clicks {

	const CAP = 2000; // New page and target pairs per day.

	public function register() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'script' ) );
		add_action( Sync::CRON, array( __CLASS__, 'purge' ) );
		add_filter( 'seo_suite_report_data', array( __CLASS__, 'report' ), 10, 4 );
	}

	private static function t() {
		return Database::table( 'clicks' );
	}

	public static function script() {
		if ( ! Settings::get( 'track_links' ) || current_user_can( 'edit_posts' ) || is_preview() ) {
			return;
		}
		wp_enqueue_script( 'seo-suite-clicks', SEO_SUITE_URL . 'assets/js/clicks.js', array(), SEO_SUITE_VERSION, true );
		wp_localize_script( 'seo-suite-clicks', 'seoSuiteClicks', array( 'url' => esc_url_raw( rest_url( 'seo-suite/v1/click' ) ) ) );
	}

	/** Address without query and fragment: those may hold personal data. */
	public static function plain( $url ) {
		return mb_substr( preg_replace( '/[?#].*$/', '', trim( (string) $url ) ), 0, 250 );
	}

	/** internal | outbound | file | phone | mail, or '' for what is not counted. */
	public static function kind( $target, $home ) {
		if ( preg_match( '/^mailto:/i', $target ) ) {
			return 'mail';
		}
		if ( preg_match( '/^tel:/i', $target ) ) {
			return 'phone';
		}
		if ( ! preg_match( '#^https?://#i', $target ) ) {
			return '';
		}
		if ( preg_match( '/\.(pdf|zip|docx?|xlsx?|pptx?|csv|mp3|mp4|rar|epub)$/i', $target ) ) {
			return 'file';
		}
		return strtolower( (string) wp_parse_url( $target, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) ) ? 'internal' : 'outbound';
	}

	/** @return bool Counted. */
	public static function count( $page, $target ) {
		global $wpdb;
		$home = home_url();
		$page = self::plain( $page );
		$to   = self::plain( $target );
		$kind = self::kind( $to, $home );
		if ( '' === $kind || 'internal' !== self::kind( $page . ( '' === (string) wp_parse_url( $page, PHP_URL_PATH ) ? '/' : '' ), $home ) || $page === $to ) {
			return false;
		}
		$day = gmdate( 'Y-m-d' );
		$t   = self::t();
		// phpcs:disable WordPress.DB
		$hit = (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET clicks = clicks + 1 WHERE day = %s AND page_hash = %s AND target_hash = %s", $day, md5( $page ), md5( $to ) ) );
		if ( $hit ) {
			return true;
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE day = %s", $day ) ) >= self::CAP ) {
			return false;
		}
		return (bool) $wpdb->query( $wpdb->prepare( "INSERT INTO `{$t}` (day, page, page_hash, target, target_hash, kind, clicks) VALUES (%s, %s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE clicks = clicks + 1", $day, $page, md5( $page ), $to, md5( $to ), $kind ) );
		// phpcs:enable
	}

	public static function purge() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . self::t() . '` WHERE day < %s', gmdate( 'Y-m-d', time() - 400 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	public static function clear() {
		global $wpdb;
		return (int) $wpdb->query( 'DELETE FROM `' . self::t() . '`' ); // phpcs:ignore WordPress.DB
	}

	/** @return array kind => clicks */
	public static function totals( $start, $end ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kind, SUM(clicks) n FROM `' . self::t() . '` WHERE day BETWEEN %s AND %s GROUP BY kind', $start, $end ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ $r['kind'] ] = (int) $r['n'];
		}
		return $out;
	}

	public static function summary( $days = 28, $kind = '', $page = 1, $per = 25 ) {
		global $wpdb;
		$t = self::t();
		$s = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$e = gmdate( 'Y-m-d' );
		$w = $wpdb->prepare( 'day BETWEEN %s AND %s', $s, $e ) . ( '' !== $kind ? $wpdb->prepare( ' AND kind = %s', $kind ) : '' );
		// phpcs:disable WordPress.DB
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT 1 FROM `{$t}` WHERE {$w} GROUP BY page_hash, target_hash) x" );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT MAX(page) page, MAX(target) target, MAX(kind) kind, SUM(clicks) clicks FROM `{$t}` WHERE {$w} GROUP BY page_hash, target_hash ORDER BY clicks DESC LIMIT %d OFFSET %d", $per, ( max( 1, $page ) - 1 ) * $per ), ARRAY_A );
		$first = (string) $wpdb->get_var( "SELECT MIN(day) FROM `{$t}`" );
		// phpcs:enable
		return array( 'on' => (bool) Settings::get( 'track_links' ), 'start' => $s, 'end' => $e, 'first' => $first, 'totals' => self::totals( $s, $e ), 'items' => $rows, 'total' => $total, 'per' => $per );
	}

	public static function report( $d, $kind, $start, $end ) {
		global $wpdb;
		if ( ! Settings::get( 'track_links' ) ) {
			return $d;
		}
		$first = (string) $wpdb->get_var( 'SELECT MIN(day) FROM `' . self::t() . '`' ); // phpcs:ignore WordPress.DB
		$line  = '';
		if ( '' === $first || $first > $start ) {
			/* translators: %s: date */
			$line = __( 'No data', 'seo-suite' ) . ( '' !== $first ? ' ' . sprintf( __( '(counted since %s)', 'seo-suite' ), $first ) : '' );
		} else {
			$x = array();
			foreach ( self::totals( $start, $end ) as $k => $n ) {
				$x[] = $k . ' ' . $n;
			}
			$line = $x ? implode( ', ', $x ) : __( 'none', 'seo-suite' );
		}
		$d['extra'][] = array( __( 'Clicks on links, counted on your site', 'seo-suite' ), $line );
		return $d;
	}
}
