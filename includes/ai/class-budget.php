<?php
/**
 * What the AI costs, and the limits that stop it. A model with an unknown price is shown as unknown, never guessed.
 *
 * Before a request is sent, the most it may cost is written to the log. The real cost replaces it afterwards. A request
 * whose outcome is unknown (no answer, crash) keeps the full amount, because the service may have charged for it.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Database;

defined( 'ABSPATH' ) || exit;

final class Budget {

	/** Who is asking right now: manual, scan, publish, competitor, content ... Set by the code that starts a request. */
	public static $mode = 'manual';

	/** The piece of work that shares one money limit, for example "row-12". Empty = each request on its own. */
	public static $task = '';

	/** What the next HTTP request is for: kind, object, task. Set by Client. */
	public static $for = null;

	const BACKGROUND = array( 'scan', 'publish', 'bulk', 'competitor', 'report', 'visibility' );

	/** Background work leaves this share of the daily requests for people. */
	const SHARE = array(
		'scan'       => 0.4,
		'competitor' => 0.2,
		'report'     => 0.2,
		'visibility' => 0.1,
	);

	/** Background work stops at this share of every limit; people are warned from here on. */
	const WARN = 0.8;

	/** Used when the saved number is missing or 0. */
	const DAILY = 20;

	const TESTS = 10;

	/** Longest request, instructions included (bytes). */
	const MAX_PROMPT = 150000;

	/** What one web search may add to the input. */
	const SEARCH_TOKENS = 10000;
	const IMAGE_TOKENS  = 1600;

	/** USD per million tokens: input, output. Longest matching prefix wins. */
	const PRICES = array(
		'claude-opus-5-5'   => array( 4, 20 ),
		'claude-sonnet-5-5' => array( 2, 10 ),
		'claude-haiku-5-5'  => array( 0.10, 0.50 ),
	);

	/** USD per 1,000 web searches. */
	const SEARCH_PRICES = array( 'anthropic' => 10 );

	/* Prices -------------------------------------------------------------- */

	/** @return array{0:float,1:float}|null */
	public static function price( $model ) {
		$model = strtolower( preg_replace( '#^.*/#', '', (string) $model ) );
		foreach ( preg_split( '/[\r\n]+/', (string) Settings::get( 'ai_prices', '' ) ) as $line ) {
			if ( preg_match( '/^\s*(\S+?)\s*[:=\s]\s*([\d.]+)\s*[\/,;\s]\s*([\d.]+)\s*$/', $line, $m ) && strtolower( preg_replace( '#^.*/#', '', $m[1] ) ) === $model ) {
				return array( (float) $m[2], (float) $m[3] );
			}
		}
		foreach ( self::PRICES as $prefix => $p ) {
			if ( 0 === strpos( $model, $prefix ) ) {
				return $p;
			}
		}
		return null;
	}

	/** @return float|null USD */
	public static function cost( $model, $in, $out ) {
		$p = self::price( $model );
		return $p ? ( (int) $in * $p[0] + (int) $out * $p[1] ) / 1000000 : null;
	}

	/** @return float|null USD for one web search */
	public static function search_price( $provider ) {
		$set = Settings::get( 'search_price', '' );
		if ( is_numeric( $set ) && (float) $set > 0 ) {
			return (float) $set / 1000;
		}
		return isset( self::SEARCH_PRICES[ $provider ] ) ? self::SEARCH_PRICES[ $provider ] / 1000 : null;
	}

	/** A cautious number of tokens for a text: rather too many than too few. */
	public static function tokens( $text ) {
		$text  = (string) $text;
		$ascii = strlen( preg_replace( '/[\x80-\xFF]+/', '', $text ) );
		return (int) ceil( $ascii / 3 + ( strlen( $text ) - $ascii ) / 2 );
	}

	/** All text in a request body. */
	public static function text( $payload ) {
		// An inline image is counted as IMAGE_TOKENS in ceiling(), not by the length of its encoded bytes.
		if ( is_array( $payload ) && isset( $payload['type'] ) && 'base64' === $payload['type'] ) {
			return '';
		}
		$out = '';
		foreach ( (array) $payload as $v ) {
			if ( is_string( $v ) && 0 === strncmp( $v, 'data:image/', 11 ) ) {
				continue;
			}
			$out .= is_scalar( $v ) ? $v . ' ' : ( null === $v ? '' : self::text( $v ) );
		}
		return $out;
	}

	/* Limits -------------------------------------------------------------- */

	private static function money( $key ) {
		return max( 0, (float) Settings::get( $key, 0 ) );
	}

	public static function daily_limit() {
		$n = (int) Settings::get( 'daily_limit' );
		return $n > 0 ? $n : self::DAILY;
	}

	/** @return array{day:float,month:float,task:float} USD, 0 = none */
	public static function limits() {
		return array( 'day' => self::money( 'daily_budget' ), 'month' => self::money( 'monthly_budget' ), 'task' => self::money( 'task_budget' ) );
	}

	/** Is any limit in dollars set? Then every price has to be known. */
	public static function priced() {
		return array_sum( self::limits() ) > 0;
	}

	/** @return array{cost:float|null,unknown:int,requests:int,open:float,unsure:float,limit:float} cost null = could not be read */
	public static function month() {
		return self::totals( gmdate( 'Y-m-01 00:00:00' ) ) + array( 'limit' => self::money( 'monthly_budget' ) );
	}

	public static function day() {
		return self::totals( gmdate( 'Y-m-d 00:00:00' ) ) + array( 'limit' => self::money( 'daily_budget' ) );
	}

	private static function totals( $since, $task = '' ) {
		global $wpdb;
		$t    = Database::table( 'ai_log' );
		$sql  = "SELECT COALESCE(SUM(cost),0) c, COALESCE(SUM(cost IS NULL AND tokens_in + tokens_out > 0),0) u, COUNT(*) n, COALESCE(SUM(IF(state = 'open', cost, 0)),0) o, COALESCE(SUM(IF(state = 'unsure', cost, 0)),0) x FROM `{$t}` WHERE created_at >= %s";
		$args = array( $since );
		if ( '' !== $task ) {
			$sql   .= ' AND task = %s';
			$args[] = $task;
		}
		$r = $wpdb->get_row( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! is_array( $r ) ) {
			return array( 'cost' => null, 'unknown' => 0, 'requests' => 0, 'open' => 0.0, 'unsure' => 0.0 );
		}
		return array( 'cost' => round( (float) $r['c'], 6 ), 'unknown' => (int) $r['u'], 'requests' => (int) $r['n'], 'open' => round( (float) $r['o'], 6 ), 'unsure' => round( (float) $r['x'], 6 ) );
	}

	/** Why a request may not be sent now, or null. */
	public static function refuse( $kind, $model = '' ) {
		$stop = Gate::check();
		if ( $stop ) {
			return $stop;
		}
		if ( in_array( self::$mode, self::BACKGROUND, true ) && Gate::held() ) {
			return new \WP_Error( 'seo_suite_ai_paused', __( 'Background AI work is paused by an administrator.', 'seo-suite' ), array( 'status' => 429 ) );
		}
		$e = self::over_count( $kind, 1 );
		if ( $e ) {
			return $e;
		}
		$model = '' !== $model ? $model : Settings::model();
		if ( 'keyword' !== $kind && self::priced() && null === self::price( $model ) ) {
			/* translators: %s: model */
			return self::error( sprintf( __( 'The price of the model %s is not known, so the budget could not be kept. Enter it under AI Agent > Settings > Model prices.', 'seo-suite' ), $model ) );
		}
		return self::over_money( true );
	}

	/** @param int $more Requests still to come (0 = the one to check is already in the log). */
	private static function over_count( $kind, $more ) {
		if ( 'keyword' === $kind ) { // Not an AI request; only money counts.
			return null;
		}
		if ( 'test' === $kind ) {
			if ( Store::usage_today( '', 'test' ) + $more > self::TESTS ) {
				/* translators: %d: tests per day */
				return self::error( sprintf( __( 'At most %d connection tests a day, because each one is a paid request. Try again tomorrow.', 'seo-suite' ), self::TESTS ) );
			}
			return null;
		}
		$limit = self::daily_limit();
		$used  = Store::usage_today() + $more;
		if ( $used > $limit ) {
			/* translators: %d: requests per day */
			return self::error( sprintf( __( 'The daily AI request limit (%d) has been reached. Raise it in the AI Agent settings or try again tomorrow.', 'seo-suite' ), $limit ) );
		}
		if ( in_array( self::$mode, self::BACKGROUND, true ) ) {
			if ( $used > ceil( $limit * self::WARN ) ) {
				return self::error( __( 'The rest of today\'s AI requests is kept for manual work.', 'seo-suite' ) );
			}
			$share = isset( self::SHARE[ self::$mode ] ) ? self::SHARE[ self::$mode ] : 0;
			if ( $share && Store::usage_today( self::$mode ) + $more > max( 1, floor( $limit * $share ) ) ) {
				return self::error( __( 'Today\'s share for background work has been used.', 'seo-suite' ) );
			}
		}
		return null;
	}

	/**
	 * @param bool   $before Nothing is booked yet: is there anything left? Otherwise: did the booked amount fit?
	 * @param string $task   Also keep the limit of this task.
	 */
	private static function over_money( $before, $task = '' ) {
		$part   = in_array( self::$mode, self::BACKGROUND, true ) ? self::WARN : 1;
		$eps    = 0.0000001;
		$limits = self::limits();
		foreach ( array( 'day', 'month' ) as $k ) {
			$limit = $limits[ $k ];
			if ( $limit <= 0 ) {
				continue;
			}
			$sum  = 'day' === $k ? self::day() : self::month();
			$used = $sum['cost'];
			if ( null === $used ) {
				return self::error( __( 'What was spent could not be read from the database, so nothing is sent.', 'seo-suite' ) );
			}
			$stop = $limit * $part;
			if ( $before ? $used >= $stop - $eps : $used > $stop + $eps ) {
				if ( 1 !== $part && $used < $limit ) {
					return self::error( __( 'The rest of the AI budget is kept for manual work.', 'seo-suite' ) );
				}
				if ( 'day' === $k ) {
					/* translators: 1: amount, 2: amount */
					$text = $before ? __( 'The daily AI budget ($%1$s) has been used up.', 'seo-suite' ) : __( 'The daily AI budget ($%1$s) has no room for this request. With it, up to $%2$s could be used.', 'seo-suite' );
				} else {
					/* translators: 1: amount, 2: amount */
					$text = $before ? __( 'The monthly AI budget ($%1$s) has been used up.', 'seo-suite' ) : __( 'The monthly AI budget ($%1$s) has no room for this request. With it, up to $%2$s could be used.', 'seo-suite' );
				}
				return self::error( sprintf( $text, number_format( $limit, 2 ), number_format( $used, 3 ) ) );
			}
		}
		if ( '' !== $task && $limits['task'] > 0 ) {
			$used = self::task_cost( $task );
			if ( null === $used || $used > $limits['task'] + $eps ) {
				/* translators: 1: amount, 2: amount */
				return self::error( sprintf( __( 'This task could cost $%2$s, more than its limit ($%1$s). Raise the limit per task in the AI Agent settings, or use a cheaper model.', 'seo-suite' ), number_format( $limits['task'], 2 ), null === $used ? '?' : number_format( $used, 3 ) ), 'seo_suite_ai_task' ); // Waiting would not help.
			}
		}
		return null;
	}

	/** @return float|null */
	private static function task_cost( $task ) {
		return self::totals( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), $task )['cost'];
	}

	private static function error( $msg, $code = 'seo_suite_ai_limit' ) {
		return new \WP_Error( $code, $msg, array( 'status' => 429 ) );
	}

	/* Reserve and settle --------------------------------------------------- */

	/** The most one request may cost. @return float|null USD; null = a price is not known */
	public static function ceiling( Provider $p, $tokens_in, array $opts, $factor = 1 ) {
		$n   = empty( $opts['web_search'] ) ? 0 : $p->max_searches( $opts );
		$fee = $n ? self::search_price( $p->id() ) : 0.0;
		$in  = (int) $tokens_in + self::IMAGE_TOKENS * count( isset( $opts['images'] ) ? (array) $opts['images'] : array() );
		// After each search the model reads everything so far again.
		$in  = $in * ( $n + 1 ) + self::SEARCH_TOKENS * $n * ( $n + 1 ) / 2;
		$c   = self::cost( $p->model(), $in, $p->output_limit( $opts ) );
		return null === $c || null === $fee ? null : $c * $factor + $fee * $n;
	}

	/** The number of web searches that fits the limit of the task, at least one. */
	public static function searches( Provider $p, $text, array $opts ) {
		$n     = $p->max_searches( $opts );
		$limit = self::limits()['task'];
		if ( $limit <= 0 || ! $p->caps_searches() ) {
			return $n;
		}
		$left = $limit - ( '' !== self::$task ? (float) self::task_cost( self::$task ) : 0 );
		$in   = self::tokens( $text ) + 500;
		while ( $n > 1 ) {
			$c = self::ceiling( $p, $in, array( 'max_searches' => $n ) + $opts );
			if ( null === $c || $c <= $left ) {
				break;
			}
			$n--;
		}
		return $n;
	}

	/**
	 * Book a request before it is sent. The row counts at once, so two processes can never both use the last cent.
	 *
	 * @return int|\WP_Error Log id.
	 */
	public static function reserve( Provider $p, array $payload, array $opts, $factor = 1, array $for = array() ) {
		$for  = $for ? $for : ( self::$for ? self::$for : array( 'kind' => 'direct', 'object' => 0, 'task' => '' ) );
		$kind = $for['kind'];
		$no   = self::refuse( $kind, $p->model() );
		if ( $no ) {
			return $no;
		}
		$text = self::text( $payload );
		if ( strlen( $text ) > (int) apply_filters( 'seo_suite_ai_max_prompt', self::MAX_PROMPT ) ) {
			return new \WP_Error( 'seo_suite_ai_toolong', __( 'The text for the AI is too long. Use a shorter page or lower the maximum page text in the settings.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$cost = self::ceiling( $p, self::tokens( $text ) + 500, $opts, $factor );
		if ( null === $cost && self::priced() ) {
			return self::error( __( 'The price of a web search is not known. Enter it under AI Agent > Settings > Web search fee, or switch web search off.', 'seo-suite' ) );
		}
		return self::book( $for, $p->id(), $p->model(), $cost );
	}

	/** Book an amount. Also used for the keyword service. @return int|\WP_Error */
	public static function book( array $for, $provider, $model, $cost ) {
		$for['task'] = empty( $for['task'] ) ? uniqid( 'one-', true ) : $for['task'];
		$id          = Store::open_log( $for, $provider, $model, $cost );
		if ( ! $id ) {
			return self::error( __( 'The request could not be written to the AI log, so it was not sent. Check the database tables under SEO Suite > Support.', 'seo-suite' ) );
		}
		// The row is already in the totals: whoever comes second sees both.
		$e = self::over_count( $for['kind'], 0 );
		$e = $e ? $e : self::over_money( false, $for['task'] );
		if ( $e ) {
			Store::drop_log( $id );
			return $e;
		}
		self::alert();
		return $id;
	}

	/**
	 * Replace the booked amount with what is known.
	 *
	 * @param string $state done|free|unsure. "unsure" keeps the booked amount.
	 * @param array  $u     tokens_in, tokens_out, searches, ok, error, model, provider, factor.
	 */
	public static function settle( $id, $state, array $u = array() ) {
		if ( ! $id ) {
			return;
		}
		$u += array( 'tokens_in' => 0, 'tokens_out' => 0, 'searches' => 0, 'ok' => false, 'error' => '', 'model' => '', 'provider' => '', 'factor' => 1 );
		$f  = array( 'ok' => $u['ok'] ? 1 : 0, 'error' => substr( (string) $u['error'], 0, 500 ), 'tokens_in' => (int) $u['tokens_in'], 'tokens_out' => (int) $u['tokens_out'], 'searches' => (int) $u['searches'], 'state' => $state );
		if ( 'free' === $state ) {
			$f['cost'] = 0;
		} elseif ( 'done' === $state ) {
			$cost      = self::cost( $u['model'], $u['tokens_in'], $u['tokens_out'] );
			$fee       = $u['searches'] ? self::search_price( $u['provider'] ) : 0.0;
			$f['cost'] = null === $cost || null === $fee ? null : $cost * $u['factor'] + $fee * $u['searches'];
		}
		Store::close_log( $id, $f );
		self::alert();
	}

	/* Screen --------------------------------------------------------------- */

	/** Limits that are nearly or fully used. @return array[] what, used, limit, full */
	public static function warnings() {
		$out  = array();
		$list = array(
			array( 'requests', Store::usage_today(), self::daily_limit() ),
			array( 'day', self::day()['cost'], self::limits()['day'] ),
			array( 'month', self::month()['cost'], self::limits()['month'] ),
		);
		foreach ( $list as $l ) {
			if ( null !== $l[1] && $l[2] > 0 && $l[1] >= $l[2] * self::WARN ) {
				$out[] = array( 'what' => $l[0], 'used' => round( $l[1], 4 ), 'limit' => $l[2], 'full' => $l[1] >= $l[2] );
			}
		}
		return $out;
	}

	/** One notice per limit and period. */
	private static function alert() {
		foreach ( array( 'day' => 'Y-m-d', 'month' => 'Y-m' ) as $k => $format ) {
			$limit = self::limits()[ $k ];
			if ( $limit <= 0 ) {
				continue;
			}
			$cost = ( 'day' === $k ? self::day() : self::month() )['cost'];
			$mark = 'seo_suite_ai_warned_' . $k;
			if ( null === $cost || $cost < $limit * self::WARN || gmdate( $format ) === get_option( $mark, '' ) ) {
				continue;
			}
			update_option( $mark, gmdate( $format ), false );
			/* translators: 1: percent, 2: amount */
			$title = 'day' === $k ? __( '%1$d%% of the daily AI budget ($%2$s) is used or reserved.', 'seo-suite' ) : __( '%1$d%% of the monthly AI budget ($%2$s) is used or reserved.', 'seo-suite' );
			\SEO_Suite\Evidence\Alerts::add( 'ai', 'budget', 2, sprintf( $title, (int) round( 100 * $cost / $limit ), number_format( $limit, 2 ) ), array(), array( 'key' => 'ai-budget-' . $k . '-' . gmdate( $format ) ) );
		}
	}

	/**
	 * Expected cost of a number of pages, from what past pages really used, and the most it may cost now.
	 * Null fields mean: not known.
	 *
	 * @return array{pages:int,based_on:int,tokens:int|null,low:float|null,high:float|null,max:float|null}
	 */
	public static function estimate( $pages, $kind = 'generate' ) {
		global $wpdb;
		$t     = Database::table( 'ai_log' );
		$model = Settings::model();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT tokens_in i, tokens_out o FROM `{$t}` WHERE kind = %s AND model = %s AND ok = 1 AND tokens_in > 0 ORDER BY id DESC LIMIT 50", $kind, $model ), ARRAY_A );
		$out  = array( 'pages' => (int) $pages, 'based_on' => count( $rows ), 'tokens' => null, 'low' => null, 'high' => null, 'max' => self::most( $pages ), 'model' => $model );
		if ( count( $rows ) < 3 ) {
			return $out;
		}
		$in            = array_sum( array_column( $rows, 'i' ) ) / count( $rows );
		$ou            = array_sum( array_column( $rows, 'o' ) ) / count( $rows );
		$n             = 'content' === $kind ? 2 * $pages : $pages; // A draft is an outline and a text.
		$out['tokens'] = (int) round( ( $in + $ou ) * $n );
		$c             = self::cost( $model, $in * $n, $ou * $n );
		if ( null !== $c ) {
			$out['low']  = round( $c * 0.7, 3 );
			$out['high'] = round( $c * 1.6, 3 );
		}
		return $out;
	}

	/** The limits allow at most this much for a number of tasks until midnight. @return float|null */
	private static function most( $pages ) {
		$l    = self::limits();
		$list = array();
		if ( $l['task'] > 0 ) {
			$list[] = $l['task'] * $pages;
		}
		foreach ( array( 'day', 'month' ) as $k ) {
			$sum = 'day' === $k ? self::day() : self::month();
			if ( $l[ $k ] > 0 && null !== $sum['cost'] ) {
				$list[] = max( 0, $l[ $k ] - $sum['cost'] );
			}
		}
		return $list ? round( min( $list ), 2 ) : null;
	}
}
