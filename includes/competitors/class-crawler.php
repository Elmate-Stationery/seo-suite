<?php
/**
 * Background reading of competitor pages. Runs on its own schedule, uses no AI, and stops when a site says no.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Competitors;

use SEO_Suite\Crawl\Fetcher;
use SEO_Suite\Crawl\Page_Parser;
use SEO_Suite\Evidence\Alerts;
use SEO_Suite\Indexables\Sync;

defined( 'ABSPATH' ) || exit;

final class Crawler {

	const CRON     = 'seo_suite_crawl';
	const NOW      = 'seo_suite_crawl_now';
	const SCHEDULE = 'seo_suite_crawl_5';

	/** Waiting times after a site refused or failed several times in a row. */
	const BACKOFF = array( 3600, 21600, 86400, 604800 );

	public function register() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( self::CRON, array( __CLASS__, 'tick' ) );
		add_action( self::NOW, array( __CLASS__, 'tick' ) );
		add_action( Sync::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'seo_suite_evidence_hourly', array( 'SEO_Suite\Competitors\Differ', 'classify_all' ) );
		add_action( 'seo_suite_deactivated', array( __CLASS__, 'unschedule' ) );
	}

	public function schedules( $s ) {
		$s[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (SEO Suite competitors)', 'seo-suite' ),
		);
		return $s;
	}

	public function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 120, self::SCHEDULE, self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( self::NOW );
	}

	public static function gap() {
		return (float) apply_filters( 'seo_suite_competitor_gap', 5.0 );
	}

	public static function wait() {
		return 0;
	}

	public static function daily() {
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return;
		}
		Store::purge();
		foreach ( Store::all( 'active' ) as $c ) {
			Differ::classify( $c );
			Products::daily( $c );
			Keywords::topics( $c['id'] );
		}
		Keywords::index_own( 200 );
		Gaps::refresh();
		do_action( 'seo_suite_opportunities_refresh' );
	}

	/** One slice of work, spread evenly over all active competitors. */
	public static function tick( $seconds = 45 ) {
		global $wpdb;
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return 0;
		}
		$seconds = is_numeric( $seconds ) && $seconds > 0 ? (int) $seconds : 45;
		$lock    = substr( $wpdb->prefix . 'seo_suite_crawl', 0, 60 );
		// phpcs:ignore WordPress.DB
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return 0;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( $seconds + 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$end  = microtime( true ) + $seconds;
		$done = 0;
		try {
			do {
				$busy = false;
				$did  = false;
				foreach ( Store::all( 'active' ) as $comp ) {
					if ( null !== $comp['wait_until'] && $comp['wait_until'] > Store::now() ) {
						continue;
					}
					$r = self::step( $comp );
					if ( null === $r ) {
						continue; // Nothing due.
					}
					$busy = true;
					if ( $r ) {
						$did = true;
						++$done;
					}
					if ( microtime( true ) >= $end ) {
						break 2;
					}
				}
				if ( $busy && ! $did ) {
					usleep( 500000 );
				}
			} while ( $busy && microtime( true ) < $end );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB
			Discovery::reset();
		}
		return $done;
	}

	/** @return bool|null True when one request was made, false when it has to wait, null when nothing is due. */
	public static function step( array $comp ) {
		$run = ! empty( $comp['info']['run'] );
		if ( ! $run && ( null === $comp['next_run'] || $comp['next_run'] <= Store::now() ) ) {
			Discovery::start( $comp );
			$comp = Store::get( $comp['id'] );
			$run  = true;
		}
		if ( $run ) {
			$job = Discovery::next_job( $comp['id'] );
			if ( $job ) {
				$res = Discovery::work( $comp, $job );
				return self::outcome( $comp, $res );
			}
			if ( ! Discovery::open_jobs( $comp['id'] ) ) {
				Discovery::finish( Store::get( $comp['id'] ) );
				$comp = Store::get( $comp['id'] );
				Differ::classify( $comp );
			}
		}
		$u = self::next_url( $comp['id'] );
		if ( ! $u ) {
			if ( null === $comp['baseline_at'] && null !== $comp['last_run'] && ! self::waiting_new( $comp['id'] ) ) {
				Store::update( $comp['id'], array( 'baseline_at' => Store::now() ) );
				Keywords::topics( $comp['id'] );
				Keywords::index_own( 200 );
				Gaps::refresh();
			}
			return null;
		}
		return self::outcome( $comp, self::check( $comp, $u ) );
	}

	private static function next_url( $comp_id ) {
		global $wpdb;
		$t = Store::t( 'comp_urls' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE comp_id = %d AND next_check IS NOT NULL AND next_check <= %s ORDER BY ( state = 'unlisted' OR pending IS NOT NULL ) DESC, watch DESC, kind IN ('home','category') DESC, next_check ASC LIMIT 1", $comp_id, Store::now() ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	private static function waiting_new( $comp_id ) {
		global $wpdb;
		$t = Store::t( 'comp_urls' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE comp_id = %d AND state = 'new'", $comp_id ) ); // phpcs:ignore WordPress.DB
	}

	/** When a page is looked at again. */
	public static function next_for( array $comp, array $u ) {
		$p = $comp['priority'];
		if ( ! empty( $u['watch'] ) ) {
			$days = 1;
		} elseif ( in_array( $u['kind'], array( 'home', 'category' ), true ) ) {
			$days = 3 === $p ? 1 : ( 2 === $p ? 7 : 30 );
		} elseif ( isset( $comp['info']['lastmod'] ) && 'good' === $comp['info']['lastmod'] && 'sitemap' === $u['source'] && '' !== $u['lastmod'] ) {
			$days = 30; // Changes are found through lastmod; this is the full review.
		} else {
			$days = 3 === $p ? 7 : ( 2 === $p ? 30 : 60 );
		}
		return Store::now( (int) ( $days * DAY_IN_SECONDS * ( 0.9 + wp_rand( 0, 20 ) / 100 ) ) );
	}

	/**
	 * Read one page.
	 *
	 * @return array|\WP_Error
	 */
	public static function check( array $comp, array $u ) {
		Store::set_url( $u['id'], array( 'next_check' => Store::now( 1800 ) ) ); // A crash must not repeat the same page.
		$begin = microtime( true );
		$fresh = null === $u['pending'] && (int) $u['snapshot_id'];
		$res   = Fetcher::get(
			$u['url'],
			array(
				'site'     => $comp['home'],
				'gap'      => self::gap(),
				'wait'     => self::wait(),
				'etag'     => $fresh ? $u['etag'] : '',
				'modified' => $fresh ? $u['modified'] : '',
			)
		);
		$ms    = ( microtime( true ) - $begin ) * 1000;
		if ( is_wp_error( $res ) ) {
			$code = str_replace( 'seo_suite_fetch_', '', $res->get_error_code() );
			if ( 'wait' === $code ) {
				Store::set_url( $u['id'], array( 'next_check' => $u['next_check'] ) );
				return $res;
			}
			Store::log( $comp['id'], 'page', $u['url'], 0, $ms, 0, $res->get_error_message() );
			if ( in_array( $code, array( 'robots', 'offsite', 'private', 'loop', 'url' ), true ) ) {
				Store::set_url( $u['id'], array( 'state' => 'robots' === $code ? 'robots' : 'moved', 'note' => mb_substr( $res->get_error_message(), 0, 120 ), 'checked_at' => Store::now(), 'next_check' => Store::now( 30 * DAY_IN_SECONDS ), 'pending' => null ) );
				if ( 'offsite' === $code && 'live' === $u['state'] ) {
					Differ::record( $comp, $u, 'moved', 1, __( 'Now redirects to another website', 'seo-suite' ), $u['url'], $res->get_error_message() );
				}
				return $res;
			}
			Store::set_url( $u['id'], array( 'state' => 'new' === $u['state'] && $u['fails'] >= 2 ? 'error' : $u['state'], 'fails' => min( 250, (int) $u['fails'] + 1 ), 'note' => mb_substr( $res->get_error_message(), 0, 120 ), 'next_check' => Store::now( 6 * HOUR_IN_SECONDS ) ) );
			return $res;
		}
		Store::log( $comp['id'], 'page', $u['url'], $res['status'], $ms, $res['bytes'], $res['truncated'] ? 'truncated' : '' );
		$set = array( 'checked_at' => Store::now() );
		if ( 304 === $res['status'] ) {
			self::score( $comp, $u, false );
			Store::set_url( $u['id'], $set + array( 'state' => 'unlisted' === $u['state'] ? 'unlisted' : 'live', 'fails' => 0, 'next_check' => self::next_for( $comp, $u ) ) );
			return $res;
		}
		if ( in_array( $res['status'], array( 404, 410 ), true ) ) {
			self::missing( $comp, $u, $res['status'], $set );
			return $res;
		}
		if ( 200 !== $res['status'] ) {
			Store::set_url( $u['id'], $set + array( 'fails' => min( 250, (int) $u['fails'] + 1 ), 'state' => 'new' === $u['state'] && $u['fails'] >= 2 ? 'error' : $u['state'], 'note' => 'HTTP ' . $res['status'], 'next_check' => Store::now( DAY_IN_SECONDS * min( 7, 1 + (int) $u['fails'] ) ) ) );
			return $res;
		}
		if ( '' !== $res['type'] && ! preg_match( '#html|xml#i', $res['type'] ) ) {
			Store::set_url( $u['id'], $set + array( 'state' => 'other', 'note' => mb_substr( $res['type'], 0, 120 ), 'next_check' => null ) );
			return $res;
		}
		if ( $res['hops'] && Page_Parser::normalise( $res['url'] ) !== $u['url'] ) {
			$to = Discovery::add( $comp, $res['url'], array( 'source' => 'link' ) );
			if ( $to && (int) $to['id'] !== (int) $u['id'] ) {
				Store::set_url( $u['id'], $set + array( 'state' => 'moved', 'note' => mb_substr( $res['url'], 0, 120 ), 'next_check' => Store::now( 30 * DAY_IN_SECONDS ), 'pending' => null ) );
				if ( 'live' === $u['state'] || 'unlisted' === $u['state'] ) {
					Differ::record( $comp, $u, 'moved', 1, __( 'Redirects to another page', 'seo-suite' ), $u['url'], $res['url'] );
				}
				return $res;
			}
		}
		$facts = Page_Parser::parse( $res['body'], $res['url'] );
		if ( '' !== $res['robots'] && preg_match( '/\b(noindex|none)\b/i', $res['robots'] ) ) {
			$facts['noindex'] = true;
			$facts['robots']  = trim( $facts['robots'] . ', ' . $res['robots'], ', ' );
		}
		Differ::process( $comp, $u, $res, $facts );
		foreach ( $facts['links'] as $l ) {
			if ( $l['internal'] && ! $l['nofollow'] ) {
				Discovery::add( $comp, $l['url'], array( 'source' => 'link' ) );
			}
		}
		return $res;
	}

	/** 404 and 410 count as deleted only after three answers over at least three days. */
	private static function missing( array $comp, array $u, $status, array $set ) {
		$n     = (int) $u['gone_count'] + 1;
		$since = null !== $u['gone_since'] ? $u['gone_since'] : Store::now();
		$set  += array( 'gone_count' => min( 250, $n ), 'gone_since' => $since, 'note' => 'HTTP ' . $status, 'pending' => null );
		if ( $n >= 3 && $since <= Store::now( -3 * DAY_IN_SECONDS ) ) {
			$was = in_array( $u['state'], array( 'live', 'unlisted' ), true ) && (int) $u['snapshot_id'];
			Store::set_url( $u['id'], $set + array( 'state' => 'gone', 'next_check' => Store::now( 60 * DAY_IN_SECONDS ) ) );
			if ( $was ) {
				Differ::record( $comp, $u, 'deleted', 2, __( 'Page deleted', 'seo-suite' ), '' !== $u['title'] ? $u['title'] : $u['url'], '' );
				Products::removed( $comp, $u );
			}
			return;
		}
		if ( 'new' === $u['state'] ) {
			$set['state'] = 'error';
		}
		Store::set_url( $u['id'], $set + array( 'next_check' => Store::now( DAY_IN_SECONDS + 3600 ) ) );
	}

	/** Remember whether a moved lastmod really meant a change. */
	public static function score( array $comp, array $u, $changed ) {
		if ( ! ( (int) $u['flags'] & 2 ) ) {
			return;
		}
		$c = Store::get( $comp['id'] );
		$k = $changed ? 'lm_hit' : 'lm_miss';
		Store::info( $comp['id'], array( $k => ( isset( $c['info'][ $k ] ) ? (int) $c['info'][ $k ] : 0 ) + 1 ) );
		Store::set_url( $u['id'], array( 'flags' => (int) $u['flags'] & ~2 ) );
	}

	/* Crawl health ------------------------------------------------------------- */

	private static function outcome( array $comp, $res ) {
		if ( is_wp_error( $res ) ) {
			$code = str_replace( 'seo_suite_fetch_', '', $res->get_error_code() );
			if ( 'wait' === $code ) {
				return false;
			}
			if ( in_array( $code, array( 'network', 'robots_down', 'dns', 'http' ), true ) ) {
				self::strike( $comp, $res->get_error_message(), false );
			} elseif ( 'robots' === $code && 'new' === $comp['health'] ) {
				Store::update( $comp['id'], array( 'health' => 'robots' ) );
			}
			return true;
		}
		if ( in_array( $res['status'], array( 401, 403, 429, 503 ), true ) || $res['status'] >= 500 ) {
			self::strike( $comp, 'HTTP ' . $res['status'], 429 === $res['status'], $res['retry'] );
		} elseif ( 'ok' !== $comp['health'] || $comp['fails'] || ! empty( $comp['info']['strike'] ) ) {
			if ( 'blocked' === $comp['health'] ) {
				Store::log( $comp['id'], 'health', '', 0, 0, 0, 'reachable again' );
			}
			Store::update( $comp['id'], array( 'health' => 'ok', 'fails' => 0, 'wait_until' => null ) );
			Store::info( $comp['id'], array( 'strike' => null, 'why' => null ) );
		}
		return true;
	}

	private static function strike( array $comp, $why, $now, $retry = 0 ) {
		$c      = Store::get( $comp['id'] );
		$strike = ( isset( $c['info']['strike'] ) ? (int) $c['info']['strike'] : 0 ) + 1;
		if ( $strike < 3 && ! $now ) {
			Store::info( $comp['id'], array( 'strike' => $strike, 'why' => $why ) );
			return;
		}
		$fails   = min( 250, $c['fails'] + 1 );
		$blocked = $fails >= count( self::BACKOFF );
		$wait    = max( self::BACKOFF[ min( $fails, count( self::BACKOFF ) ) - 1 ], min( WEEK_IN_SECONDS, (int) $retry ) );
		Store::update( $comp['id'], array( 'fails' => $fails, 'health' => $blocked ? 'blocked' : 'slow', 'wait_until' => Store::now( $wait ) ) );
		Store::info( $comp['id'], array( 'strike' => 0, 'why' => $why ) );
		Store::log( $comp['id'], 'health', '', 0, 0, 0, $why . ', waiting ' . round( $wait / 3600 ) . ' h' );
		if ( $blocked && 'blocked' !== $c['health'] ) {
			/* translators: 1: competitor, 2: reason */
			Alerts::add( 'competitor', 'blocked', 2, sprintf( __( '%1$s cannot be read (%2$s). It is tried again once a week.', 'seo-suite' ), $c['name'], $why ), array( 'url' => $c['home'] ), array( 'ref' => $c['id'] ) );
		}
	}

	/** Look at one competitor now. */
	public static function now( $id ) {
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return false;
		}
		$c = Store::get( $id );
		if ( ! $c || 'active' !== $c['status'] ) {
			return false;
		}
		Store::update( $id, array( 'wait_until' => null ) + ( empty( $c['info']['run'] ) ? array( 'next_run' => Store::now() ) : array() ) );
		wp_clear_scheduled_hook( self::NOW );
		wp_schedule_single_event( time() + 5, self::NOW );
		return true;
	}
}
