<?php
/**
 * Saved competitors, their addresses and the crawl log.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Competitors;

use SEO_Suite\Crawl\Page_Parser;
use SEO_Suite\Database;
use SEO_Suite\Evidence\Audit;

defined( 'ABSPATH' ) || exit;

final class Store {

	const TYPES  = array( 'direct', 'indirect', 'content', 'marketplace' );
	const CAP    = 2000;
	const TABLES = array( 'comp_urls', 'comp_snaps', 'comp_changes', 'comp_products', 'comp_terms', 'comp_links', 'comp_jobs', 'comp_log' );

	/** Hours between discovery runs. */
	const EVERY = array(
		'daily'   => 24,
		'weekly'  => 168,
		'monthly' => 720,
	);

	public static function t( $slug = 'competitors' ) {
		return Database::table( $slug );
	}

	public static function now( $plus = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + (int) $plus );
	}

	/* Competitors ----------------------------------------------------------- */

	public static function get( $id ) {
		global $wpdb;
		$t = self::t();
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $r ? self::decode( $r ) : null;
	}

	public static function all( $status = '' ) {
		global $wpdb;
		$t    = self::t();
		$rows = $wpdb->get_results( "SELECT * FROM `{$t}` ORDER BY status, priority DESC, name", ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $r ) {
			if ( '' === $status || $status === $r['status'] ) {
				$out[] = self::decode( $r );
			}
		}
		return $out;
	}

	private static function decode( array $r ) {
		foreach ( array( 'id', 'priority', 'page_cap', 'fails' ) as $k ) {
			$r[ $k ] = (int) $r[ $k ];
		}
		$r['info']     = json_decode( (string) $r['info'], true );
		$r['info']     = is_array( $r['info'] ) ? $r['info'] : array();
		$s             = json_decode( (string) $r['sections'], true );
		$r['sections'] = is_array( $s ) ? $s : array();
		return $r;
	}

	/**
	 * Create or change a competitor.
	 *
	 * @return int|\WP_Error
	 */
	public static function save( array $in, $id = 0 ) {
		global $wpdb;
		$old  = $id ? self::get( $id ) : null;
		$data = array();
		if ( $id && ! $old ) {
			return new \WP_Error( 'seo_suite_missing', __( 'Not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		if ( ! $old ) {
			$home = self::home( isset( $in['domain'] ) ? $in['domain'] : '' );
			if ( is_wp_error( $home ) ) {
				return $home;
			}
			foreach ( self::all() as $c ) {
				if ( Page_Parser::host( $c['home'] ) === Page_Parser::host( $home ) ) {
					return new \WP_Error( 'seo_suite_duplicate', __( 'This competitor is already in the list.', 'seo-suite' ), array( 'status' => 400 ) );
				}
			}
			$data['home'] = $home;
		}
		if ( isset( $in['name'] ) || ! $old ) {
			$name         = sanitize_text_field( isset( $in['name'] ) ? $in['name'] : '' );
			$data['name'] = mb_substr( '' !== $name ? $name : Page_Parser::host( $old ? $old['home'] : $data['home'] ), 0, 190 );
		}
		if ( isset( $in['type'] ) || ! $old ) {
			$data['type'] = isset( $in['type'] ) && in_array( $in['type'], self::TYPES, true ) ? $in['type'] : 'direct';
		}
		foreach ( array( 'category' => 100, 'notes' => 5000 ) as $k => $max ) {
			if ( isset( $in[ $k ] ) ) {
				$data[ $k ] = mb_substr( 'notes' === $k ? sanitize_textarea_field( $in[ $k ] ) : sanitize_text_field( $in[ $k ] ), 0, $max );
			}
		}
		if ( isset( $in['priority'] ) || ! $old ) {
			$data['priority'] = max( 1, min( 3, (int) ( isset( $in['priority'] ) ? $in['priority'] : 2 ) ) );
		}
		if ( isset( $in['page_cap'] ) || ! $old ) {
			$data['page_cap'] = max( 10, min( 20000, (int) ( ! empty( $in['page_cap'] ) ? $in['page_cap'] : self::CAP ) ) );
		}
		if ( isset( $in['frequency'] ) || ! $old ) {
			$data['frequency'] = isset( $in['frequency'], self::EVERY[ $in['frequency'] ] ) ? $in['frequency'] : 'weekly';
		}
		if ( isset( $in['sections'] ) ) {
			$list = is_array( $in['sections'] ) ? $in['sections'] : preg_split( '/[\r\n]+/', (string) $in['sections'] );
			$keep = array();
			foreach ( $list as $s ) {
				$s   = trim( sanitize_text_field( $s ) );
				$neg = '' !== $s && '-' === $s[0];
				$s   = $neg ? ltrim( $s, '- ' ) : $s;
				$p   = preg_match( '#^https?://#i', $s ) ? (string) wp_parse_url( $s, PHP_URL_PATH ) : $s;
				if ( '' !== $p && count( $keep ) < 50 ) {
					$keep[] = ( $neg ? '-' : '' ) . '/' . ltrim( $p, '/' );
				}
			}
			$data['sections'] = wp_json_encode( array_values( array_unique( $keep ) ) );
		}
		if ( $old ) {
			if ( $data ) {
				self::update( $id, $data );
			}
			if ( isset( $data['page_cap'] ) && $data['page_cap'] > $old['page_cap'] ) {
				self::update( $id, array( 'next_run' => self::now(), 'baseline_at' => null ) );
			}
			if ( isset( $data['sections'] ) && $data['sections'] !== wp_json_encode( $old['sections'] ) ) {
				self::apply_sections( $id );
			}
			Audit::log( 'competitor_edit', array_keys( $data ), '', $id );
			return (int) $id;
		}
		$data += array(
			'status'     => 'active',
			'health'     => 'new',
			'next_run'   => self::now(),
			'created_at' => self::now(),
			'info'       => '{}',
		);
		$wpdb->insert( self::t(), $data ); // phpcs:ignore WordPress.DB
		$id = (int) $wpdb->insert_id;
		Audit::log( 'competitor_add', $data['home'], '', $id );
		return $id;
	}

	/**
	 * Home address from what the person typed.
	 *
	 * @return string|\WP_Error
	 */
	private static function home( $domain ) {
		$d = trim( (string) $domain );
		$d = preg_match( '#^https?://#i', $d ) ? $d : 'https://' . $d;
		$p = wp_parse_url( esc_url_raw( $d, array( 'http', 'https' ) ) );
		if ( empty( $p['host'] ) || false === strpos( $p['host'], '.' ) ) {
			return new \WP_Error( 'seo_suite_domain', __( 'Enter a domain, for example competitor.com.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$home = strtolower( $p['scheme'] . '://' . $p['host'] ) . '/';
		if ( Page_Parser::host( $home ) === Page_Parser::host( home_url( '/' ) ) ) {
			return new \WP_Error( 'seo_suite_domain', __( 'This is your own website.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$safe = \SEO_Suite\Crawl\Fetcher::safe_host( $home );
		return is_wp_error( $safe ) ? $safe : $home;
	}

	public static function set_status( $id, $status ) {
		if ( ! self::get( $id ) || ! in_array( $status, array( 'active', 'paused', 'archived' ), true ) ) {
			return false;
		}
		$data = array( 'status' => $status );
		if ( 'active' === $status ) {
			$data += array(
				'next_run'   => self::now(),
				'fails'      => 0,
				'wait_until' => null,
			);
		}
		self::update( $id, $data );
		Audit::log( 'competitor_' . $status, '', '', $id );
		return true;
	}

	public static function delete( $id ) {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return false;
		}
		$p = self::t( 'comp_prices' );
		$q = self::t( 'comp_products' );
		// phpcs:disable WordPress.DB
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$p}` WHERE product_id IN ( SELECT id FROM `{$q}` WHERE comp_id = %d )", $id ) );
		foreach ( self::TABLES as $slug ) {
			$wpdb->delete( self::t( $slug ), array( 'comp_id' => $id ) );
		}
		$wpdb->delete( self::t( 'opportunities' ), array( 'comp_id' => $id, 'status' => 'new' ) );
		$wpdb->delete( self::t( 'alerts' ), array( 'source' => 'competitor', 'ref_id' => $id ) );
		$wpdb->delete( self::t(), array( 'id' => $id ) );
		// phpcs:enable
		Audit::log( 'competitor_delete', '', '', $id );
		return true;
	}

	/** Change stored facts about a competitor. A null value removes the key. */
	public static function info( $id, array $set ) {
		$c = self::get( $id );
		if ( ! $c ) {
			return array();
		}
		$info = array_filter(
			array_merge( $c['info'], $set ),
			static function ( $v ) {
				return null !== $v;
			}
		);
		self::update( $id, array( 'info' => wp_json_encode( $info ) ) );
		return $info;
	}

	public static function update( $id, array $data ) {
		global $wpdb;
		$wpdb->update( self::t(), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/* Addresses ------------------------------------------------------------- */

	/** Is this address inside what the person chose to watch? */
	public static function in_sections( array $comp, $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = '' === $path ? '/' : $path;
		$yes  = false;
		$any  = false;
		foreach ( $comp['sections'] as $s ) {
			$neg = '-' === $s[0];
			$hit = 0 === strpos( $path, $neg ? substr( $s, 1 ) : $s );
			if ( $neg && $hit ) {
				return false;
			}
			if ( ! $neg ) {
				$any = true;
				$yes = $yes || $hit;
			}
		}
		return ! $any || $yes || '/' === $path;
	}

	/** After the sections changed: outside addresses are no longer fetched. Their history stays. */
	private static function apply_sections( $id ) {
		global $wpdb;
		$comp = self::get( $id );
		$t    = self::t( 'comp_urls' );
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url, state FROM `{$t}` WHERE comp_id = %d", $id ), ARRAY_A ) as $u ) {
			$in = self::in_sections( $comp, $u['url'] );
			if ( ! $in && 'outside' !== $u['state'] ) {
				self::set_url( $u['id'], array( 'state' => 'outside', 'next_check' => null ) );
			} elseif ( $in && 'outside' === $u['state'] ) {
				self::set_url( $u['id'], array( 'state' => 'new', 'next_check' => self::now() ) );
			}
		}
		// What was outside before is not new now: start a new first look.
		self::update( $id, array( 'next_run' => self::now(), 'baseline_at' => null ) );
	}

	public static function url( $id ) {
		global $wpdb;
		$t = self::t( 'comp_urls' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public static function find_url( $comp_id, $url ) {
		global $wpdb;
		$t = self::t( 'comp_urls' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE comp_id = %d AND url_hash = %s", $comp_id, md5( Page_Parser::normalise( $url ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public static function set_url( $id, array $data ) {
		global $wpdb;
		$wpdb->update( self::t( 'comp_urls' ), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function count_urls( $comp_id ) {
		global $wpdb;
		$t = self::t( 'comp_urls' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE comp_id = %d AND state <> 'outside'", $comp_id ) ); // phpcs:ignore WordPress.DB
	}

	/* Log ------------------------------------------------------------------- */

	public static function log( $comp_id, $kind, $url, $status, $ms = 0, $bytes = 0, $note = '' ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::t( 'comp_log' ),
			array(
				'comp_id' => (int) $comp_id,
				'kind'    => $kind,
				'url'     => mb_substr( (string) $url, 0, 255 ),
				'status'  => (int) $status,
				'ms'      => (int) $ms,
				'bytes'   => (int) $bytes,
				'note'    => mb_substr( (string) $note, 0, 190 ),
				'at'      => self::now(),
			)
		);
	}

	/** Retention: newest 11 versions per page, 60 days of crawl log, 24 months of changes and prices. */
	public static function purge() {
		global $wpdb;
		$s = self::t( 'comp_snaps' );
		// phpcs:disable WordPress.DB
		foreach ( (array) $wpdb->get_results( "SELECT url_id, COUNT(*) n FROM `{$s}` GROUP BY url_id HAVING n > 11 LIMIT 500", ARRAY_A ) as $r ) {
			$min = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$s}` WHERE url_id = %d ORDER BY id DESC LIMIT 1 OFFSET 10", $r['url_id'] ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$s}` WHERE url_id = %d AND id < %d", $r['url_id'], $min ) );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . self::t( 'comp_log' ) . '` WHERE at < %s', self::now( -60 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . self::t( 'comp_changes' ) . '` WHERE created_at < %s', self::now( -730 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . self::t( 'comp_prices' ) . '` WHERE at < %s', self::now( -730 * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}
}
