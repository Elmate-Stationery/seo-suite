<?php
/**
 * Content drafts, separate from SEO suggestions: queued → questions → draft → approved or rejected.
 *
 * A draft never reaches a page without a person approving exactly that draft. There is no bulk approval and no way to
 * force one through.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\AI\Applier;
use SEO_Suite\AI\Budget;
use SEO_Suite\AI\Fingerprint;
use SEO_Suite\AI\Gate;
use SEO_Suite\AI\Optimizer;
use SEO_Suite\AI\Ownership;
use SEO_Suite\AI\Queue;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Store;
use SEO_Suite\Capabilities;
use SEO_Suite\Database;
use SEO_Suite\Evidence\Audit;
use SEO_Suite\Evidence\Changes;
use SEO_Suite\Evidence\Opportunities;
use SEO_Suite\Evidence\Stability;
use SEO_Suite\Evidence\Urls;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Jobs {

	const CRON  = 'seo_suite_content_run';
	/** How often a draft may meet a problem before a person has to look at it. */
	const TRIES = 3;
	const BATCH = 10;
	const OPEN  = array( 'queued', 'running', 'questions', 'draft' );

	public function register() {
		add_action( self::CRON, array( __CLASS__, 'tick' ) );
		add_action( 'seo_suite_evidence_hourly', array( __CLASS__, 'recover' ) );
		add_action( 'seo_suite_evidence_daily', array( __CLASS__, 'purge' ) );
		add_action( 'seo_suite_deactivated', array( __CLASS__, 'unschedule' ) );
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	private static function t() {
		return Database::table( 'content_jobs' );
	}

	private static function now( $plus = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + $plus );
	}

	private static function err( $msg, $status = 400, $code = 'seo_suite_content' ) {
		return new \WP_Error( $code, $msg, array( 'status' => $status ) );
	}

	/* Rows ----------------------------------------------------------------------- */

	private static function row( array $r ) {
		$d = (array) json_decode( (string) $r['data'], true );
		return array(
			'id'        => (int) $r['id'],
			'brief'     => (int) $r['brief_id'],
			'type'      => $r['object_type'],
			'obj'       => (int) $r['object_id'],
			'mode'      => $r['mode'],
			'format'    => $r['format'],
			'status'    => $r['status'],
			'title'     => $r['title'],
			'base'      => $r['base_hash'],
			'change'    => (int) $r['change_id'],
			'note'      => $r['note'],
			'user'      => (int) $r['user_id'],
			'reviewer'  => (int) $r['reviewer_id'],
			'created'   => $r['created_at'],
			'updated'   => $r['updated_at'],
			'applied'   => $r['applied_at'],
			'next'      => $r['next_at'],
			'tokens'    => (int) $r['tokens_in'] + (int) $r['tokens_out'],
			'provider'  => $r['provider'],
			'model'     => $r['model'],
			'tries'     => (int) $r['tries'],
			'sections'  => isset( $d['sections'] ) ? (array) $d['sections'] : array(),
			'outline'   => isset( $d['outline'] ) ? (array) $d['outline'] : array(),
			'questions' => isset( $d['questions'] ) ? (array) $d['questions'] : array(),
			'answers'   => isset( $d['answers'] ) ? (array) $d['answers'] : array(),
			'checks'    => isset( $d['checks'] ) ? (array) $d['checks'] : array(),
			'undo'      => isset( $d['undo'] ) ? (array) $d['undo'] : array(),
			'edited'    => ! empty( $d['edited'] ),
		);
	}

	public static function get( $id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . self::t() . '` WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $r ? self::row( $r ) : null;
	}

	/** Change columns; "data" keys are merged into the stored data. */
	private static function set( $id, array $cols, array $data = array() ) {
		global $wpdb;
		if ( $data ) {
			$old          = $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM `' . self::t() . '` WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
			$cols['data'] = wp_json_encode( array_merge( (array) json_decode( (string) $old, true ), $data ) );
		}
		$cols['updated_at'] = self::now();
		$wpdb->update( self::t(), $cols, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function open_id( $type, $obj ) {
		global $wpdb;
		return $obj ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM `' . self::t() . "` WHERE object_type = %s AND object_id = %d AND status IN ('queued','running','questions','draft') ORDER BY id DESC LIMIT 1", $type, $obj ) ) : 0; // phpcs:ignore WordPress.DB
	}

	public static function of_brief( $brief ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM `' . self::t() . "` WHERE brief_id = %d AND status IN ('queued','running','questions','draft') LIMIT 1", $brief ) ); // phpcs:ignore WordPress.DB
	}

	/** Recent other drafts, for comparison. */
	public static function others( $id ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . self::t() . "` WHERE id <> %d AND status IN ('draft','applied') AND updated_at > %s ORDER BY id DESC LIMIT 60", $id, self::now( -90 * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map( array( __CLASS__, 'row' ), $rows );
	}

	public static function counts() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT status, COUNT(*) n FROM `' . self::t() . '` GROUP BY status', ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ $r['status'] ] = (int) $r['n'];
		}
		return $out;
	}

	public static function search( $status, $page = 1, $per = 20 ) {
		global $wpdb;
		$t = self::t();
		$w = 'open' === $status ? "status IN ('queued','running','questions','draft','failed')" : ( $status ? $wpdb->prepare( 'status = %s', $status ) : '1=1' );
		// phpcs:disable WordPress.DB
		$tot  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE {$w}" );
		$rows = (array) $wpdb->get_results( "SELECT * FROM `{$t}` WHERE {$w} ORDER BY FIELD(status,'draft','questions','running','queued','failed') , id DESC LIMIT " . (int) $per . ' OFFSET ' . ( max( 1, (int) $page ) - 1 ) * (int) $per, ARRAY_A );
		// phpcs:enable
		return array( 'items' => array_map( static function ( $r ) {
			$j = self::row( $r );
			return array_diff_key( self::present( $j ), array( 'sections' => 1, 'outline' => 1 ) );
		}, $rows ), 'total' => $tot, 'per' => $per, 'counts' => self::counts() );
	}

	/** For the screen. */
	public static function present( array $j, $full = false ) {
		$out            = array_diff_key( $j, array( 'undo' => 1, 'base' => 1 ) );
		$out['page']    = $j['obj'] ? Urls::describe( $j['type'], $j['obj'] ) : null;
		$out['can']     = $j['obj'] ? Urls::can_edit( $j['type'], $j['obj'] ) : current_user_can( 'edit_posts' );
		$out['stale']   = 'draft' === $j['status'] && '' !== self::moved( $j );
		$out['blocked'] = (bool) array_filter( $j['checks'], static function ( $c ) {
			return 'block' === $c['level'];
		} );
		if ( $full ) {
			$brief          = Briefs::get( $j['brief'] );
			$out['brief']   = $brief;
			$out['words']   = Text::word_count( Generator::html( $j['sections'] ) );
			$out['copy']    = Generator::render( $j['sections'], 'copy' === $j['format'] ? 'html' : $j['format'] );
			$out['preview'] = Preview::url( $j );
			$out['hold']    = $j['obj'] && 'draft' === $j['status'] ? self::hold( $j ) : null;
			$out['tz']      = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : 'UTC';
			$out['can_schedule'] = 'draft' === $j['status'] && self::can_schedule( $j, $brief );
			$made                = ! empty( $j['undo']['created'] ) ? get_post( (int) $j['undo']['created'] ) : null;
			$out['post_status']  = $made ? $made->post_status : '';
			$out['publish_at']   = $made && 'future' === $made->post_status ? $made->post_date : '';
			$out['edit']         = $made ? (string) get_edit_post_link( $made->ID, 'raw' ) : '';
			if ( $j['obj'] ) {
				$old         = self::content( $j['type'], $j['obj'] );
				$out['diff'] = 'copy' === $j['format'] ? '' : (string) wp_text_diff( self::lines( $old ), self::lines( self::result( $j, $old ) ), array( 'show_split_view' => true ) );
			}
		}
		return $out;
	}

	private static function lines( $html ) {
		return preg_replace( '/\n{3,}/', "\n\n", preg_replace( '#(</(p|h[1-6]|li|ul|ol)>)#i', "$1\n", preg_replace( '/<!--.*?-->\s*/s', '', (string) $html ) ) );
	}

	/* Starting ------------------------------------------------------------------- */

	/**
	 * Start a draft from a brief.
	 *
	 * @return int|\WP_Error
	 */
	public static function create( $brief_id, $opts = array() ) {
		global $wpdb;
		$b = Briefs::get( $brief_id );
		if ( ! $b || 'brief' !== $b['kind'] ) {
			return self::err( __( 'Not found.', 'seo-suite' ), 404 );
		}
		if ( ! Settings::is_configured() ) {
			return self::err( __( 'Connect an AI provider first (AI Agent > Settings).', 'seo-suite' ) );
		}
		if ( self::of_brief( $brief_id ) || self::open_id( $b['type'], $b['obj'] ) ) {
			return self::err( __( 'There is already an open draft for this page.', 'seo-suite' ), 409 );
		}
		$c = self::counts();
		if ( ( isset( $c['queued'] ) ? $c['queued'] : 0 ) + ( isset( $c['running'] ) ? $c['running'] : 0 ) >= self::BATCH ) {
			/* translators: %d: number of drafts */
			return self::err( sprintf( __( 'At most %d drafts are written at a time. Review the finished ones first.', 'seo-suite' ), self::BATCH ), 429 );
		}
		if ( $b['obj'] ) {
			if ( ! Urls::can_edit( $b['type'], $b['obj'] ) ) {
				return self::err( __( 'You may not edit this page.', 'seo-suite' ), 403 );
			}
			$m = Generator::modes( $b['type'], $b['obj'] );
			if ( '' === $m['mode'] ) {
				return self::err( $m['why'] ? $m['why'] : __( 'Not possible for this page.', 'seo-suite' ) );
			}
			$mode   = $m['mode'];
			$format = $m['format'];
			$base   = self::hash( $b['type'], $b['obj'] );
		} else {
			$pto = get_post_type_object( $b['data']['post_type'] );
			if ( ! $pto || ! in_array( $b['data']['post_type'], Settings::post_types(), true ) || ! current_user_can( $pto->cap->edit_posts ) ) {
				return self::err( __( 'The AI Agent may not create this content type, or you may not.', 'seo-suite' ), 403 );
			}
			$mode   = 'create';
			$format = function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( $b['data']['post_type'] ) ? 'blocks' : 'html';
			$base   = '';
		}
		// The person has to have seen who else aims at the phrase before anything is paid for.
		$con = Briefs::conflicts( $b['data']['primary'], $b['type'], $b['obj'], $b['id'] );
		if ( $con && empty( $opts['seen'] ) ) {
			return new \WP_Error( 'seo_suite_conflict', __( 'Other pages already aim at this phrase. Look at them first; improving one of them is often better.', 'seo-suite' ), array( 'status' => 409, 'conflicts' => $con ) );
		}
		if ( ! Generator::enough( $b ) ) {
			return Generator::thin();
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::t(),
			array(
				'brief_id'    => $b['id'],
				'object_type' => $b['type'],
				'object_id'   => $b['obj'],
				'mode'        => $mode,
				'format'      => $format,
				'status'      => 'queued',
				'title'       => mb_substr( $b['title'], 0, 190 ),
				'base_hash'   => $base,
				'data'        => wp_json_encode( array( 'prompt' => Generator::PROMPT_VERSION ) ),
				'user_id'     => get_current_user_id(),
				'created_at'  => self::now(),
				'updated_at'  => self::now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $b['opportunity'] ) {
			Opportunities::plan( $b['opportunity'], array( 'brief' => $b['id'], 'job' => $id ) );
		}
		Audit::log( 'content_start', array( 'job' => $id, 'mode' => $mode ), $b['obj'] ? $b['type'] : '', $b['obj'] );
		self::kick();
		return $id;
	}

	public static function kick( $delay = 5 ) {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + $delay, self::CRON );
		}
	}

	/* Page state ------------------------------------------------------------------ */

	private static function content( $type, $id ) {
		if ( 'term' === $type ) {
			$t = get_term( $id );
			return $t && ! is_wp_error( $t ) ? (string) $t->description : '';
		}
		clean_post_cache( $id );
		$p = get_post( $id );
		return $p ? (string) $p->post_content : '';
	}

	private static function hash( $type, $id ) {
		$title = 'term' === $type ? get_term( $id )->name : get_post( $id )->post_title;
		return md5( $title . "\n" . self::content( $type, $id ) );
	}

	/** Why a draft no longer fits the page, '' when it does. */
	private static function moved( array $j ) {
		if ( ! $j['obj'] ) {
			return '';
		}
		$gone = 'term' === $j['type'] ? ! ( get_term( $j['obj'] ) instanceof \WP_Term ) : ! get_post( $j['obj'] ) || 'trash' === get_post_status( $j['obj'] );
		if ( $gone ) {
			return __( 'The page no longer exists.', 'seo-suite' );
		}
		if ( self::hash( $j['type'], $j['obj'] ) !== $j['base'] ) {
			return __( 'The page was changed after this draft was started. Write a new draft from the current page.', 'seo-suite' );
		}
		return '';
	}

	/** Page content after approval. */
	private static function result( array $j, $old ) {
		$new = Generator::render( $j['sections'], $j['format'] );
		return 'expand' === $j['mode'] ? rtrim( $old ) . "\n\n" . $new : $new;
	}

	private static function hold( array $j ) {
		return Stability::hold( $j['type'], $j['obj'], array( 'expand' === $j['mode'] ? 'content:expand' : 'content:new' ), 'new' === $j['mode'] );
	}

	/* Writing --------------------------------------------------------------------- */

	public static function tick() {
		$r = self::process( 2 );
		if ( $r['remaining'] && ! $r['stopped'] ) {
			self::kick( $r['busy'] ? 5 * MINUTE_IN_SECONDS : 60 );
		}
	}

	/** @return array{done:int,remaining:int,stopped:bool,busy:bool,error:string} */
	public static function process( $limit = 1 ) {
		global $wpdb;
		$out = array( 'done' => 0, 'remaining' => 0, 'stopped' => false, 'busy' => false, 'error' => '' );
		$t   = self::t();
		$got = Gate::acquire( 'draft' );
		if ( is_wp_error( $got ) ) {
			$out['busy']  = true;
			$out['error'] = $got->get_error_message();
		} else {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			try {
				while ( $out['done'] < $limit ) {
					$stop = self::barred();
					if ( $stop ) {
						$out['stopped'] = true;
						$out['error']   = $stop->get_error_message();
						break;
					}
					$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE status = 'queued' AND ( next_at IS NULL OR next_at <= %s ) ORDER BY id LIMIT 1", self::now() ) ); // phpcs:ignore WordPress.DB
					if ( ! $id || ! $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = 'running', updated_at = %s WHERE id = %d AND status = 'queued'", self::now(), $id ) ) ) { // phpcs:ignore WordPress.DB
						break;
					}
					$res = self::write( self::get( $id ) );
					$out['done']++;
					if ( is_wp_error( $res ) ) {
						$out['error'] = $res->get_error_message();
						if ( Gate::waits( $res ) || Queue::service_problem( $res ) ) {
							$out['stopped'] = true;
							break;
						}
					}
				}
			} finally {
				Gate::$alive = null;
				Gate::release();
			}
		}
		$out['remaining'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE status IN ('queued','running')" ); // phpcs:ignore WordPress.DB
		return $out;
	}

	/** Everything stopped, or a pause. @return \WP_Error|null */
	private static function barred() {
		$e = Gate::check();
		$p = $e ? null : Queue::paused();
		return $p ? self::err( $p['message'], 429, 'seo_suite_ai_paused' ) : $e;
	}

	/** Is somebody still waiting for this draft? */
	private static function live( $id ) {
		$j = self::get( $id );
		return $j && 'running' === $j['status'];
	}

	private static function usage( $id, array $u ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . self::t() . '` SET tokens_in = tokens_in + %d, tokens_out = tokens_out + %d, provider = %s, model = %s WHERE id = %d', $u['tokens_in'], $u['tokens_out'], $u['provider'], $u['model'], $id ) ); // phpcs:ignore WordPress.DB
	}

	private static function fail( array $j, \WP_Error $e ) {
		$problem = Queue::service_problem( $e );
		if ( $problem ) {
			Queue::pause( $problem, $e ); // The service has a problem, not this draft. Everything else waits too.
		}
		if ( ! self::live( $j['id'] ) ) {
			return $e; // Rejected meanwhile.
		}
		if ( Gate::waits( $e ) ) {
			self::set( $j['id'], array( 'status' => 'queued', 'next_at' => self::now( 'seo_suite_ai_limit' === $e->get_error_code() ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS ), 'note' => mb_substr( $e->get_error_message(), 0, 250 ) ) );
			return $e;
		}
		if ( Gate::unsure( $e ) ) {
			self::set( $j['id'], array( 'status' => 'failed', 'next_at' => null, 'note' => self::lost_note() ) );
			Store::give_up( 'draft-' . $j['id'] );
			return $e;
		}
		$retry = $j['tries'] + 1 < self::TRIES && ! in_array( $e->get_error_code(), array( 'seo_suite_ai_refused', 'seo_suite_ai_thin', 'seo_suite_ai_task', 'seo_suite_ai_toolong' ), true );
		self::set( $j['id'], array( 'status' => $retry ? 'queued' : 'failed', 'tries' => $j['tries'] + 1, 'next_at' => $retry ? self::now( 600 * ( $j['tries'] + 1 ) ) : null, 'note' => mb_substr( $e->get_error_message(), 0, 250 ) ) );
		return $e;
	}

	private static function lost_note() {
		return __( 'The answer got lost, but the service may have charged for it. Start the draft again if you want to repeat it.', 'seo-suite' );
	}

	private static function write( array $j ) {
		$id           = $j['id'];
		Gate::$alive  = static function () use ( $id ) {
			global $wpdb;
			$wpdb->update( self::t(), array( 'updated_at' => self::now() ), array( 'id' => $id, 'status' => 'running' ) ); // phpcs:ignore WordPress.DB
		};
		Budget::$task = 'draft-' . $id;
		try {
			return self::steps( $j );
		} finally {
			Budget::$task = '';
			Gate::$alive  = null;
		}
	}

	private static function steps( array $j ) {
		$b = Briefs::get( $j['brief'] );
		if ( ! $b ) {
			return self::fail( array( 'tries' => 9 ) + $j, self::err( __( 'The brief was deleted.', 'seo-suite' ) ) );
		}
		$m = self::moved( $j );
		if ( '' !== $m ) {
			return self::fail( array( 'tries' => 9 ) + $j, self::err( $m, 409 ) );
		}
		if ( ! Generator::enough( $b, $j['answers'] ) ) {
			return self::fail( $j, Generator::thin() );
		}
		Budget::$mode = 'manual';
		if ( ! $j['outline'] ) {
			$o = Generator::outline( $b, $j );
			if ( is_wp_error( $o ) ) {
				return self::fail( $j, $o );
			}
			self::usage( $j['id'], $o['usage'] );
			Queue::resume();
			$must = array_filter( $o['questions'], static function ( $q ) use ( $j ) {
				return $q['must'] && empty( $j['answers'][ $q['q'] ] );
			} );
			self::set( $j['id'], array(), array( 'outline' => $o['outline'], 'questions' => $o['questions'] ) );
			if ( ! self::live( $j['id'] ) ) {
				return true; // Rejected while the outline was made.
			}
			if ( $must ) {
				self::set( $j['id'], array( 'status' => 'questions', 'note' => __( 'Waiting for facts only you know.', 'seo-suite' ) ) );
				return true;
			}
			$j    = self::get( $j['id'] );
			$stop = self::barred(); // The outline is kept; the text follows later.
			if ( $stop ) {
				return self::fail( $j, $stop );
			}
		}
		$w = Generator::write( $b, $j );
		if ( is_wp_error( $w ) ) {
			return self::fail( $j, $w );
		}
		self::usage( $j['id'], $w['usage'] );
		Queue::resume();
		if ( ! self::live( $j['id'] ) ) {
			return true;
		}
		$cols = array( 'status' => 'draft', 'note' => '', 'next_at' => null );
		if ( 'create' === $j['mode'] && '' !== $w['title'] ) {
			$cols['title'] = $w['title'];
		}
		self::set( $j['id'], $cols, array( 'sections' => $w['sections'] ) );
		self::recheck( $j['id'] );
		return true;
	}

	public static function recheck( $id ) {
		$j = self::get( $id );
		$b = $j ? Briefs::get( $j['brief'] ) : null;
		if ( ! $b ) {
			return array();
		}
		$c = Checks::run( $j, $b );
		self::set( $id, array(), array( 'checks' => $c ) );
		return $c;
	}

	/** Something stopped in the middle. */
	public static function recover() {
		global $wpdb;
		$old = self::now( -20 * MINUTE_IN_SECONDS );
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM `' . self::t() . "` WHERE status = 'running' AND updated_at < %s", $old ) ) as $id ) { // phpcs:ignore WordPress.DB
			if ( Store::lost( 'draft-' . (int) $id ) ) { // A request was on its way. Sending it again could pay twice.
				self::set( (int) $id, array( 'status' => 'failed', 'note' => self::lost_note() ) );
				Store::give_up( 'draft-' . (int) $id );
			}
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . self::t() . "` SET status = 'queued', tries = tries + 1, next_at = NULL WHERE status = 'running' AND updated_at < %s AND tries < 3", self::now( -20 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . self::t() . "` SET status = 'failed', note = 'stopped' WHERE status = 'running' AND updated_at < %s", self::now( -20 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM `' . self::t() . "` WHERE status = 'queued' AND ( next_at IS NULL OR next_at <= %s ) LIMIT 1", self::now() ) ) ) { // phpcs:ignore WordPress.DB
			self::kick();
		}
	}

	public static function purge() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . self::t() . "` WHERE status IN ('rejected','failed') AND updated_at < %s", self::now( -180 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/* Reviewing -------------------------------------------------------------------- */

	private static function reviewable( $id, array $in ) {
		$j = self::get( $id );
		if ( ! $j ) {
			return self::err( __( 'Not found.', 'seo-suite' ), 404 );
		}
		if ( ! in_array( $j['status'], $in, true ) ) {
			return self::err( __( 'This draft is not open any more.', 'seo-suite' ), 409 );
		}
		if ( ! ( current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::REVIEW ) ) || ( $j['obj'] && ! Urls::can_edit( $j['type'], $j['obj'] ) ) ) {
			return self::err( __( 'You may not edit this page.', 'seo-suite' ), 403 );
		}
		return $j;
	}

	public static function answer( $id, array $answers ) {
		$j = self::reviewable( $id, array( 'questions', 'draft' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$a = $j['answers'];
		foreach ( $j['questions'] as $q ) {
			if ( isset( $answers[ $q['q'] ] ) && '' !== trim( (string) $answers[ $q['q'] ] ) ) {
				$a[ $q['q'] ] = mb_substr( sanitize_textarea_field( (string) $answers[ $q['q'] ] ), 0, 1000 );
			}
		}
		foreach ( $j['questions'] as $q ) {
			if ( $q['must'] && empty( $a[ $q['q'] ] ) ) {
				return self::err( __( 'Answer the required questions, or reject the draft.', 'seo-suite' ) );
			}
		}
		// New facts change what can be planned, so the outline is made again.
		self::set( $id, array( 'status' => 'queued', 'note' => '', 'next_at' => null, 'tries' => 0 ), array( 'answers' => $a, 'outline' => array(), 'sections' => array(), 'checks' => array() ) );
		self::kick();
		return true;
	}

	/** Edit the sections by hand. */
	public static function edit( $id, array $sections, $title = null ) {
		$j = self::reviewable( $id, array( 'draft' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$clean = Generator::clean_sections( $sections );
		if ( ! $clean ) {
			return self::err( __( 'The draft is empty.', 'seo-suite' ) );
		}
		$cols = null !== $title && 'create' === $j['mode'] && '' !== trim( (string) $title ) ? array( 'title' => mb_substr( sanitize_text_field( (string) $title ), 0, 190 ) ) : array();
		self::set( $id, $cols, array( 'sections' => $clean, 'edited' => true ) );
		self::recheck( $id );
		return true;
	}

	/** Let the AI write one section again. */
	public static function section( $id, $n, $wish ) {
		$j = self::reviewable( $id, array( 'draft' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		if ( ! isset( $j['sections'][ $n ] ) ) {
			return self::err( __( 'Not found.', 'seo-suite' ), 404 );
		}
		$r = Generator::rewrite( Briefs::get( $j['brief'] ), $j, (int) $n, mb_substr( sanitize_textarea_field( $wish ), 0, 500 ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::usage( $id, $r['usage'] );
		$j['sections'][ $n ] = $r['section'];
		self::set( $id, array(), array( 'sections' => $j['sections'] ) );
		self::recheck( $id );
		return true;
	}

	public static function reject( $id, $why = '' ) {
		$j = self::reviewable( $id, array( 'queued', 'running', 'questions', 'draft', 'failed' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		self::set( $id, array( 'status' => 'rejected', 'reviewer_id' => get_current_user_id(), 'note' => mb_substr( sanitize_text_field( $why ), 0, 250 ) ) );
		do_action( 'seo_suite_review', 'reject', 'content', $j['type'], $j['obj'], array( 'why' => $why, 'mode' => $j['mode'] ) );
		Audit::log( 'content_reject', array( 'job' => $id, 'why' => $why ), $j['obj'] ? $j['type'] : '', $j['obj'] );
		return true;
	}

	public static function retry( $id ) {
		$j = self::reviewable( $id, array( 'failed', 'draft' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		self::set( $id, array( 'status' => 'queued', 'tries' => 0, 'next_at' => null, 'note' => '', 'base_hash' => $j['obj'] ? self::hash( $j['type'], $j['obj'] ) : '' ), array( 'outline' => array(), 'sections' => array(), 'checks' => array() ) );
		self::kick();
		return true;
	}

	/** Take back drafts that wait, and tell the running one to stop before its next request. @return int */
	public static function cancel_queued() {
		global $wpdb;
		$n = (int) $wpdb->query( $wpdb->prepare( 'UPDATE `' . self::t() . "` SET status = 'rejected', reviewer_id = %d, next_at = NULL, note = %s, updated_at = %s WHERE status IN ('queued','running')", get_current_user_id(), __( 'Cancelled.', 'seo-suite' ), self::now() ) ); // phpcs:ignore WordPress.DB
		return $n;
	}

	/** Pages that received text today. */
	public static function today() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . self::t() . "` WHERE status = 'applied' AND applied_at > %s", self::now( -DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Approve one draft. Everything is checked again at this moment.
	 *
	 * @param string[] $confirmed IDs of the findings the person confirmed one by one.
	 * @param string   $publish_at Site time "Y-m-d H:i" at which a new post is published. Empty = it stays a draft.
	 * @return array{status:string,post:int}|\WP_Error
	 */
	public static function approve( $id, array $confirmed = array(), $reason = '', $publish_at = '' ) {
		$j = self::reviewable( $id, array( 'draft' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$reason = sanitize_text_field( $reason );
		$b      = Briefs::get( $j['brief'] );
		if ( ! $b ) {
			return self::err( __( 'The brief was deleted.', 'seo-suite' ) );
		}
		$m = self::moved( $j );
		if ( '' !== $m ) {
			return self::err( $m, 409, 'seo_suite_stale' );
		}
		if ( $j['obj'] ) {
			$now = Generator::modes( $j['type'], $j['obj'] );
			if ( $now['mode'] !== $j['mode'] || $now['format'] !== $j['format'] ) {
				return self::err( '' !== $now['why'] ? $now['why'] : __( 'The page is not in the state this draft was written for.', 'seo-suite' ), 409, 'seo_suite_stale' );
			}
		}
		foreach ( $j['questions'] as $q ) {
			if ( $q['must'] && empty( $j['answers'][ $q['q'] ] ) ) {
				return self::err( __( 'Answer the required questions, or reject the draft.', 'seo-suite' ) );
			}
		}
		$left = array();
		foreach ( self::recheck( $id ) as $c ) {
			if ( 'block' === $c['level'] ) {
				return new \WP_Error( 'seo_suite_blocked', $c['text'] . ( $c['detail'] ? ': ' . $c['detail'] : '' ), array( 'status' => 422 ) );
			}
			if ( 'confirm' === $c['level'] && ! in_array( $c['id'], $confirmed, true ) ) {
				$left[] = $c['text'];
			}
		}
		if ( $left ) {
			return new \WP_Error( 'seo_suite_confirm', __( 'Confirm each open point first, or edit the text.', 'seo-suite' ), array( 'status' => 422, 'left' => $left ) );
		}
		$when = self::publish_time( $publish_at );
		if ( is_wp_error( $when ) ) {
			return $when;
		}
		if ( $when ) {
			if ( ! self::can_schedule( $j, $b ) ) {
				return self::err( __( 'Only a new post can be scheduled, and only by someone who may publish it.', 'seo-suite' ), 403 );
			}
			$max = (int) Settings::get( 'content_per_day' );
			if ( $max > 0 && self::scheduled_on( substr( $when['local'], 0, 10 ) ) >= $max ) {
				/* translators: 1: number of posts, 2: date */
				return self::err( sprintf( __( '%1$d AI-written posts are already scheduled for %2$s. Choose another day, or change "Pages that may receive new text per day".', 'seo-suite' ), $max, substr( $when['local'], 0, 10 ) ), 429 );
			}
		}
		$max = (int) Settings::get( 'content_per_day' );
		if ( $max > 0 && self::today() >= $max ) {
			/* translators: %d: pages */
			return self::err( sprintf( __( 'Today %d pages already received new text. Publishing many AI-assisted pages at once can hurt a site; continue tomorrow or change the limit in the settings.', 'seo-suite' ), $max ), 429 );
		}
		if ( 'copy' === $j['format'] ) {
			self::set( $id, array( 'status' => 'copied', 'reviewer_id' => get_current_user_id(), 'applied_at' => self::now() ) );
			Audit::log( 'content_copied', array( 'job' => $id ), $j['type'], $j['obj'] );
			return array( 'status' => 'copied', 'post' => $j['obj'] );
		}
		if ( 'create' === $j['mode'] ) {
			return self::make( $j, $b, $when );
		}
		$hold = self::hold( $j );
		if ( $hold && '' === $reason ) {
			return new \WP_Error( 'seo_suite_hold', $hold['text'], array( 'status' => 409, 'hold' => $hold ) );
		}
		// Claim first, so a double click can't write twice.
		global $wpdb;
		if ( ! $wpdb->query( $wpdb->prepare( 'UPDATE `' . self::t() . "` SET status = 'applied', reviewer_id = %d, applied_at = %s, updated_at = %s WHERE id = %d AND status = 'draft'", get_current_user_id(), self::now(), self::now(), $id ) ) ) { // phpcs:ignore WordPress.DB
			return self::err( __( 'This draft is not open any more.', 'seo-suite' ), 409 );
		}
		$old = self::content( $j['type'], $j['obj'] );
		$new = self::result( $j, $old );
		if ( 'expand' === $j['mode'] && 0 !== strpos( $new, rtrim( $old ) ) ) {
			self::set( $id, array( 'status' => 'draft' ) );
			return self::err( __( 'The existing text would change. Nothing was saved.', 'seo-suite' ), 500 );
		}
		$change = Changes::record(
			$j['type'],
			$j['obj'],
			array(
				'strategy' => 'expand' === $j['mode'] ? 'content' : 'new',
				'source'   => 'ai',
				'summary'  => 'expand' === $j['mode'] ? __( 'Sections added', 'seo-suite' ) : __( 'Text written for an empty page', 'seo-suite' ),
				'reason'   => $b['data']['primary'],
				'override' => $hold ? $reason : '',
				'snapshot' => array( 'content' => array( 'old' => $old, 'new' => $new ) ),
			)
		);
		if ( 'term' === $j['type'] ) {
			$t   = get_term( $j['obj'] );
			$res = self::save_term( $j['obj'], $t->taxonomy, $new );
		} else {
			$res = Applier::put_content( $j['obj'], $new );
		}
		if ( is_wp_error( $res ) ) {
			Changes::undo( $change );
			self::set( $id, array( 'status' => 'draft', 'note' => $res->get_error_message() ) );
			return $res;
		}
		$stored = self::content( $j['type'], $j['obj'] );
		if ( 'expand' === $j['mode'] && 0 !== strpos( $stored, rtrim( $old ) ) ) {
			// Something on the site changed the text while saving: put the page back.
			'term' === $j['type'] ? self::save_term( $j['obj'], get_term( $j['obj'] )->taxonomy, $old ) : Applier::put_content( $j['obj'], $old );
			Changes::undo( $change );
			self::set( $id, array( 'status' => 'draft' ) );
			return self::err( __( 'Another plugin changes text while saving, so the existing text would not stay the same. The page was put back.', 'seo-suite' ), 500 );
		}
		$undo = array( 'content' => $old, 'stored' => md5( $stored ), 'meta' => self::keyphrases( $j, $b ) );
		if ( 'post' === $j['type'] && 'new' === $j['mode'] ) {
			Ownership::mark( 'post:post_content', $j['obj'], $stored );
		}
		self::set( $id, array( 'change_id' => $change ), array( 'undo' => $undo ) );
		Audit::log( 'content_apply', array( 'job' => $id, 'mode' => $j['mode'], 'confirmed' => count( $confirmed ) ), $j['type'], $j['obj'] );
		do_action( 'seo_suite_review', 'approve', 'content', $j['type'], $j['obj'], array( 'edited' => $j['edited'], 'mode' => $j['mode'] ) );
		do_action( 'seo_suite_content_applied', $j['type'], $j['obj'], $id );
		self::opportunity_done( $b );
		Inventory::update( $j['type'], $j['obj'] );
		return array( 'status' => 'applied', 'post' => $j['obj'] );
	}

	private static function opportunity_done( array $b ) {
		if ( $b['opportunity'] ) {
			Opportunities::set( $b['opportunity'], 'done' );
		}
	}

	public static function save_term( $id, $tax, $html ) {
		// The categories form strips HTML for everybody; only tags allowed in posts are saved here.
		$had = has_filter( 'pre_term_description', 'wp_filter_kses' );
		if ( false !== $had ) {
			remove_filter( 'pre_term_description', 'wp_filter_kses', $had );
		}
		$res = wp_update_term( $id, $tax, array( 'description' => wp_slash( wp_kses_post( $html ) ) ) );
		if ( false !== $had ) {
			add_filter( 'pre_term_description', 'wp_filter_kses', $had );
		}
		return is_wp_error( $res ) ? $res : true;
	}

	/** Fill empty keyphrase fields from the brief. @return array Fields that were filled. */
	private static function keyphrases( array $j, array $b ) {
		$done = array();
		if ( 'term' === $j['type'] ) {
			if ( '' === (string) Meta::term( $j['obj'], 'focuskw' ) ) {
				Meta::set_term( $j['obj'], 'focuskw', $b['data']['primary'] );
				$done['focuskw'] = $b['data']['primary'];
			}
			return $done;
		}
		if ( '' === (string) Meta::post( $j['obj'], 'focuskw' ) ) {
			Meta::set_post( $j['obj'], 'focuskw', $b['data']['primary'] );
			Ownership::mark( 'meta:focuskw', $j['obj'], Meta::post( $j['obj'], 'focuskw' ) );
			$done['focuskw'] = (string) Meta::post( $j['obj'], 'focuskw' );
		}
		if ( $b['data']['secondary'] && '' === (string) Meta::post( $j['obj'], 'extra_kw' ) ) {
			Meta::set_post( $j['obj'], 'extra_kw', array_map( static function ( $k ) {
				return array( 'keyword' => $k );
			}, array_slice( $b['data']['secondary'], 0, 4 ) ) );
			$done['extra_kw'] = (string) Meta::post( $j['obj'], 'extra_kw' );
		}
		return $done;
	}

	/**
	 * Read a publishing time in site time. It has to lie at least five minutes and at most a year ahead.
	 *
	 * @return array{local:string,gmt:string,ts:int}|null|\WP_Error Null when no time was given.
	 */
	public static function publish_time( $value, $now = null ) {
		$value = trim( str_replace( 'T', ' ', (string) $value ) );
		if ( '' === $value ) {
			return null;
		}
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$d  = preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $value ) ? \DateTime::createFromFormat( strlen( $value ) > 16 ? 'Y-m-d H:i:s' : 'Y-m-d H:i', $value, $tz ) : false;
		if ( ! $d || $d->format( strlen( $value ) > 16 ? 'Y-m-d H:i:s' : 'Y-m-d H:i' ) !== $value ) {
			return self::err( __( 'The publishing time could not be read.', 'seo-suite' ) );
		}
		$now = null === $now ? time() : (int) $now;
		$ts  = $d->getTimestamp();
		if ( $ts < $now + 5 * MINUTE_IN_SECONDS ) {
			return self::err( __( 'Choose a publishing time at least five minutes from now.', 'seo-suite' ) );
		}
		if ( $ts > $now + YEAR_IN_SECONDS ) {
			return self::err( __( 'Choose a publishing time within the next year.', 'seo-suite' ) );
		}
		return array( 'local' => $d->format( 'Y-m-d H:i:s' ), 'gmt' => gmdate( 'Y-m-d H:i:s', $ts ), 'ts' => $ts );
	}

	/** A new post (not text to copy) of a type the current person may publish. */
	private static function can_schedule( array $j, $b ) {
		if ( 'create' !== $j['mode'] || 'copy' === $j['format'] || ! $b ) {
			return false;
		}
		$pto = get_post_type_object( $b['data']['post_type'] );
		return $pto && current_user_can( $pto->cap->publish_posts );
	}

	/** AI-written posts waiting to be published on a day (site time). */
	private static function scheduled_on( $day ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_seo_ai_draft' WHERE p.post_status = 'future' AND p.post_date >= %s AND p.post_date < %s", $day . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $day . ' 00:00:00 UTC' ) + DAY_IN_SECONDS ) . ' 00:00:00' ) );
	}

	/**
	 * A new page becomes a WordPress draft, or a scheduled post when the person chose a time while approving.
	 * Nothing is published without that approval.
	 */
	private static function make( array $j, array $b, $when = null ) {
		global $wpdb;
		$type = $b['data']['post_type'];
		$pto  = get_post_type_object( $type );
		if ( ! $pto || ! in_array( $type, Options::post_types(), true ) || ! current_user_can( $pto->cap->edit_posts ) ) {
			return self::err( __( 'You may not create this content type.', 'seo-suite' ), 403 );
		}
		if ( ! $wpdb->query( $wpdb->prepare( 'UPDATE `' . self::t() . "` SET status = 'applied', reviewer_id = %d, applied_at = %s, updated_at = %s WHERE id = %d AND status = 'draft'", get_current_user_id(), self::now(), self::now(), $j['id'] ) ) ) { // phpcs:ignore WordPress.DB
			return self::err( __( 'This draft is not open any more.', 'seo-suite' ), 409 );
		}
		$post = array( 'post_type' => $type, 'post_status' => 'draft', 'post_title' => $j['title'], 'post_content' => Generator::render( $j['sections'], $j['format'] ) );
		if ( $when ) {
			$post = array_merge( $post, array( 'post_status' => 'future', 'post_date' => $when['local'], 'post_date_gmt' => $when['gmt'], 'edit_date' => true ) );
		}
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			self::set( $j['id'], array( 'status' => 'draft', 'note' => $id->get_error_message() ) );
			return $id;
		}
		if ( $when && 'future' !== get_post_status( $id ) ) {
			// WordPress publishes at once when the time has passed meanwhile; never let that happen silently.
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
			$when = null;
		}
		update_post_meta( $id, '_seo_ai_draft', $j['id'] );
		$j['obj'] = (int) $id;
		self::set( $j['id'], array( 'object_id' => $id ), array( 'undo' => array( 'created' => $id, 'meta' => self::keyphrases( $j, $b ), 'scheduled' => $when ? $when['gmt'] : '' ) ) );
		Ownership::mark( 'post:post_content', $id, get_post( $id )->post_content );
		Audit::log( 'content_create', array( 'job' => $j['id'], 'publish_at' => $when ? $when['gmt'] : '' ), 'post', $id );
		do_action( 'seo_suite_review', 'approve', 'content', 'post', $id, array( 'edited' => $j['edited'], 'mode' => 'create' ) );
		self::opportunity_done( $b );
		return array( 'status' => 'applied', 'post' => (int) $id, 'edit' => (string) get_edit_post_link( $id, 'raw' ), 'publish_at' => $when ? $when['local'] : '' );
	}

	/** Take an approved draft back. Refuses when the page was edited since. */
	public static function revert( $id ) {
		$j = self::reviewable( $id, array( 'applied' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		if ( ! empty( $j['undo']['created'] ) ) {
			if ( ! in_array( get_post_status( $j['undo']['created'] ), array( 'draft', 'future' ), true ) ) {
				return self::err( __( 'The page is published or was removed. Manage it in WordPress.', 'seo-suite' ), 409 );
			}
			if ( ! current_user_can( 'delete_post', $j['undo']['created'] ) ) {
				return self::err( __( 'You may not delete this page.', 'seo-suite' ), 403 );
			}
			wp_trash_post( $j['undo']['created'] );
		} else {
			if ( ! isset( $j['undo']['content'] ) || md5( self::content( $j['type'], $j['obj'] ) ) !== $j['undo']['stored'] ) {
				return self::err( __( 'The page was edited since. Use the WordPress revisions instead.', 'seo-suite' ), 409 );
			}
			$res = 'term' === $j['type'] ? self::save_term( $j['obj'], get_term( $j['obj'] )->taxonomy, $j['undo']['content'] ) : Applier::put_content( $j['obj'], $j['undo']['content'] );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			foreach ( isset( $j['undo']['meta'] ) ? (array) $j['undo']['meta'] : array() as $k => $v ) {
				if ( 'term' === $j['type'] ? Meta::term( $j['obj'], $k ) === $v : Meta::post( $j['obj'], $k ) === $v ) {
					'term' === $j['type'] ? Meta::set_term( $j['obj'], $k, '' ) : Meta::set_post( $j['obj'], $k, '' );
				}
			}
			Changes::undo( $j['change'] );
			Inventory::update( $j['type'], $j['obj'] );
		}
		self::set( $id, array( 'status' => 'reverted' ) );
		Audit::log( 'content_revert', array( 'job' => $id ), $j['type'], $j['obj'] );
		return true;
	}
}
