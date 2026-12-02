<?php
/**
 * Background automation: queue worker, site scan, publish hook, bulk action.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Indexables\Sync;

defined( 'ABSPATH' ) || exit;

final class Queue {

	const CRON     = 'seo_suite_ai_tick';
	const SCHEDULE = 'seo_suite_ai_5min';
	const PAUSE    = 'seo_suite_ai_pause';

	/** How often one page may hit a temporary service error before it is marked as failed. */
	const MAX_ATTEMPTS = 5;

	public function register() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ) );
		add_action( 'seo_suite_ai_settings_updated', array( $this, 'maybe_schedule' ) );
		add_action( self::CRON, array( $this, 'tick' ) );
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 20, 3 );
		add_action( 'post_updated', array( $this, 'on_update' ), 20, 1 );
		add_action( Sync::CRON, array( 'SEO_Suite\AI\Store', 'purge' ) );
		add_action( 'seo_suite_deactivated', array( __CLASS__, 'unschedule' ) );
	}

	public function schedules( $schedules ) {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (SEO Suite AI Agent)', 'seo-suite' ),
		);
		return $schedules;
	}

	public function maybe_schedule() {
		$on = Settings::automatic() && Settings::is_configured();
		if ( $on && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 60, self::SCHEDULE, self::CRON );
		} elseif ( ! $on ) {
			self::unschedule();
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/* Queue --------------------------------------------------------------- */

	/** Add a page to the queue. Returns the proposal ID or 0. */
	public static function enqueue( $post_id, $run_mode = 'bulk', array $payload = array() ) {
		$post_id = (int) $post_id;
		if ( ! Optimizer::allowed( $post_id, in_array( $run_mode, array( 'manual', 'insight' ), true ) ) ) {
			return 0;
		}
		$asked = in_array( $run_mode, array( 'manual', 'insight', 'mcp' ), true );
		foreach ( Store::open_rows( $post_id ) as $row ) {
			if ( ! $asked ) {
				return $row['id']; // Background work never adds to a page that is already being handled.
			}
			if ( self::same_request( $row['payload'], $payload ) && 'pending' !== $row['status'] ) {
				if ( 'queued' === $row['status'] && $row['run_mode'] !== $run_mode ) {
					Store::update( $row['id'], array( 'run_mode' => $run_mode ) ); // Move it ahead of background work.
				}
				return $row['id'];
			}
		}
		if ( ! $asked && ( self::cooling( $post_id ) || self::held( $post_id, isset( $payload['reasons'] ) ? (array) $payload['reasons'] : array( $run_mode ) ) || Store::auto_runs( $post_id ) >= 2 ) ) {
			return 0;
		}
		return Store::insert( $post_id, 'queued', $run_mode, $payload );
	}

	/** Store a ready-made suggestion; older waiting items for the same fields make room for it. */
	public static function propose( $post_id, $run_mode, array $payload ) {
		$keys = array_column( isset( $payload['items'] ) ? $payload['items'] : array(), 'key' );
		foreach ( Store::open_rows( $post_id ) as $row ) {
			if ( 'pending' === $row['status'] ) {
				self::close_items( $row, 'replaced', __( 'Replaced by a newer suggestion.', 'seo-suite' ), $keys );
			}
		}
		$payload['fp'] = Fingerprint::of( $post_id );
		return Store::insert( $post_id, 'pending', $run_mode, $payload );
	}

	private static function same_request( array $a, array $b ) {
		$pick = static function ( array $p ) {
			$fields = isset( $p['fields'] ) ? (array) $p['fields'] : array();
			sort( $fields );
			return array( $fields, isset( $p['keyword'] ) ? trim( (string) $p['keyword'] ) : '' );
		};
		return $pick( $a ) === $pick( $b );
	}

	/** A recent change is still being measured: remember the reasons and look at the page once when that is over. */
	private static function held( $post_id, array $reasons ) {
		$until = (string) apply_filters( 'seo_suite_ai_wait_until', '', 'post', $post_id );
		if ( '' === $until ) {
			return false;
		}
		foreach ( $reasons as $r ) {
			do_action( 'seo_suite_ai_bundle', 'post', $post_id, (string) $r, $until );
		}
		return true;
	}

	/** Waiting time after the last result. A real rewrite of the page ends it early. */
	public static function cooling( $post_id ) {
		$row = Store::cooling_row( $post_id );
		if ( ! $row ) {
			return false;
		}
		return ! isset( $row['payload']['fp'] ) || 'major' !== Fingerprint::compare( $row['payload']['fp'], Fingerprint::of( $post_id ) );
	}

	/** A page was saved: suggestions made for its old text are outdated after a real rewrite. */
	public function on_update( $post_id ) {
		if ( Applier::$busy || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$now = null;
		foreach ( Store::open_rows( $post_id ) as $row ) {
			if ( 'pending' !== $row['status'] || ! isset( $row['payload']['fp'] ) ) {
				continue;
			}
			$now = null === $now ? Fingerprint::of( $post_id ) : $now;
			if ( 'major' === Fingerprint::compare( $row['payload']['fp'], $now ) ) {
				self::close_items( $row, 'outdated', __( 'The page was rewritten after this suggestion was made.', 'seo-suite' ) );
			}
		}
	}

	/** Close the items that still wait in a row: "outdated" (page rewritten) or "replaced" (newer suggestion). */
	private static function close_items( array $row, $how, $note, $keys = null ) {
		$items   = isset( $row['payload']['items'] ) ? $row['payload']['items'] : array();
		$applied = false;
		$left    = false;
		foreach ( $items as $n => $i ) {
			if ( in_array( $i['status'], array( 'pending', 'stale' ), true ) ) {
				if ( null !== $keys && ! in_array( $i['key'], $keys, true ) ) {
					$left = true;
					continue;
				}
				$items[ $n ]['status'] = 'outdated' === $how ? 'stale' : 'replaced';
				$items[ $n ]['why']    = 'outdated' === $how ? 'rewritten' : 'newer';
			} elseif ( 'applied' === $i['status'] ) {
				$applied = true;
			}
		}
		$status = $left ? 'pending' : ( $applied && 'replaced' === $how ? 'applied' : $how );
		Store::update( $row['id'], array( 'payload' => array_merge( $row['payload'], array( 'items' => $items ) ), 'status' => $status, 'note' => $left ? $row['note'] : $note ) );
	}

	public function on_transition( $new, $old, $post ) {
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return;
		}
		if ( Applier::$busy || 'publish' !== $new || 'publish' === $old ) {
			return;
		}
		if ( ! Settings::automatic() || ! Settings::get( 'auto_on_publish' ) || ! Settings::is_configured() ) {
			return;
		}
		self::enqueue( $post->ID, 'publish' );
	}

	/* Pause --------------------------------------------------------------- */

	/**
	 * Tell a service problem (which would fail every page) from a problem with one page.
	 *
	 * @return array{reason:string,manual:bool}|null Null for a page problem.
	 */
	public static function service_problem( \WP_Error $error ) {
		$code = $error->get_error_code();
		if ( 'seo_suite_ai_nokey' === $code ) {
			return array( 'reason' => 'nokey', 'manual' => true );
		}
		if ( 'seo_suite_ai_http' === $code ) {
			return array( 'reason' => 'network', 'manual' => false );
		}
		if ( 'seo_suite_ai_api' !== $code ) {
			return null;
		}
		$data = (array) $error->get_error_data();
		$http = isset( $data['http_code'] ) ? (int) $data['http_code'] : 0;
		$text = strtolower( ( isset( $data['reason'] ) ? $data['reason'] : '' ) . ' ' . $error->get_error_message() );
		if ( 402 === $http || ( $http < 500 && preg_match( '/insufficient_quota|billing_error|credit balance|insufficient (balance|credit)/', $text ) ) ) {
			return array( 'reason' => 'billing', 'manual' => true );
		}
		if ( 401 === $http || 403 === $http || ( 400 === $http && preg_match( '/api[ _]key/', $text ) ) ) {
			return array( 'reason' => 'auth', 'manual' => true );
		}
		if ( 404 === $http || ( 400 === $http && preg_match( '/model_not_found|(invalid|unknown) model|not a valid model|model .*(not found|not exist)/', $text ) ) ) {
			return array( 'reason' => 'model', 'manual' => true );
		}
		if ( 429 === $http ) {
			return array( 'reason' => 'rate', 'manual' => false );
		}
		if ( $http >= 500 || 408 === $http || 0 === $http ) {
			return array( 'reason' => 'outage', 'manual' => false );
		}
		return null;
	}

	/**
	 * Stop sending pages. Temporary problems are retried after 5, 10, 20, 40, then 60 minutes;
	 * key, billing and model problems wait until someone fixes them.
	 */
	public static function pause( array $problem, \WP_Error $error ) {
		$old   = self::pause_state();
		$fails = $problem['manual'] ? 1 : 1 + ( $old && ! $old['manual'] ? $old['fails'] : 0 );
		$data  = (array) $error->get_error_data();
		$delay = max( min( HOUR_IN_SECONDS, 5 * MINUTE_IN_SECONDS * pow( 2, min( 6, $fails - 1 ) ) ), min( DAY_IN_SECONDS, isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 0 ) );
		$state = array(
			'reason'  => $problem['reason'],
			'manual'  => (bool) $problem['manual'],
			'message' => substr( wp_strip_all_tags( $error->get_error_message() ), 0, 400 ),
			'since'   => $old ? $old['since'] : time(),
			'until'   => $problem['manual'] ? 0 : time() + (int) $delay,
			'fails'   => $fails,
		);
		update_option( self::PAUSE, $state, false );
		return $state;
	}

	/** The last unresolved problem, even when its waiting time is over. */
	public static function pause_state() {
		$state = get_option( self::PAUSE, array() );
		if ( ! is_array( $state ) || empty( $state['reason'] ) ) {
			return null;
		}
		return array_merge( array( 'manual' => false, 'message' => '', 'since' => 0, 'until' => 0, 'fails' => 1 ), $state );
	}

	/** What is blocking the queue right now, or null. A pause set by a person comes first. */
	public static function paused() {
		$held = Gate::held();
		if ( $held ) {
			return array( 'reason' => 'held', 'manual' => true, 'message' => '' !== $held['why'] ? $held['why'] : __( 'Paused by an administrator.', 'seo-suite' ), 'since' => (int) $held['at'], 'until' => 0, 'fails' => 1, 'by' => (int) $held['by'] );
		}
		$state = self::pause_state();
		return $state && ( $state['manual'] || $state['until'] > time() ) ? $state : null;
	}

	/** The service works again. Does not lift a pause set by a person. */
	public static function resume() {
		if ( self::pause_state() ) {
			delete_option( self::PAUSE );
		}
	}

	/* Worker -------------------------------------------------------------- */

	public function tick() {
		if ( ! Settings::automatic() || ! Settings::is_configured() || Gate::stopped() || self::paused() ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$result = self::process( (int) Settings::get( 'batch_size' ) );
		if ( $result['limit'] || $result['paused'] || $result['busy'] ) {
			return;
		}
		if ( Batch::on() ) {
			Budget::$mode = 'scan';
			Batch::submit();
			Budget::$mode = 'manual';
		}
		if ( 0 === $result['remaining'] && Settings::get( 'auto_scan' ) ) {
			$done = (int) get_option( 'seo_suite_ai_scan_done', 0 );
			if ( 0 === $done || time() - $done > WEEK_IN_SECONDS ) {
				self::scan_chunk();
			}
		}
	}

	/**
	 * Work through up to $limit queued pages.
	 *
	 * @return array{done:int,failed:int,remaining:int,limit:bool,paused:bool,busy:bool,error:string}
	 */
	public static function process( $limit ) {
		$out   = array( 'done' => 0, 'failed' => 0, 'remaining' => 0, 'limit' => false, 'paused' => false, 'busy' => false, 'error' => '' );
		$limit = max( 1, (int) $limit );
		Batch::keep();
		$stop  = self::barred();
		$rows  = $stop ? array() : Store::next_queued( $limit + 5 );
		foreach ( $rows as $row ) {
			if ( $out['done'] + $out['failed'] >= $limit ) {
				break;
			}
			$stop = self::barred(); // Someone may have pressed Pause or Stop since the last page.
			if ( $stop ) {
				break;
			}
			$res = self::step( $row );
			if ( is_wp_error( $res ) ) {
				$out['busy']  = true;
				$out['error'] = $res->get_error_message();
				break;
			}
			if ( 'busy' === $res ) {
				continue; // Another process took it.
			}
			if ( 'paused' === $res ) {
				$stop = self::barred();
				break;
			}
			if ( 'limit' === $res ) {
				$out['limit'] = true;
				$out['error'] = self::$limit_text;
				break;
			}
			if ( 'failed' === $res ) {
				$out['failed']++;
			} else {
				$out['done']++;
			}
		}
		if ( $stop ) {
			$out['paused'] = true;
			$out['error']  = $stop['message'];
		}
		$counts          = Store::counts();
		$out['remaining'] = ( isset( $counts['queued'] ) ? $counts['queued'] : 0 ) + ( isset( $counts['running'] ) ? $counts['running'] : 0 );
		$open             = Batch::open();
		if ( $open || Batch::on() ) { // Those are not waiting for this worker.
			$out['batch']     = $open ? count( $open['rows'] ) : 0;
			$out['remaining'] = max( 0, $out['remaining'] - $out['batch'] - ( Batch::on() ? Store::batch_waiting() : 0 ) );
		}
		return $out;
	}

	/** Handle one row inside the shared place in line. @return string|\WP_Error Error when another task holds the place. */
	private static function step( array $row ) {
		$got = Gate::acquire( 'image' === self::type( $row ) ? 'image' : 'page' );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$id           = $row['id'];
		Gate::$alive  = static function () use ( $id ) {
			Store::touch( $id );
		};
		Budget::$mode = $row['run_mode'];
		Budget::$task = 'row-' . $id;
		try {
			return self::run_row( $row );
		} finally {
			Budget::$mode = 'manual';
			Budget::$task = '';
			Gate::$alive  = null;
			Gate::release();
		}
	}

	/**
	 * Handle one queued row now, for a person who is waiting for it (an image). Same rules as the worker.
	 *
	 * @return string|\WP_Error ok|failed|skipped|limit|paused|busy, or why nothing was sent.
	 */
	public static function run_one( $id ) {
		$row = Store::get( (int) $id );
		if ( ! $row || 'queued' !== $row['status'] ) {
			return 'busy';
		}
		$stop = self::barred();
		if ( $stop ) {
			return new \WP_Error( 'seo_suite_ai_stopped', $stop['message'], array( 'status' => 423 ) );
		}
		$res = self::step( $row );
		if ( 'limit' === $res ) {
			return new \WP_Error( 'seo_suite_ai_limit', self::$limit_text, array( 'status' => 429 ) );
		}
		if ( 'paused' === $res ) { // The service could not be reached or refused: say why instead of "waiting".
			$p = self::paused();
			return new \WP_Error( 'seo_suite_ai_paused', $p ? $p['message'] : __( 'The AI service did not answer. Please try again later.', 'seo-suite' ), array( 'status' => 503 ) );
		}
		return $res;
	}

	/** term, image or post. */
	public static function type( array $row ) {
		$t = isset( $row['object_type'] ) ? $row['object_type'] : 'post';
		return in_array( $t, array( 'term', 'image' ), true ) ? $t : 'post';
	}

	/** What keeps the queue from running: everything stopped, or a pause. */
	private static function barred() {
		$e = Gate::check();
		return $e ? array( 'message' => $e->get_error_message() ) : self::paused();
	}

	/** Why the last request was refused. */
	private static $limit_text = '';

	private static function fp( $id, $type ) {
		if ( 'image' === $type ) {
			return Image_Agent::fingerprint( $id );
		}
		return 'term' === $type ? \SEO_Suite\Content\Terms::fingerprint( $id ) : Fingerprint::of( $id );
	}

	/** @return string ok|failed|skipped|limit|paused|busy */
	private static function run_row( array $row ) {
		$ctx = self::ready( $row );
		if ( ! is_array( $ctx ) ) {
			return $ctx;
		}
		$type = self::type( $row );
		if ( 'image' === $type ) {
			$res = Image_Agent::generate( $row['object_id'], $ctx['args'] );
		} else {
			$res = 'term' === $type ? Term_Agent::generate( $row['object_id'], $ctx['args'] ) : Optimizer::generate( $row['object_id'], $ctx['args'] );
		}
		return self::finish( $row, $ctx, $res );
	}

	/** Take a row and see whether it may be handled. @return array|string Context, or what happened instead. */
	public static function ready( array $row ) {
		$id      = $row['id'];
		$post_id = $row['object_id'];
		$type    = self::type( $row );
		$manual  = in_array( $row['run_mode'], array( 'manual', 'insight', 'mcp' ), true );

		if ( ! Store::claim( $id ) ) {
			return 'busy';
		}

		// The process that had it died while a request was on its way. Sending it again could pay twice.
		if ( 'running' === $row['status'] && Store::lost( 'row-' . $id ) ) {
			self::lose( $id );
			return 'failed';
		}

		// One job per page, and never pay twice for the same request.
		foreach ( Store::open_rows( $post_id, $type ) as $other ) {
			if ( $other['id'] === $id ) {
				continue;
			}
			if ( 'running' === $other['status'] && strtotime( $other['updated_at'] . ' UTC' ) > time() - Store::STALE_AFTER ) {
				Store::update( $id, array( 'status' => 'queued' ) );
				return 'busy';
			}
			// Written by a job that started after this request was made.
			$newer = ! empty( $other['payload']['job'] ) && $other['payload']['job'] > $row['created_at'];
			if ( 'pending' === $other['status'] && ( ! $manual || ( $newer && self::same_request( $other['payload'], $row['payload'] ) ) ) ) {
				Store::update( $id, array( 'status' => 'skipped', 'note' => __( 'A suggestion for this page is already waiting.', 'seo-suite' ) ) );
				return 'skipped';
			}
		}

		if ( 'image' === $type ) {
			$ok = Image_Agent::allowed( $post_id );
		} else {
			$ok = 'term' === $type ? Term_Agent::allowed( $post_id ) : Optimizer::allowed( $post_id, $manual );
		}
		if ( ! $ok ) {
			Store::update( $id, array( 'status' => 'skipped', 'note' => __( 'This content is not eligible (status, type, password or noindex).', 'seo-suite' ) ) );
			return 'skipped';
		}

		// "Only fill empty fields" also holds for pages a person sent.
		$args = array( 'all' => $manual && 'empty_only' !== Settings::get( 'overwrite' ), 'background' => ! $manual );
		$fp   = self::fp( $post_id, $type );
		$job  = gmdate( 'Y-m-d H:i:s' );
		if ( ! empty( $row['payload']['fields'] ) ) {
			unset( $args['all'] );
			$args['fields'] = (array) $row['payload']['fields'];
		}
		if ( ! empty( $row['payload']['keyword'] ) ) {
			$args['keyword'] = (string) $row['payload']['keyword'];
		}
		if ( 'image' === $type ) {
			$args = array( 'again' => ! empty( $row['payload']['again'] ), 'background' => ! $manual );
		}
		return array( 'args' => $args, 'fp' => $fp, 'job' => $job );
	}

	/** Store what came back. @return string ok|failed|skipped|limit|paused */
	public static function finish( array $row, array $ctx, $res ) {
		$id      = $row['id'];
		$post_id = $row['object_id'];
		$type    = self::type( $row );
		$args    = $ctx['args'];
		$fp      = $ctx['fp'];
		$job     = $ctx['job'];
		$tries   = isset( $row['payload']['attempts'] ) ? (int) $row['payload']['attempts'] : 0;
		unset( $row['payload']['attempts'] );
		if ( is_wp_error( $res ) ) {
			if ( Gate::waits( $res ) ) {
				Store::update( $id, array( 'status' => 'queued' ) );
				self::$limit_text = $res->get_error_message();
				return 'limit';
			}
			$problem = self::service_problem( $res );
			if ( Gate::unsure( $res ) ) {
				self::lose( $id, $res->get_error_message() );
				if ( $problem ) {
					self::pause( $problem, $res );
					return 'paused';
				}
				return 'failed';
			}
			if ( in_array( $res->get_error_code(), array( 'seo_suite_ai_task', 'seo_suite_ai_toolong' ), true ) ) { // The next try would end the same way.
				Store::update( $id, array( 'status' => 'failed', 'note' => $res->get_error_message(), 'payload' => $row['payload'], 'next_at' => null ) );
				return 'failed';
			}
			if ( ! $problem ) {
				if ( 'seo_suite_ai_thin' === $res->get_error_code() ) {
					Store::update( $id, array( 'status' => 'skipped', 'note' => $res->get_error_message(), 'payload' => array_merge( $row['payload'], array( 'fp' => $fp ) ) ) );
					return 'skipped';
				}
				self::resume(); // The service answered; only this page is the problem.
				$again = isset( $row['payload']['retries'] ) ? (int) $row['payload']['retries'] : 0;
				$next  = $again < 2 ? gmdate( 'Y-m-d H:i:s', time() + ( $again ? DAY_IN_SECONDS : HOUR_IN_SECONDS ) ) : null;
				Store::update( $id, array( 'status' => 'failed', 'note' => $res->get_error_message(), 'payload' => array_merge( $row['payload'], array( 'retries' => $again + 1 ) ), 'next_at' => $next ) );
				return 'failed';
			}
			self::pause( $problem, $res );
			$tries += $problem['manual'] ? 0 : 1;
			if ( $tries >= self::MAX_ATTEMPTS ) {
				// For example a page that always times out: do not let it block the rest.
				Store::update( $id, array( 'status' => 'failed', 'note' => $res->get_error_message(), 'payload' => $row['payload'] ) );
			} else {
				Store::update( $id, array( 'status' => 'queued', 'payload' => array_merge( $row['payload'], array( 'attempts' => $tries ) ) ) );
			}
			return 'paused';
		}
		if ( $res['changes'] || $res['tokens_in'] ) { // A request was really made.
			self::resume();
		}
		if ( ! $res['changes'] ) {
			Store::update( $id, array( 'status' => 'skipped', 'note' => __( 'Nothing to improve.', 'seo-suite' ), 'payload' => array_merge( $row['payload'], array( 'fp' => $fp ) ), 'provider' => $res['provider'], 'model' => $res['model'], 'tokens_in' => $res['tokens_in'], 'tokens_out' => $res['tokens_out'] ) );
			return 'skipped';
		}

		$new_keys = array_column( $res['changes'], 'key' );
		foreach ( Store::open_rows( $post_id, $type ) as $other ) {
			if ( $other['id'] !== $id && 'pending' === $other['status'] ) {
				self::close_items( $other, 'replaced', __( 'Replaced by a newer suggestion.', 'seo-suite' ), $new_keys );
			}
		}
		Store::update(
			$id,
			array(
				'status'     => 'pending',
				'payload'    => array_merge(
					$row['payload'],
					array(
						'items'     => $res['changes'],
						'rationale' => $res['rationale'],
						'fp'        => $fp,
						'job'       => $job,
						'meta'      => self::record( $res, $args, $row['run_mode'] ),
					)
				),
				'provider'   => $res['provider'],
				'model'      => $res['model'],
				'tokens_in'  => $res['tokens_in'],
				'tokens_out' => $res['tokens_out'],
				'note'       => '',
			)
		);

		$mode = (string) Settings::get( 'mode' );
		if ( 'review' !== $mode && 'post' === $type ) { // Categories and image texts always wait for a person.
			$keys = array();
			foreach ( $res['changes'] as $c ) {
				// Page text and social text are never published without a person, in any mode.
				if ( ! Applier::is_auto_key( $c['key'] ) || ( 'empty_only' === Settings::get( 'overwrite' ) && '' !== $c['old'] ) ) {
					continue;
				}
				if ( in_array( Ownership::state( $c['key'], $post_id, $c['old'] ), array( 'empty', 'ai' ), true ) ) {
					$keys[] = $c['key'];
				}
			}
			if ( $keys ) {
				Applier::apply( $id, $keys, array(), false, true );
			}
		}
		return 'ok';
	}

	/** A request was sent and its answer is lost. Only a person sends it again. */
	public static function lose( $id, $why = '' ) {
		$note = __( 'The answer got lost, but the service may have charged for it. Queue the page again if you want to repeat it.', 'seo-suite' );
		Store::update( $id, array( 'status' => 'failed', 'note' => trim( $note . ' ' . $why ), 'next_at' => null ) );
		Store::give_up( 'row-' . $id );
	}

	/** What the AI saw and how it was set up, so a result can be understood later. */
	public static function record( array $res, array $args, $mode ) {
		$cost = Budget::cost( $res['model'], $res['tokens_in'], $res['tokens_out'] );
		return array_merge(
			array(
				'mode'      => $mode,
				'prompt'    => Optimizer::PROMPT_VERSION,
				'plugin'    => SEO_SUITE_VERSION,
				'overwrite' => (string) Settings::get( 'overwrite' ),
				'language'  => (string) Settings::get( 'language' ),
				'fields'    => isset( $args['fields'] ) ? array_values( (array) $args['fields'] ) : 'default',
				'cost'      => null === $cost || ! isset( $res['factor'] ) ? $cost : $cost * $res['factor'], // Without search fees; the log has those.
			),
			! empty( $res['fallback'] ) ? array( 'fallback' => $res['fallback'] ) : array(),
			isset( $res['evidence'] ) ? array( 'evidence' => $res['evidence'] ) : array()
		);
	}

	/* Scan ---------------------------------------------------------------- */

	/** Published pages the agent may look at: the most a full scan can queue. */
	public static function scan_size() {
		$n = 0;
		foreach ( Settings::post_types() as $type ) {
			$n += (int) wp_count_posts( $type )->publish;
		}
		return $n;
	}

	/**
	 * Look at the next 50 published pages and queue the ones that need work.
	 *
	 * @param bool $reset Start again from the first page.
	 * @return array{scanned:int,queued:int,done:bool}
	 */
	public static function scan_chunk( $reset = false ) {
		global $wpdb;
		if ( $reset ) {
			update_option( 'seo_suite_ai_scan_cursor', 0, false );
		}
		$cursor = (int) get_option( 'seo_suite_ai_scan_cursor', 0 );
		$types  = Settings::post_types();
		if ( ! $types ) {
			return array( 'scanned' => 0, 'queued' => 0, 'done' => true );
		}
		$ph = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_password = '' AND post_type IN ({$ph}) ORDER BY ID ASC LIMIT 50", array_merge( array( $cursor ), $types ) ) );

		$queued = 0;
		foreach ( (array) $ids as $post_id ) {
			$post_id = (int) $post_id;
			$cursor  = $post_id;
			if ( ! Optimizer::allowed( $post_id ) || Store::open_id( $post_id ) || self::cooling( $post_id ) ) {
				continue;
			}
			if ( Optimizer::needs( $post_id, true ) && ! self::held( $post_id, array( 'scan' ) ) && Store::auto_runs( $post_id ) < 2 && Store::insert( $post_id, 'queued', 'scan' ) ) {
				$queued++;
			}
		}
		update_option( 'seo_suite_ai_scan_cursor', $cursor, false );
		$done = count( (array) $ids ) < 50;
		if ( $done ) {
			update_option( 'seo_suite_ai_scan_cursor', 0, false );
			update_option( 'seo_suite_ai_scan_done', time(), false );
		}
		return array( 'scanned' => count( (array) $ids ), 'queued' => $queued, 'done' => $done );
	}
}
