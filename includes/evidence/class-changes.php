<?php
/**
 * Permanent history of every meaningful change, made by the AI or by people.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\AI\Fingerprint;
use SEO_Suite\AI\Gsc;
use SEO_Suite\Database;
use SEO_Suite\Meta;

defined( 'ABSPATH' ) || exit;

final class Changes {

	/** Objects already recorded in this request, so one change is not written twice. */
	private static $done = array();

	public function register() {
		add_action( 'seo_suite_page_changed', array( $this, 'on_page' ), 20, 2 );
		add_action( 'seo_suite_term_changed', array( $this, 'on_term' ), 20, 1 );
		add_action( 'seo_suite_ai_applied', array( __CLASS__, 'applied' ), 10, 4 );
		add_action( 'seo_suite_ai_reverted', array( $this, 'on_revert' ), 10, 3 );
		add_action( 'seo_suite_google_crawled', array( $this, 'on_crawl' ), 10, 3 );
	}

	private static function t() {
		return Database::table( 'changes' );
	}

	/**
	 * @param array $a strategy, source, summary, reason, override, snapshot, proposal, essential, measure.
	 * @return int
	 */
	public static function record( $type, $id, array $a ) {
		global $wpdb;
		$a   = array_merge( array( 'strategy' => 'minor', 'source' => 'human', 'summary' => '', 'reason' => '', 'override' => '', 'snapshot' => array(), 'proposal' => 0, 'essential' => false ), $a );
		$now = gmdate( 'Y-m-d H:i:s' );
		self::$done[ $type . ':' . $id ] = true;
		// Two changes at once cannot be told apart.
		if ( 'minor' !== $a['strategy'] ) {
			self::disturb( $type, $id, 'human' === $a['source'] ? __( 'The page was edited during the measurement', 'seo-suite' ) : __( 'Another change was made during the measurement', 'seo-suite' ) );
		}
		$until   = 'human' === $a['source'] ? null : Stability::until( $now, $a['strategy'] );
		$measure = null !== $until;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::t(),
			array(
				'object_type'     => $type,
				'object_id'       => (int) $id,
				'url'             => Urls::of( $type, $id ),
				'proposal_id'     => (int) $a['proposal'],
				'strategy'        => $a['strategy'],
				'source'          => $a['source'],
				'essential'       => $a['essential'] ? 1 : 0,
				'summary'         => mb_substr( (string) $a['summary'], 0, 250 ),
				'reason'          => mb_substr( (string) $a['reason'], 0, 250 ),
				'override_reason' => (string) $a['override'],
				'snapshot'        => self::pack( $a['snapshot'] ),
				'user_id'         => get_current_user_id(),
				'applied_at'      => $now,
				'stable_until'    => $until,
				'measure'         => $measure ? 1 : 0,
				'next_check'      => $measure ? gmdate( 'Y-m-d H:i:s', time() + 10 * DAY_IN_SECONDS ) : null,
				'disturbed'       => '' !== (string) $a['override'] ? __( 'Changed early, with a reason', 'seo-suite' ) : '',
			)
		);
		return (int) $wpdb->insert_id;
	}

	private static function pack( $data ) {
		$json = wp_json_encode( $data );
		$gz   = function_exists( 'gzcompress' ) ? gzcompress( $json ) : false;
		return false === $gz ? $json : 'gz:' . base64_encode( $gz ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public static function unpack( $s ) {
		if ( 0 === strpos( (string) $s, 'gz:' ) ) {
			$s = function_exists( 'gzuncompress' ) ? @gzuncompress( (string) base64_decode( substr( $s, 3 ) ) ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors
		}
		$d = json_decode( (string) $s, true );
		return is_array( $d ) ? $d : array();
	}

	private static function disturb( $type, $id, $why ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET disturbed = %s WHERE object_type = %s AND object_id = %d AND measure = 1 AND verdict = '' AND disturbed = '' AND applied_at > %s AND applied_at < %s", $why, $type, (int) $id, gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		// Several steps within one day count as one change; the last one is measured.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET measure = 0, next_check = NULL WHERE object_type = %s AND object_id = %d AND measure = 1 AND verdict = '' AND applied_at >= %s", $type, (int) $id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
	}

	/* Applied proposals ----------------------------------------------------- */

	/**
	 * After items of a proposal were written.
	 *
	 * @param array $items Items written in this run (key, label, old, new).
	 */
	public static function applied( $type, $id, array $items, array $o = array() ) {
		if ( ! $items ) {
			return 0;
		}
		$snap = array();
		foreach ( $items as $i ) {
			$snap[ $i['key'] ] = array( 'old' => (string) $i['old'], 'new' => (string) $i['new'] );
		}
		return self::record(
			$type,
			$id,
			array(
				'strategy' => isset( $o['strategy'] ) ? $o['strategy'] : Stability::strategy( array_column( $items, 'key' ) ),
				'source'   => 'ai',
				'summary'  => implode( ', ', array_unique( array_map( static function ( $i ) {
					return isset( $i['label'] ) ? $i['label'] : $i['key'];
				}, $items ) ) ),
				'reason'   => isset( $o['reason'] ) ? $o['reason'] : '',
				'override' => isset( $o['override'] ) ? $o['override'] : '',
				'proposal' => isset( $o['proposal'] ) ? $o['proposal'] : 0,
				'snapshot' => $snap,
			)
		);
	}

	public function on_revert( $type, $id, $proposal_id ) {
		self::$done[ $type . ':' . $id ] = true;
		self::reverted( $proposal_id );
	}

	public static function reverted( $proposal_id ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET reverted_at = %s, measure = 0, stable_until = NULL, next_check = NULL WHERE proposal_id = %d AND reverted_at IS NULL", gmdate( 'Y-m-d H:i:s' ), (int) $proposal_id ) );
	}

	/** Take back one recorded change. */
	public static function undo( $id ) {
		global $wpdb;
		$wpdb->update( self::t(), array( 'reverted_at' => gmdate( 'Y-m-d H:i:s' ), 'measure' => 0, 'stable_until' => null, 'next_check' => null ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/* Other changes --------------------------------------------------------- */

	/** The change tracker reports only meaningful changes, never typos or stock counts. */
	public function on_page( $id, $why = '' ) {
		if ( isset( self::$done[ 'post:' . $id ] ) || 'publish' !== get_post_status( $id ) ) {
			return;
		}
		$why  = (string) $why;
		$post = get_post( $id );
		self::record(
			'post',
			(int) $id,
			array(
				'strategy' => 'published' === $why ? 'new' : 'content',
				'source'   => 'human',
				'summary'  => 'published' === $why ? __( 'Published', 'seo-suite' ) : __( 'Edited by a person or another plugin', 'seo-suite' ),
				'reason'   => $why,
				'snapshot' => array(
					'title'    => Meta::post( $id, 'title' ),
					'metadesc' => Meta::post( $id, 'metadesc' ),
					'h1'       => $post->post_title,
					'fp'       => Fingerprint::of( $post ),
				),
			)
		);
	}

	public function on_term( $id ) {
		if ( ! isset( self::$done[ 'term:' . $id ] ) ) {
			self::record( 'term', (int) $id, array( 'strategy' => 'content', 'summary' => __( 'Edited by a person or another plugin', 'seo-suite' ) ) );
		}
	}

	/** Google fetched the changed page: the clock starts now. */
	public function on_crawl( $type, $id, $when ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, strategy, applied_at FROM `{$t}` WHERE object_type = %s AND object_id = %d AND measure = 1 AND recrawled_at IS NULL AND reverted_at IS NULL AND applied_at < %s", $type, (int) $id, $when ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$cap  = gmdate( 'Y-m-d H:i:s', strtotime( $r['applied_at'] . ' UTC' ) + Stability::CRAWL_WAIT * DAY_IN_SECONDS );
			$from = min( $when, $cap );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $t, array( 'recrawled_at' => $when, 'stable_until' => Stability::until( $r['applied_at'], $r['strategy'], $from ), 'next_check' => gmdate( 'Y-m-d H:i:s', strtotime( $from . ' UTC' ) + 11 * DAY_IN_SECONDS ) ), array( 'id' => (int) $r['id'] ) );
		}
	}

	/* Reading --------------------------------------------------------------- */

	public static function get( $id ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", (int) $id ), ARRAY_A );
	}

	public static function present( array $r, $full = false ) {
		global $wpdb;
		$u   = $r['user_id'] ? get_userdata( (int) $r['user_id'] ) : null;
		$out = array(
			'id'           => (int) $r['id'],
			'type'         => $r['object_type'],
			'obj'          => (int) $r['object_id'],
			'page'         => Urls::describe( $r['object_type'], (int) $r['object_id'] ),
			'proposal'     => (int) $r['proposal_id'],
			'strategy'     => $r['strategy'],
			'source'       => $r['source'],
			'summary'      => $r['summary'],
			'reason'       => $r['reason'],
			'override'     => (string) $r['override_reason'],
			'user'         => $u ? $u->display_name : '',
			'applied'      => $r['applied_at'],
			'recrawled'    => (string) $r['recrawled_at'],
			'stable_until' => (string) $r['stable_until'],
			'measured'     => (bool) $r['measure'],
			'verdict'      => $r['verdict'],
			'label'        => Results::label( $r ),
			'disturbed'    => $r['disturbed'],
			'reverted'     => (string) $r['reverted_at'],
		);
		if ( $full ) {
			$t               = Database::table( 'change_results' );
			$out['snapshot'] = self::unpack( $r['snapshot'] );
			$out['baseline'] = json_decode( (string) $r['baseline'], true );
			$out['results']  = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE change_id = %d ORDER BY checkpoint", (int) $r['id'] ), ARRAY_A ) as $x ) {
				$out['results'][] = array( 'checkpoint' => (int) $x['checkpoint'], 'verdict' => $x['verdict'], 'confidence' => $x['confidence'], 'data' => json_decode( (string) $x['data'], true ) );
			}
		}
		return $out;
	}

	/** @return array{items:array,total:int,counts:array} */
	public static function search( array $f = array(), $page = 1, $per = 25 ) {
		global $wpdb;
		$t     = self::t();
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['type'] ) && ! empty( $f['id'] ) ) {
			$where[] = 'object_type = %s AND object_id = %d';
			array_push( $args, $f['type'], (int) $f['id'] );
		}
		if ( ! empty( $f['source'] ) ) {
			$where[] = 'source = %s';
			$args[]  = $f['source'];
		}
		if ( ! empty( $f['verdict'] ) ) {
			if ( 'running' === $f['verdict'] ) {
				$where[] = "measure = 1 AND verdict = ''";
			} else {
				$where[] = 'verdict = %s';
				$args[]  = $f['verdict'];
			}
		}
		$w = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$total  = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE {$w}", $args ) : "SELECT COUNT(*) FROM `{$t}` WHERE {$w}" );
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE {$w} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( max( 1, (int) $page ) - 1 ) * $per ) ) ), ARRAY_A );
		$counts = array();
		foreach ( (array) $wpdb->get_results( "SELECT IF(verdict='',IF(measure=1,'running','none'),verdict) v, COUNT(*) n FROM `{$t}` GROUP BY v" ) as $c ) {
			$counts[ $c->v ] = (int) $c->n;
		}
		// phpcs:enable
		return array( 'items' => array_map( array( __CLASS__, 'present' ), $rows ), 'total' => $total, 'counts' => $counts, 'gsc' => Gsc::configured() );
	}
}
