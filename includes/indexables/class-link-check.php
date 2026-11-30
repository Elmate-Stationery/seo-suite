<?php
/**
 * Finds links that lead nowhere, through a redirect or to a hidden page. Own addresses are judged from the database;
 * only addresses WordPress does not know are requested, a few per hour. Other websites are only asked when switched on.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Indexables;

use SEO_Suite\AI\Settings;
use SEO_Suite\Database;
use SEO_Suite\Evidence\Urls;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Redirects\Store;

defined( 'ABSPATH' ) || exit;

final class Link_Check {

	/** Days until a link is judged again. */
	const OWN_DAYS      = 3;
	const EXTERNAL_DAYS = 21;

	const REQUESTS_OWN      = 10;
	const REQUESTS_EXTERNAL = 15;

	const CURSOR = 'seo_suite_link_index';

	public function register() {
		add_action( 'seo_suite_evidence_hourly', array( __CLASS__, 'hourly' ) );
		add_action( 'post_updated', array( $this, 'on_update' ), 20, 3 );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 20, 3 );
		add_action( 'edited_term', array( __CLASS__, 'renew_term' ) );
	}

	private static function t() {
		return Database::table( 'links' );
	}

	/* Keeping up to date ------------------------------------------------------ */

	/** A page moved or changed: judge the links to it again soon. */
	public function on_update( $id, $after, $before ) {
		if ( $after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent ) {
			self::renew( 'post', $id );
		}
	}

	public function on_status( $new, $old, $post ) {
		if ( $new === $old ) {
			return;
		}
		self::renew( 'post', $post->ID );
		if ( 'publish' === $new || 'publish' === $old ) {
			global $wpdb;
			$t = self::t();
			// What this page links to gained or lost a link.
			// phpcs:ignore WordPress.DB
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT target_post_id p, target_term_id t FROM `{$t}` WHERE source_type = 'post' AND post_id = %d", $post->ID ) ) as $r ) {
				Link_Tracker::refresh_incoming( array( (int) $r->p ) );
				Link_Tracker::refresh_incoming( array( (int) $r->t ), 'term' );
			}
		}
	}

	public static function renew_term( $id ) {
		self::renew( 'term', $id );
	}

	private static function renew( $type, $id ) {
		global $wpdb;
		$wpdb->update( self::t(), array( 'checked_at' => null ), array( 'term' === $type ? 'target_term_id' : 'target_post_id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function hourly() {
		self::index_step( 100 );
		self::run( 400, self::REQUESTS_OWN );
		if ( Settings::get( 'check_external' ) ) {
			self::run_external( self::REQUESTS_EXTERNAL );
		}
	}

	/** Read the links of everything once after an update. */
	public static function index_step( $limit = 100 ) {
		global $wpdb;
		$c = get_option( self::CURSOR );
		if ( ! is_array( $c ) || ! empty( $c['done'] ) ) {
			return 0;
		}
		$n  = 0;
		$t0 = microtime( true );
		$ok = \SEO_Suite\Options::enabled( 'enable_text_link_counter' );
		if ( $ok ) {
			$in = "'" . implode( "','", array_map( 'esc_sql', \SEO_Suite\Options::post_types() ) ) . "'";
			// phpcs:ignore WordPress.DB
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status IN ('publish','draft','future','private','pending') AND post_type IN ({$in}) ORDER BY ID LIMIT %d", $c['post'], $limit ) ) as $id ) {
				Link_Tracker::process( get_post( $id ) );
				$c['post'] = (int) $id;
				if ( ++$n % 50 === 0 ) {
					if ( function_exists( 'wp_cache_flush_runtime' ) ) {
						wp_cache_flush_runtime();
					}
				}
				if ( microtime( true ) - $t0 > 20 ) {
					break;
				}
			}
			if ( $n < $limit && microtime( true ) - $t0 < 20 ) {
				$terms = get_terms( array( 'taxonomy' => \SEO_Suite\Options::taxonomies(), 'hide_empty' => false, 'number' => $limit, 'offset' => $c['term'], 'orderby' => 'term_id' ) );
				$terms = is_wp_error( $terms ) ? array() : $terms;
				foreach ( $terms as $term ) {
					Link_Tracker::process_term( $term );
					$c['term']++;
					$n++;
				}
				$c['done'] = count( $terms ) < $limit;
			}
		} else {
			$c['done'] = true;
		}
		if ( ! empty( $c['done'] ) ) {
			Link_Tracker::refresh_all();
		}
		update_option( self::CURSOR, $c, false );
		return $n;
	}

	public static function restart() {
		update_option( self::CURSOR, array( 'post' => 0, 'term' => 0, 'done' => false ), false );
	}

	public static function indexing() {
		$c = get_option( self::CURSOR );
		return is_array( $c ) && empty( $c['done'] );
	}

	/* Judging ----------------------------------------------------------------- */

	/** Judge own addresses that were not looked at lately, each once however often it is linked. */
	public static function run( $limit = 400, $requests = 0 ) {
		global $wpdb;
		$t   = self::t();
		$n   = 0;
		$t0  = microtime( true );
		$ask = 0;
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT url FROM `{$t}` WHERE type = 'internal' AND ( checked_at IS NULL OR checked_at < %s ) GROUP BY url ORDER BY MIN( COALESCE( checked_at, '2000-01-01' ) ) LIMIT %d", gmdate( 'Y-m-d H:i:s', time() - self::OWN_DAYS * DAY_IN_SECONDS ), $limit ) ) as $url ) {
			$r = self::judge( $url );
			if ( null === $r ) {
				if ( $ask >= $requests ) {
					continue;
				}
				$ask++;
				$r = self::ask( $url, true );
			}
			self::save( $url, $r );
			$n++;
			if ( microtime( true ) - $t0 > 25 ) {
				break;
			}
		}
		return $n;
	}

	public static function run_external( $limit = 15 ) {
		global $wpdb;
		$t = self::t();
		$n = 0;
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, MAX(state) AS state FROM `{$t}` WHERE type = 'external' AND ( checked_at IS NULL OR checked_at < %s OR ( state = 'suspect' AND checked_at < %s ) ) GROUP BY url ORDER BY MIN( COALESCE( checked_at, '2000-01-01' ) ) LIMIT %d", gmdate( 'Y-m-d H:i:s', time() - self::EXTERNAL_DAYS * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), $limit ) ) as $x ) {
			$r = self::ask( $x->url, false );
			// A website that fails once may only be down for a moment.
			if ( 'broken' === $r[0] && ! in_array( $x->state, array( 'suspect', 'broken' ), true ) ) {
				$r[0] = 'suspect';
			}
			self::save( $x->url, $r );
			$n++;
		}
		return $n;
	}

	private static function save( $url, array $r ) {
		global $wpdb;
		$wpdb->update( self::t(), array( 'state' => $r[0], 'state_to' => mb_substr( $r[1], 0, 255 ), 'checked_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'url' => $url ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * State of an own address from the database.
	 *
	 * @return array{0:string,1:string}|null State and where it leads; null when only a request can tell.
	 */
	public static function judge( $url ) {
		$plain = strtok( $url, '#' );
		$to    = self::redirect_target( $plain );
		if ( 'gone' === $to ) {
			return array( 'gone', '' );
		}
		if ( '' !== $to ) {
			return array( 'redirect', $to );
		}
		list( $type, $id ) = Urls::map( $plain );
		if ( 'home' === $type ) {
			return array( 'ok', '' );
		}
		if ( '' !== $type ) {
			$ctx = 'post' === $type ? Context::for_post( get_post( $id ) ) : Context::for_term( get_term( $id ) );
			$rob = Meta_Resolver::robots( $ctx );
			if ( empty( $rob['index'] ) ) {
				return array( 'noindex', '' );
			}
			$own = Urls::of( $type, $id );
			// Only the path tells whether WordPress would send visitors on.
			if ( ! strpos( $plain, '?' ) && ! Urls::same( $own, $plain ) && ! self::under( $plain, $own ) ) {
				return array( 'redirect', $own );
			}
			return array( 'ok', '' );
		}
		$id = (int) url_to_postid( $plain );
		if ( $id && 'publish' !== get_post_status( $id ) ) {
			return array( 'broken', '' );
		}
		// Uploaded files.
		$up = wp_get_upload_dir();
		if ( 0 === strpos( set_url_scheme( $plain, 'http' ), set_url_scheme( $up['baseurl'], 'http' ) . '/' ) ) {
			$f = $up['basedir'] . rawurldecode( substr( set_url_scheme( strtok( $plain, '?' ), 'http' ), strlen( set_url_scheme( $up['baseurl'], 'http' ) ) ) );
			return array( false === strpos( $f, '..' ) && file_exists( $f ) ? 'ok' : 'broken', '' );
		}
		return null;
	}

	/** Pages of one text or archive ( /page/2/ ) belong to their address. */
	private static function under( $url, $own ) {
		return (bool) preg_match( '#^' . preg_quote( untrailingslashit( preg_replace( '#^https?://(www\.)?#', '', $own ) ), '#' ) . '/(page/)?\d+/?$#i', preg_replace( '#^https?://(www\.)?#', '', $url ) );
	}

	/** Where an old address leads: a redirect of this plugin or an old slug. 'gone' for 410, '' for none. */
	public static function redirect_target( $url, $depth = 0 ) {
		global $wpdb;
		$path  = Store::to_path( strtok( $url, '#' ) );
		$parts = explode( '?', $path, 2 );
		$base  = Store::normalize( $parts[0] );
		$row   = Store::find_plain( array( $base . ( isset( $parts[1] ) ? '?' . $parts[1] : '' ), $base ) );
		if ( ! $row ) {
			foreach ( (array) Store::active_regex() as $x ) {
				if ( @preg_match( '@' . str_replace( '@', '\@', $x['origin'] ) . '@i', $parts[0], $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					$row           = $x;
					$row['target'] = preg_replace_callback( '/\$(\d)/', static function ( $g ) use ( $m ) {
						return isset( $m[ (int) $g[1] ] ) ? $m[ (int) $g[1] ] : '';
					}, (string) $x['target'] );
					break;
				}
			}
		}
		if ( $row ) {
			if ( in_array( (int) $row['type'], array( 410, 451 ), true ) ) {
				return 'gone';
			}
			$to = preg_match( '#^https?://#i', $row['target'] ) ? $row['target'] : home_url( $row['target'] );
			if ( Urls::same( $to, $url ) ) {
				return '';
			}
			// Follow chains, so the link can point straight to the end.
			$next = $depth < 5 && Link_Tracker::is_own( $to ) ? self::redirect_target( $to, $depth + 1 ) : '';
			return '' !== $next ? $next : $to;
		}
		if ( '' === Urls::map( $url )[0] ) {
			$slug = sanitize_title( basename( untrailingslashit( $parts[0] ) ) );
			$id   = '' !== $slug ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = '_wp_old_slug' AND m.meta_value = %s ORDER BY m.post_id DESC LIMIT 1", $slug ) ) : 0; // phpcs:ignore WordPress.DB
			if ( $id ) {
				$to = (string) get_permalink( $id );
				return Urls::same( $to, $url ) ? '' : $to;
			}
		}
		return '';
	}

	/** @return array{0:string,1:string} */
	private static function ask( $url, $own ) {
		$args = array( 'timeout' => 6, 'redirection' => 0, 'user-agent' => 'SEO Suite link check; ' . home_url( '/' ) );
		$res  = $own ? wp_remote_head( $url, $args ) : wp_safe_remote_head( $url, $args );
		if ( ! is_wp_error( $res ) && in_array( (int) wp_remote_retrieve_response_code( $res ), array( 405, 501 ), true ) ) {
			return array( 'unknown', '' ); // Does not answer this kind of question.
		}
		if ( is_wp_error( $res ) ) {
			return array( $own ? 'unknown' : 'broken', '' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 200 && $code < 300 ) {
			return array( 'ok', '' );
		}
		if ( in_array( $code, array( 301, 308 ), true ) || ( $own && in_array( $code, array( 302, 307 ), true ) ) ) {
			$to = (string) wp_remote_retrieve_header( $res, 'location' );
			return array( $own ? 'redirect' : 'ok', $own ? Link_Tracker::absolute( $to ) : '' );
		}
		if ( 410 === $code ) {
			return array( 'gone', '' );
		}
		return array( 404 === $code ? 'broken' : 'unknown', '' );
	}

	/* Reading ----------------------------------------------------------------- */

	public static function labels() {
		return array(
			'broken'   => __( 'Leads nowhere', 'seo-suite' ),
			'gone'     => __( 'Removed for good (410)', 'seo-suite' ),
			'redirect' => __( 'Old address (redirect)', 'seo-suite' ),
			'noindex'  => __( 'Leads to a page hidden from Google', 'seo-suite' ),
		);
	}

	/** Public sources only; a broken link in a draft bothers nobody. */
	private static function public_sql() {
		global $wpdb;
		$t = self::t();
		return "FROM `{$t}` l LEFT JOIN {$wpdb->posts} p ON l.source_type = 'post' AND p.ID = l.post_id WHERE ( l.source_type = 'term' OR p.post_status = 'publish' )";
	}

	public static function counts() {
		global $wpdb;
		$out = array_fill_keys( array_keys( self::labels() ), 0 );
		foreach ( (array) $wpdb->get_results( 'SELECT l.state, COUNT(*) AS n ' . self::public_sql() . " AND l.state <> '' GROUP BY l.state" ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ $r->state ] = (int) $r->n;
		}
		$out['waiting'] = (int) $wpdb->get_var( 'SELECT COUNT(*) ' . self::public_sql() . " AND l.type = 'internal' AND l.checked_at IS NULL" ); // phpcs:ignore WordPress.DB
		$out['total']   = (int) $wpdb->get_var( 'SELECT COUNT(*) ' . self::public_sql() . " AND l.type = 'internal'" ); // phpcs:ignore WordPress.DB
		return $out;
	}

	/** Links with a problem. @return array{items:array,total:int,per:int} */
	public static function search( $state, $page = 1, $per = 25 ) {
		global $wpdb;
		$states = isset( self::labels()[ $state ] ) ? array( $state ) : array( 'broken', 'gone', 'redirect', 'noindex' );
		$in     = "'" . implode( "','", $states ) . "'";
		$sql    = self::public_sql() . " AND l.state IN ({$in})";
		$total  = (int) $wpdb->get_var( 'SELECT COUNT(*) ' . $sql ); // phpcs:ignore WordPress.DB
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.* {$sql} ORDER BY FIELD(l.state,'broken','gone','redirect','noindex'), l.url, l.id LIMIT %d OFFSET %d", $per, ( max( 1, (int) $page ) - 1 ) * $per ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$labels = self::labels();
		foreach ( $rows as &$r ) {
			$can = Urls::can_edit( $r['source_type'], $r['post_id'] );
			$r   = array(
				'id'     => (int) $r['id'],
				'source' => Urls::describe( $r['source_type'], (int) $r['post_id'] ),
				'url'    => $r['url'],
				'own'    => 'internal' === $r['type'],
				'to'     => $r['state_to'],
				'anchor' => $r['anchor'],
				'place'  => $r['place'],
				'state'  => $r['state'],
				'label'  => $labels[ $r['state'] ],
				'can'    => $can,
				'fix'    => $can && 'redirect' === $r['state'] && '' !== $r['state_to'] && in_array( $r['place'], array( 'content', 'excerpt', 'desc' ), true ),
			);
		}
		return array( 'items' => $rows, 'total' => $total, 'per' => $per );
	}

	/** IDs of published posts in a menu of the site. */
	private static function in_menus() {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->postmeta} t ON t.post_id = m.post_id AND t.meta_key = '_menu_item_type' AND t.meta_value = 'post_type' WHERE m.meta_key = '_menu_item_object_id'" ) ); // phpcs:ignore WordPress.DB
		// Menus of block themes.
		foreach ( (array) $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE post_type = 'wp_navigation' AND post_status = 'publish'" ) as $c ) { // phpcs:ignore WordPress.DB
			if ( preg_match_all( '/<!-- wp:navigation-(?:link|submenu) (\{.*?\}) (?:\/)?-->/s', $c, $m ) ) {
				foreach ( $m[1] as $json ) {
					$a = json_decode( $json, true );
					if ( ! empty( $a['id'] ) && ( empty( $a['kind'] ) || 'post-type' === $a['kind'] ) ) {
						$ids[] = (int) $a['id'];
					}
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/** Pages that are reachable without a link in a text. */
	public static function not_orphans() {
		static $ids = null;
		if ( null === $ids ) {
			$ids = array_merge( self::in_menus(), array( 0, (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ), (int) get_option( 'wp_page_for_privacy_policy' ) ) );
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $k ) {
				$ids[] = (int) get_option( 'woocommerce_' . $k . '_page_id' );
			}
			$ids = array_values( array_unique( $ids ) );
		}
		return $ids;
	}

	/**
	 * Indexable pages no text links to. Menus count as links; category lists are named, because visitors find the
	 * page there but the list says nothing about it.
	 */
	public static function orphans( $page = 1, $per = 25 ) {
		global $wpdb;
		$ix   = Database::table( 'indexables' );
		$not   = implode( ',', self::not_orphans() );
		$where = "WHERE object_type = 'post' AND post_status = 'publish' AND is_public = 1 AND is_protected = 0 AND COALESCE( incoming_link_count, 0 ) = 0 AND object_id NOT IN ({$not})";
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$ix}` {$where}" ); // phpcs:ignore WordPress.DB
		$items = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT object_id, object_sub_type FROM `{$ix}` {$where} ORDER BY object_id DESC LIMIT %d OFFSET %d", $per, ( max( 1, (int) $page ) - 1 ) * $per ) ) as $r ) { // phpcs:ignore WordPress.DB
			$id    = (int) $r->object_id;
			$lists = array();
			foreach ( get_object_taxonomies( $r->object_sub_type, 'objects' ) as $tax ) {
				if ( $tax->public && in_array( $tax->name, \SEO_Suite\Options::taxonomies(), true ) ) {
					$names = wp_get_object_terms( $id, $tax->name, array( 'fields' => 'names' ) );
					$lists = array_merge( $lists, is_wp_error( $names ) ? array() : $names );
				}
			}
			$o       = get_post_type_object( $r->object_sub_type );
			$items[] = Urls::describe( 'post', $id ) + array( 'type' => 'post', 'id' => $id, 'lists' => array_slice( $lists, 0, 3 ), 'archive' => $o && $o->has_archive ? $o->labels->name : ( 'post' === $r->object_sub_type ? __( 'Blog', 'seo-suite' ) : '' ) );
		}
		return array( 'items' => $items, 'total' => $total, 'per' => $per );
	}
}
