<?php
/**
 * AI search: may AI crawlers read the site, and did an AI answer with web search cite it? An answer is one dated sample
 * of one model. It is not a ranking and may differ the next time.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Competitors\Store as Competitors;
use SEO_Suite\Database;
use SEO_Suite\Frontend\Replace_Vars;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Visibility {

	const MAX  = 30; // Questions.
	const TRIED = 'seo_suite_ai_visibility_tried'; // Question id => time of a check without a usable answer.
	const WEEK = 10; // Checked per week.

	/** What each crawler is for, as its operator describes it. */
	const BOTS = array(
		'GPTBot'           => 'train',
		'OAI-SearchBot'    => 'search',
		'ChatGPT-User'     => 'visit',
		'ClaudeBot'        => 'train',
		'Claude-SearchBot' => 'search',
		'PerplexityBot'    => 'search',
		'Google-Extended'  => 'train',
		'CCBot'            => 'train',
	);

	public function register() {
		add_action( 'seo_suite_evidence_daily', array( __CLASS__, 'weekly' ), 95 );
	}

	private static function q() {
		return Database::table( 'vis_questions' );
	}

	private static function c() {
		return Database::table( 'vis_checks' );
	}

	/* Crawlers --------------------------------------------------------------- */

	/** true = blocked, false = allowed, for the home page. */
	public static function blocked( $robots, $agent ) {
		$groups = array();
		$cur    = array();
		$rules  = false;
		foreach ( preg_split( '/\r?\n/', (string) $robots ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( ! preg_match( '/^(user-agent|allow|disallow)\s*:\s*(.*)$/i', $line, $m ) ) {
				continue;
			}
			$k = strtolower( $m[1] );
			$v = trim( $m[2] );
			if ( 'user-agent' === $k ) {
				if ( $rules ) {
					$cur   = array();
					$rules = false;
				}
				$cur[] = strtolower( $v );
				continue;
			}
			$rules = true;
			foreach ( $cur as $a ) {
				$groups[ $a ][] = array( $k, $v );
			}
		}
		$agent = strtolower( $agent );
		$set   = isset( $groups[ $agent ] ) ? $groups[ $agent ] : ( isset( $groups['*'] ) ? $groups['*'] : array() );
		$best  = 0;
		$no    = false;
		foreach ( $set as $r ) {
			if ( ! in_array( $r[1], array( '/', '/*', '/$', '*' ), true ) ) {
				continue;
			}
			$len = strlen( $r[1] );
			if ( $len > $best || ( $len === $best && 'allow' === $r[0] ) ) {
				$best = $len;
				$no   = 'disallow' === $r[0];
			}
		}
		return $no;
	}

	public static function access() {
		$res  = wp_remote_get( home_url( '/robots.txt' ), array( 'timeout' => 8, 'redirection' => 3 ) );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$text = 200 === $code ? (string) wp_remote_retrieve_body( $res ) : '';
		$bots = array();
		foreach ( self::BOTS as $name => $for ) {
			$bots[] = array( 'name' => $name, 'use' => $for, 'blocked' => 200 === $code ? self::blocked( $text, $name ) : ( 404 === $code ? false : null ) );
		}
		return array( 'robots' => $code, 'bots' => $bots, 'public' => '0' !== (string) get_option( 'blog_public' ), 'llms' => Options::enabled( 'enable_llms_txt' ), 'sitemap' => Options::enabled( 'enable_xml_sitemap' ) );
	}

	/* Questions --------------------------------------------------------------- */

	public static function add( $text ) {
		global $wpdb;
		$text = trim( mb_substr( sanitize_text_field( (string) $text ), 0, 250 ) );
		if ( mb_strlen( $text ) < 5 ) {
			return new \WP_Error( 'seo_suite_bad', __( 'Write a question as a customer would ask it.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		// phpcs:disable WordPress.DB
		if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . self::q() . '`' ) >= self::MAX ) {
			/* translators: %d: questions */
			return new \WP_Error( 'seo_suite_full', sprintf( __( 'At most %d questions.', 'seo-suite' ), self::MAX ), array( 'status' => 400 ) );
		}
		$wpdb->insert( self::q(), array( 'question' => $text, 'status' => 'on', 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		// phpcs:enable
		return (int) $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::c(), array( 'question_id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		return (int) $wpdb->delete( self::q(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function host( $url ) {
		$h = strtolower( (string) wp_parse_url( false === strpos( (string) $url, '//' ) ? 'https://' . $url : $url, PHP_URL_HOST ) );
		return preg_replace( '/^www\./', '', $h );
	}

	/** Same site or a part of it. */
	private static function same( $host, $site ) {
		return '' !== $host && '' !== $site && ( $host === $site || '.' . $site === substr( $host, -strlen( $site ) - 1 ) );
	}

	/**
	 * @param array $sources url, title
	 * @param array $rivals  name => home address
	 * @return array{cited:bool,mentioned:bool,rivals:string[],sources:array[]}
	 */
	public static function read( $answer, array $sources, $home, $name, array $rivals ) {
		$own  = self::host( $home );
		$out  = array( 'cited' => false, 'mentioned' => false, 'rivals' => array(), 'sources' => array() );
		$seen = array();
		foreach ( $sources as $s ) {
			$h = self::host( $s['url'] );
			if ( 'vertexaisearch.cloud.google.com' === $h ) { // Gemini hides the address; the title is the domain.
				$h = preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/i', $s['title'] ) ? self::host( $s['title'] ) : '';
			}
			if ( '' === $h ) {
				continue;
			}
			$seen[ $h ]       = true;
			$out['sources'][] = array( 'host' => $h, 'url' => esc_url_raw( $s['url'] ), 'title' => mb_substr( sanitize_text_field( $s['title'] ), 0, 150 ) );
		}
		foreach ( array_keys( $seen ) as $h ) {
			$out['cited'] = $out['cited'] || self::same( $h, $own );
			foreach ( $rivals as $n => $url ) {
				if ( self::same( $h, self::host( $url ) ) && ! in_array( $n, $out['rivals'], true ) ) {
					$out['rivals'][] = $n;
				}
			}
		}
		$out['mentioned'] = ( mb_strlen( $name ) >= 4 && false !== mb_stripos( $answer, $name ) ) || ( '' !== $own && false !== stripos( $answer, $own ) );
		return $out;
	}

	/** @return array|\WP_Error */
	public static function check( $id ) {
		global $wpdb;
		$q = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . self::q() . '` WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $q ) {
			return new \WP_Error( 'seo_suite_missing', __( 'Not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		if ( ! Settings::supports( 'web' ) ) {
			return new \WP_Error( 'seo_suite_ai_noweb', __( 'Web search is not available with the selected AI provider. Choose Claude or OpenAI, or allow it for Gemini in the settings.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$res = Client::ask( 'visibility', 0, 'Answer the question of a user helpfully and briefly. Search the web first and name your sources.', $q['question'], array( 'web_search' => true, 'max_searches' => 3, 'max_tokens' => 900 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['web_search_used'] ) || empty( $res['sources'] ) ) {
			return new \WP_Error( 'seo_suite_ai_noweb', __( 'The AI named no sources for its answer, so it says nothing. Nothing was recorded.', 'seo-suite' ), array( 'status' => 502 ) );
		}
		$rivals = array();
		foreach ( Competitors::all() as $c ) {
			$rivals[ $c['name'] ] = $c['home'];
		}
		$r = self::read( $res['text'], isset( $res['sources'] ) ? (array) $res['sources'] : array(), home_url(), Replace_Vars::site_name(), $rivals );
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::c(),
			array(
				'question_id' => (int) $id,
				'provider'    => $res['provider'],
				'model'       => substr( $res['model'], 0, 80 ),
				'cited'       => $r['cited'] ? 1 : 0,
				'mentioned'   => $r['mentioned'] ? 1 : 0,
				'rivals'      => wp_json_encode( $r['rivals'] ),
				'sources'     => wp_json_encode( array_slice( $r['sources'], 0, 30 ) ),
				'answer'      => mb_substr( sanitize_textarea_field( $res['text'] ), 0, 3000 ),
				'checked_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return $r;
	}

	/** Is this about one answer, so that the next question can still be asked? */
	private static function only_this( \WP_Error $e ) {
		$data = (array) $e->get_error_data();
		if ( 'seo_suite_ai_noweb' === $e->get_error_code() ) {
			return isset( $data['status'] ) && 502 === (int) $data['status'];
		}
		return in_array( $e->get_error_code(), array( 'seo_suite_ai_empty', 'seo_suite_ai_refused', 'seo_suite_ai_blocked', 'seo_suite_ai_truncated', 'seo_suite_missing' ), true );
	}

	/** Up to 10 questions, at most once a week each. A question that gave no usable answer also waits a week. */
	public static function weekly() {
		global $wpdb;
		if ( ! Settings::automatic( 'visibility_weekly' ) || ! Settings::is_configured() || Gate::stopped() || Queue::paused() || ! Settings::supports( 'web' ) ) {
			return 0;
		}
		$since = time() - (int) ( 6.5 * DAY_IN_SECONDS );
		$tried = array_filter(
			array_map( 'intval', (array) get_option( self::TRIED, array() ) ),
			static function ( $at ) use ( $since ) {
				return $at >= $since;
			}
		);
		$skip  = $tried ? ' AND q.id NOT IN (' . implode( ',', array_map( 'intval', array_keys( $tried ) ) ) . ')' : '';
		// phpcs:ignore WordPress.DB
		$ids          = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT q.id FROM `' . self::q() . '` q LEFT JOIN `' . self::c() . "` c ON c.question_id = q.id WHERE q.status = 'on'{$skip} GROUP BY q.id HAVING MAX(c.checked_at) IS NULL OR MAX(c.checked_at) < %s ORDER BY MAX(c.checked_at) ASC LIMIT %d", gmdate( 'Y-m-d H:i:s', $since ), self::WEEK ) );
		$mode         = Budget::$mode;
		Budget::$mode = 'visibility';
		$n            = 0;
		foreach ( $ids as $id ) {
			$res = self::check( (int) $id );
			if ( ! is_wp_error( $res ) ) {
				$n++;
				continue;
			}
			$problem = Queue::service_problem( $res );
			if ( $problem ) {
				Queue::pause( $problem, $res );
			}
			if ( Gate::unsure( $res ) ) { // Not again this week.
				$tried[ (int) $id ] = time();
				update_option( self::TRIED, $tried, false );
			}
			if ( ! self::only_this( $res ) ) {
				break; // The account, the budget or the service: the next question would fail too.
			}
			$tried[ (int) $id ] = time();
			update_option( self::TRIED, $tried, false );
		}
		Budget::$mode = $mode;
		return $n;
	}

	/** @return array[] Questions with their samples, newest first. */
	public static function all() {
		global $wpdb;
		$out = array();
		// phpcs:disable WordPress.DB
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM `' . self::q() . '` ORDER BY id DESC', ARRAY_A ) as $q ) {
			$checks = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . self::c() . '` WHERE question_id = %d ORDER BY id DESC LIMIT 12', $q['id'] ), ARRAY_A ) as $n => $c ) {
				$x = array( 'at' => $c['checked_at'], 'provider' => $c['provider'], 'model' => $c['model'], 'cited' => (bool) $c['cited'], 'mentioned' => (bool) $c['mentioned'], 'rivals' => (array) json_decode( (string) $c['rivals'], true ) );
				if ( 0 === $n ) {
					$x['sources'] = (array) json_decode( (string) $c['sources'], true );
					$x['answer']  = (string) $c['answer'];
				}
				$checks[] = $x;
			}
			$out[] = array( 'id' => (int) $q['id'], 'question' => $q['question'], 'checks' => $checks );
		}
		// phpcs:enable
		return $out;
	}
}
