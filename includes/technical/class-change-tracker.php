<?php
/**
 * Notices changes that matter to search engines, and nothing else.
 *
 * Collects what happened during a request and decides at the end of it, when every field (noindex, builder data,
 * category fields) has its final value. Typos, stock counts and re-saves are ignored; a page's own last-changed
 * date only moves when the page really changed. Used by IndexNow and the XML sitemap.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Technical;

use SEO_Suite\AI\Fingerprint;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Change_Tracker {

	/** Last meaningful change, GMT. */
	const LASTMOD = '_seo_lastmod';

	/** Fingerprint at the last meaningful change. */
	const BASE = '_seo_fp';

	/** Meta whose change alters the page in search results. */
	const META = array( '_seo_title', '_seo_metadesc', '_seo_noindex', '_seo_canonical', '_price' );

	private static $posts = array();
	private static $terms = array();
	private static $gone  = array();

	public function register() {
		add_action( 'post_updated', array( $this, 'on_updated' ), 20, 3 );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 20, 3 );
		add_action( 'before_delete_post', array( $this, 'on_delete' ), 20 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $h ) {
			add_action( $h, array( $this, 'on_post_meta' ), 20, 3 );
		}
		add_action( 'update_post_meta', array( $this, 'before_post_meta' ), 20, 4 );
		add_action( 'edit_terms', array( $this, 'before_term' ), 1, 2 );
		add_action( 'saved_term', array( $this, 'on_term' ), 120, 3 );
		add_action( 'pre_delete_term', array( $this, 'on_term_delete' ), 1, 2 );
		foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $h ) {
			add_action( $h, array( $this, 'on_term_meta' ), 20, 3 );
		}
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 5 );
	}

	/* Collecting ------------------------------------------------------------ */

	private static function watched( $post ) {
		return $post instanceof \WP_Post && in_array( $post->post_type, Options::post_types(), true ) && ! wp_is_post_revision( $post );
	}

	private static function &post( $id ) {
		if ( ! isset( self::$posts[ $id ] ) ) {
			self::$posts[ $id ] = array( 'why' => array(), 'old' => '', 'base' => null );
		}
		return self::$posts[ $id ];
	}

	public function on_updated( $id, $after, $before ) {
		if ( ! self::watched( $after ) || ( 'publish' !== $before->post_status && 'publish' !== $after->post_status ) ) {
			return;
		}
		$p = &self::post( $id );
		if ( 'publish' === $before->post_status ) {
			// The address as it was, before a new slug or "__trashed" replaced it.
			$old = get_permalink( $before );
			if ( '' === $p['old'] && $old ) {
				$p['old'] = $old;
			}
			if ( null === $p['base'] ) {
				$p['base'] = Fingerprint::of( $before );
			}
		}
		$p['why']['saved'] = true;
	}

	public function on_status( $new, $old, $post ) {
		if ( $new === $old || ! self::watched( $post ) ) {
			return;
		}
		if ( 'publish' === $new ) {
			$p                     = &self::post( $post->ID );
			$p['why']['published'] = true;
		} elseif ( 'publish' === $old ) {
			$p                       = &self::post( $post->ID );
			$p['why']['unpublished'] = true;
		}
	}

	public function on_delete( $id ) {
		$post = get_post( $id );
		if ( self::watched( $post ) && 'publish' === $post->post_status ) {
			self::$gone[] = get_permalink( $post );
		}
	}

	private static $was = array();

	public function before_post_meta( $mid, $id, $key, $value ) {
		if ( in_array( $key, self::META, true ) ) {
			self::$was[ $id . $key ] = (string) get_post_meta( $id, $key, true );
		}
	}

	public function on_post_meta( $mid, $id, $key ) {
		if ( ! in_array( $key, self::META, true ) ) {
			return;
		}
		$post = get_post( $id );
		if ( ! self::watched( $post ) || 'publish' !== $post->post_status ) {
			return;
		}
		if ( isset( self::$was[ $id . $key ] ) && (string) get_post_meta( $id, $key, true ) === self::$was[ $id . $key ] ) {
			return;
		}
		$p = &self::post( $id );
		$p['why'][ in_array( $key, array( '_seo_noindex', '_seo_canonical' ), true ) ? 'robots' : 'meta' ] = true;
	}

	private static function term_link( $term_id, $tax ) {
		$l = get_term_link( (int) $term_id, $tax );
		return is_wp_error( $l ) ? '' : (string) $l;
	}

	public function before_term( $term_id, $tax ) {
		if ( in_array( $tax, Options::taxonomies(), true ) && empty( self::$terms[ $term_id ]['old'] ) ) {
			$t = get_term( $term_id, $tax );
			self::$terms[ $term_id ] = array(
				'tax'  => $tax,
				'old'  => self::term_link( $term_id, $tax ),
				'was'  => $t && ! is_wp_error( $t ) ? array( $t->name, $t->description ) : null,
				'save' => false,
				'meta' => false,
			);
		}
	}

	public function on_term( $term_id, $tt_id, $tax ) {
		if ( ! in_array( $tax, Options::taxonomies(), true ) ) {
			return;
		}
		if ( ! isset( self::$terms[ $term_id ] ) ) {
			self::$terms[ $term_id ] = array( 'tax' => $tax, 'old' => '', 'was' => null, 'meta' => false );
		}
		self::$terms[ $term_id ]['save'] = true;
	}

	public function on_term_meta( $mid, $term_id, $key ) {
		if ( ! in_array( $key, self::META, true ) ) {
			return;
		}
		$t = get_term( $term_id );
		if ( ! $t || is_wp_error( $t ) || ! in_array( $t->taxonomy, Options::taxonomies(), true ) ) {
			return;
		}
		if ( ! isset( self::$terms[ $term_id ] ) ) {
			self::$terms[ $term_id ] = array( 'tax' => $t->taxonomy, 'old' => '', 'was' => null, 'save' => false );
		}
		self::$terms[ $term_id ]['meta'] = true;
	}

	public function on_term_delete( $term_id, $tax ) {
		if ( in_array( $tax, Options::taxonomies(), true ) ) {
			$l = self::term_link( $term_id, $tax );
			if ( '' !== $l ) {
				self::$gone[] = $l;
			}
			unset( self::$terms[ $term_id ] );
		}
	}

	/* Deciding -------------------------------------------------------------- */

	/** Evaluate everything collected so far. Runs once at the end of the request. */
	public static function flush() {
		$posts       = self::$posts;
		$terms       = self::$terms;
		$gone        = array_filter( array_unique( self::$gone ) );
		self::$posts = array();
		self::$terms = array();
		self::$gone  = array();
		self::$was   = array();
		if ( ! $posts && ! $terms && ! $gone ) {
			return;
		}
		foreach ( $gone as $url ) {
			self::tell( $url, 'deleted', 0 );
		}
		foreach ( $posts as $id => $p ) {
			self::decide_post( (int) $id, $p );
		}
		foreach ( $terms as $id => $t ) {
			self::decide_term( (int) $id, $t );
		}
		Sitemaps::invalidate();
	}

	private static function decide_post( $id, array $p ) {
		clean_post_cache( $id );
		$post = get_post( $id );
		if ( ! $post ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			if ( ! empty( $p['why']['unpublished'] ) && '' !== $p['old'] ) {
				self::tell( $p['old'], 'removed', $id );
			}
			return;
		}
		$url   = (string) get_permalink( $post );
		$fp    = Fingerprint::of( $post );
		$base  = json_decode( (string) get_post_meta( $id, self::BASE, true ), true );
		$base  = is_array( $base ) ? $base : $p['base'];
		$why   = '';
		$moved = '' !== $p['old'] && $p['old'] !== $url;
		if ( ! empty( $p['why']['published'] ) ) {
			$why = 'published';
		} elseif ( $moved ) {
			$why = 'moved';
		} elseif ( ! empty( $p['why']['robots'] ) ) {
			$why = 'robots';
		} elseif ( ! empty( $p['why']['meta'] ) ) {
			$why = 'updated';
		} elseif ( is_array( $base ) && 'major' === Fingerprint::compare( $base, $fp ) ) {
			$why = 'updated';
		} elseif ( is_array( $base ) && $base['t'] !== $fp['t'] ) {
			$why = 'updated';
		}
		if ( '' === $why ) {
			// Remember where small edits started, so many of them still add up to a change.
			if ( ! metadata_exists( 'post', $id, self::BASE ) && is_array( $p['base'] ) ) {
				self::mark( $id, $p['base'], (string) get_post_meta( $id, self::LASTMOD, true ) );
			}
			return;
		}
		self::mark( $id, $fp, gmdate( 'Y-m-d H:i:s' ) );
		$index = Meta_Resolver::robots( Context::for_post( $post ) )['index'];
		if ( $index || 'robots' === $why ) {
			// A page that just became noindex is announced too, so engines come back and see it.
			self::tell( $url, $why, $id );
		}
		if ( $moved ) {
			self::tell( $p['old'], 'moved', $id );
		}
		do_action( 'seo_suite_page_changed', $id, $why );
	}

	private static function mark( $id, $fp, $when ) {
		update_post_meta( $id, self::BASE, wp_slash( wp_json_encode( $fp ) ) );
		if ( '' !== $when ) {
			update_post_meta( $id, self::LASTMOD, $when );
		}
	}

	private static function decide_term( $id, array $t ) {
		$term = get_term( $id, $t['tax'] );
		if ( ! $term || is_wp_error( $term ) ) {
			return;
		}
		$url   = self::term_link( $id, $t['tax'] );
		$moved = ! empty( $t['old'] ) && $t['old'] !== $url;
		$text  = ! empty( $t['save'] ) && ( null === $t['was'] || $t['was'] !== array( $term->name, $term->description ) );
		if ( ! $moved && ! $text && empty( $t['meta'] ) ) {
			return;
		}
		update_term_meta( $id, self::LASTMOD, gmdate( 'Y-m-d H:i:s' ) );
		$index = Meta_Resolver::robots( Context::for_term( $term ) )['index'];
		if ( '' !== $url && ( ( $index && $term->count > 0 ) || ! empty( $t['meta'] ) ) ) {
			self::tell( $url, $moved ? 'moved' : 'updated', 0 );
		}
		if ( $moved ) {
			self::tell( $t['old'], 'moved', 0 );
		}
		do_action( 'seo_suite_term_changed', $id, $t['tax'] );
	}

	private static function tell( $url, $why, $post_id ) {
		do_action( 'seo_suite_url_changed', $url, $why, $post_id );
	}

	/** Last meaningful change of a post, falling back to its modified date. */
	public static function lastmod( $post_id, $modified_gmt ) {
		$m = (string) get_post_meta( $post_id, self::LASTMOD, true );
		return '' !== $m ? $m : $modified_gmt;
	}
}
