<?php
/**
 * Who may ask the AI now: the stop switch, the pause for background work, and one shared place in line.
 *
 * Everything that sends a paid request goes through here. The place is one database row per task, so cron, buttons
 * and several servers share it. It is only kept while its owner shows signs of life.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Gate {

	const STOP = 'seo_suite_ai_stop';
	const HOLD = 'seo_suite_ai_hold';
	const SLOT = 'seo_suite_ai_slot_';
	const MAX  = 3;

	/** Seconds without a sign of life after which a place is free again. */
	const TTL = 180;

	/** Seconds between two AI requests started by the same person. */
	const COOLDOWN = 3;

	/** Called at each sign of life, so the row or draft in work does not look abandoned. */
	public static $alive = null;

	private static $depth  = 0;
	private static $slot   = '';
	private static $value  = '';
	private static $count  = 0;
	private static $cooled = false;
	private static $hooked = false;
	private static $lost   = false;

	/** Read past every cache: a process that runs for minutes must see a click made meanwhile. */
	private static function fresh( $name ) {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s LIMIT 1", $name ) ); // phpcs:ignore WordPress.DB
		return null === $v ? null : maybe_unserialize( $v );
	}

	private static function note( $name ) {
		$v = self::fresh( $name );
		return is_array( $v ) && ! empty( $v['at'] ) ? $v + array( 'by' => 0, 'why' => '' ) : null;
	}

	private static function set_note( $name, $on, $why ) {
		if ( $on ) {
			update_option( $name, array( 'at' => time(), 'by' => get_current_user_id(), 'why' => mb_substr( sanitize_text_field( (string) $why ), 0, 200 ) ), false );
		} else {
			delete_option( $name );
		}
	}

	/* Stop and pause ------------------------------------------------------ */

	/** @return array{at:int,by:int,why:string}|null */
	public static function stopped() {
		return self::note( self::STOP );
	}

	/** The master switch: true while the AI Agent is switched on. Off is the stop note. */
	public static function on() {
		return ! self::stopped();
	}

	/** No AI request of any kind is sent until someone switches it on again. */
	public static function stop( $on, $why = '' ) {
		self::set_note( self::STOP, $on, $why );
	}

	/** @return array{at:int,by:int,why:string}|null */
	public static function held() {
		return self::note( self::HOLD );
	}

	/** Pause for the queue, drafts and everything that runs by itself. Only a person lifts it. */
	public static function hold( $on, $why = '' ) {
		self::set_note( self::HOLD, $on, $why );
	}

	/** @return \WP_Error|null */
	public static function check() {
		if ( ! self::stopped() ) {
			return null;
		}
		return new \WP_Error( 'seo_suite_ai_stopped', __( 'The AI Agent is switched off. An administrator can switch it on under AI Agent > Settings.', 'seo-suite' ), array( 'status' => 423 ) );
	}

	/** Errors that say "not now": nothing was sent and nothing is wrong with the page. */
	public static function waits( $error ) {
		return is_wp_error( $error ) && in_array( $error->get_error_code(), array( 'seo_suite_ai_limit', 'seo_suite_ai_busy', 'seo_suite_ai_stopped', 'seo_suite_ai_paused' ), true );
	}

	/** The service may have worked and charged, but the answer is lost. Never sent again without a person. */
	public static function unsure( $error ) {
		$d = is_wp_error( $error ) ? (array) $error->get_error_data() : array();
		return ! empty( $d['unsure'] );
	}

	/* One at a time ------------------------------------------------------- */

	public static function slots() {
		return max( 1, min( self::MAX, (int) Settings::get( 'max_tasks' ) ) );
	}

	private static function busy() {
		return new \WP_Error( 'seo_suite_ai_busy', __( 'Another AI task is running. Try again when it is finished.', 'seo-suite' ), array( 'status' => 429 ) );
	}

	private static function value( $token, $until, $label ) {
		return $token . '|' . (int) $until . '|' . ( ++self::$count ) . '|' . preg_replace( '/[^a-z0-9_-]/', '', (string) $label ) . '|' . time() . '|' . get_current_user_id();
	}

	private static function parse( $v ) {
		$p = explode( '|', (string) $v );
		return array( 'token' => $p[0], 'until' => isset( $p[1] ) ? (int) $p[1] : 0, 'label' => isset( $p[3] ) ? $p[3] : '', 'since' => isset( $p[4] ) ? (int) $p[4] : 0, 'user' => isset( $p[5] ) ? (int) $p[5] : 0 );
	}

	private static function swap( $name, $old, $new ) {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s AND option_value = %s", $new, $name, $old ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Take a place. Inside a process that already has one this only counts.
	 *
	 * @return true|\WP_Error
	 */
	public static function acquire( $label = 'ask' ) {
		global $wpdb;
		if ( self::$depth > 0 ) {
			self::$depth++;
			return true;
		}
		$token = md5( uniqid( (string) wp_rand(), true ) );
		for ( $i = 1; $i <= self::slots(); $i++ ) {
			$name = self::SLOT . $i;
			$new  = self::value( $token, time() + self::TTL, $label );
			$got  = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $new ) ); // phpcs:ignore WordPress.DB
			if ( ! $got ) {
				$old = self::fresh( $name );
				$got = is_string( $old ) && self::parse( $old )['until'] < time() && self::swap( $name, $old, $new );
			}
			if ( $got ) {
				self::$slot  = $name;
				self::$value = $new;
				self::$depth = 1;
				self::$lost  = false;
				if ( ! self::$hooked ) { // Also after a fatal error.
					self::$hooked = true;
					register_shutdown_function( array( __CLASS__, 'leave' ) );
				}
				return true;
			}
		}
		return self::busy();
	}

	public static function release() {
		if ( self::$depth > 1 ) {
			self::$depth--;
			return;
		}
		self::leave();
	}

	/** @internal Give the place back, however deep. */
	public static function leave() {
		global $wpdb;
		if ( '' !== self::$slot ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_value = %s", self::$slot, self::$value ) ); // phpcs:ignore WordPress.DB
		}
		self::$slot  = '';
		self::$value = '';
		self::$depth = 0;
		self::$alive = null;
	}

	/**
	 * Sign of life before a request that may take $seconds.
	 *
	 * @return true|\WP_Error Error when another process took the place meanwhile.
	 */
	public static function beat( $seconds = 0 ) {
		if ( self::$lost ) {
			return self::busy();
		}
		if ( '' === self::$slot ) {
			return true;
		}
		$p   = self::parse( self::$value );
		$new = self::value( $p['token'], time() + max( self::TTL, (int) $seconds + 120 ), $p['label'] );
		if ( ! self::swap( self::$slot, self::$value, $new ) ) {
			self::$slot = '';
			self::$lost = true;
			return self::busy();
		}
		self::$value = $new;
		if ( self::$alive ) {
			call_user_func( self::$alive );
		}
		return true;
	}

	/** Tasks in work, for the screen. @return array[] */
	public static function tasks() {
		$out = array();
		for ( $i = 1; $i <= self::MAX; $i++ ) {
			$v = self::fresh( self::SLOT . $i );
			$p = is_string( $v ) ? self::parse( $v ) : null;
			if ( $p && $p['until'] >= time() ) {
				$out[] = array( 'label' => $p['label'], 'alive' => $p['since'], 'user' => $p['user'] );
			}
		}
		return $out;
	}

	/** Is this process inside a task? */
	public static function inside() {
		return self::$depth > 0;
	}

	/** A short wait between two requests of one person. Work that consists of several requests passes once. @return \WP_Error|null */
	public static function cooldown( $wait = self::COOLDOWN ) {
		$user = get_current_user_id();
		$wait = (int) apply_filters( 'seo_suite_ai_cooldown', (int) $wait );
		if ( self::$cooled || ! $user || $wait < 1 ) {
			return null;
		}
		$key = 'seo_suite_ai_cool_' . $user;
		if ( (int) get_transient( $key ) + $wait > time() ) {
			return new \WP_Error( 'seo_suite_ai_busy', __( 'That was very quick. Wait a few seconds and try again.', 'seo-suite' ), array( 'status' => 429 ) );
		}
		set_transient( $key, time(), MINUTE_IN_SECONDS );
		self::$cooled = true;
		return null;
	}

	/** @internal For tests. */
	public static function forget() {
		self::$depth  = 0;
		self::$slot   = '';
		self::$value  = '';
		self::$alive  = null;
		self::$cooled = false;
		self::$lost   = false;
	}
}
