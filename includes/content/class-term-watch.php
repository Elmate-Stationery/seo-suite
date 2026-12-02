<?php
/**
 * Notices when a category no longer contains what its texts were written for, and when a text claims something the
 * items do not support. Compares counts and fingerprints only; no AI is asked.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\AI\Applier;
use SEO_Suite\AI\Fingerprint;
use SEO_Suite\Evidence\Opportunities;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Term_Watch {

	const BASE   = '_seo_ai_base';
	const CLAIMS = '_seo_term_claims';
	const DIRTY  = 'seo_suite_term_dirty';

	/** Shared items and properties below this count as "another category now". */
	const FLOOR = 0.7;

	private static $marks = array();

	public function register() {
		add_action( 'set_object_terms', array( $this, 'on_assign' ), 10, 6 );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 20, 3 );
		add_action( 'seo_suite_page_changed', array( $this, 'on_page' ) );
		add_action( 'seo_suite_term_changed', array( $this, 'on_term' ) );
		add_action( 'seo_suite_ai_applied', array( $this, 'on_applied' ), 10, 2 );
		add_action( 'seo_suite_content_applied', array( $this, 'on_applied' ), 10, 2 );
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 9 );
		add_action( 'seo_suite_evidence_hourly', array( __CLASS__, 'run' ) );
		add_action( 'seo_suite_evidence_daily', array( __CLASS__, 'queue_all' ) );
	}

	/* Marking ----------------------------------------------------------------- */

	private static function mark( $term_id ) {
		if ( $term_id ) {
			self::$marks[ (int) $term_id ] = 1;
		}
	}

	public function on_assign( $object, $terms, $tt_ids, $tax, $append = false, $old = array() ) {
		if ( ! in_array( $tax, Options::taxonomies(), true ) || 'publish' !== get_post_status( $object ) ) {
			return;
		}
		$now  = array_map( 'intval', (array) $tt_ids );
		$old  = array_map( 'intval', (array) $old );
		$diff = array_merge( array_diff( $now, $old ), $append ? array() : array_diff( $old, $now ) );
		foreach ( $diff as $tt ) {
			$t = get_term_by( 'term_taxonomy_id', $tt );
			self::mark( $t ? $t->term_id : 0 );
		}
	}

	public function on_status( $new, $old, $post ) {
		if ( $new !== $old && ( 'publish' === $new || 'publish' === $old ) ) {
			$this->on_page( $post->ID );
		}
	}

	public function on_page( $id ) {
		foreach ( Options::taxonomies() as $tax ) {
			if ( ! is_object_in_taxonomy( get_post_type( $id ), $tax ) ) {
				continue;
			}
			$ids = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
			foreach ( is_wp_error( $ids ) ? array() : $ids as $t ) {
				self::mark( $t );
			}
		}
	}

	/** A person edited the texts: from now on they count as written for what the category holds today. */
	public function on_term( $id ) {
		self::rebase( $id );
		self::mark( $id );
	}

	public function on_applied( $type, $id ) {
		if ( 'term' === $type ) {
			self::rebase( $id );
			self::mark( $id );
		}
	}

	public static function flush() {
		if ( ! self::$marks ) {
			return;
		}
		$d = get_option( self::DIRTY );
		$d = ( is_array( $d ) ? $d : array() ) + self::$marks;
		self::$marks = array();
		update_option( self::DIRTY, array_slice( $d, 0, 5000, true ), false );
	}

	/** Once a day every category with a text of its own is looked at. */
	public static function queue_all() {
		global $wpdb;
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return;
		}
		$tax = Options::taxonomies();
		if ( ! $tax ) {
			return;
		}
		$in = "'" . implode( "','", array_map( 'esc_sql', $tax ) ) . "'";
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT tt.term_id FROM {$wpdb->term_taxonomy} tt LEFT JOIN {$wpdb->termmeta} m ON m.term_id = tt.term_id AND m.meta_key IN (%s,%s) AND m.meta_value <> '' WHERE tt.taxonomy IN ({$in}) AND tt.count > 0 AND ( tt.description <> '' OR m.meta_id IS NOT NULL ) LIMIT 3000", Meta::PREFIX . 'title', Meta::PREFIX . 'metadesc' ) ) as $id ) {
			self::mark( $id );
		}
		self::flush();
	}

	/* Checking ---------------------------------------------------------------- */

	public static function run( $limit = 100 ) {
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return;
		}
		self::flush();
		$d  = get_option( self::DIRTY );
		$d  = is_array( $d ) ? $d : array();
		$t0 = microtime( true );
		$n  = 0;
		foreach ( array_keys( $d ) as $id ) {
			if ( $n >= ( is_numeric( $limit ) && $limit ? $limit : 100 ) || microtime( true ) - $t0 > 20 ) {
				break;
			}
			unset( $d[ $id ] );
			self::check( $id );
			$n++;
		}
		update_option( self::DIRTY, $d, false );
		return $n;
	}

	/** @return array<string,string> The texts of a category. */
	private static function texts( $t ) {
		$title = trim( (string) Meta::term( $t->term_id, 'title' ) );
		return array_filter(
			array(
				__( 'SEO title', 'seo-suite' )        => trim( str_replace( array( '%%sep%%', '%%sitename%%' ), '', $title ) ),
				__( 'Meta description', 'seo-suite' ) => trim( (string) Meta::term( $t->term_id, 'metadesc' ) ),
				__( 'Description', 'seo-suite' )      => '' !== trim( Text::plain( $t->description ) ) ? $t->description : '',
			)
		);
	}

	/** What the category holds, without its own texts. */
	private static function base( $term_id ) {
		return Terms::fingerprint( $term_id, false );
	}

	public static function rebase( $term_id ) {
		update_term_meta( $term_id, self::BASE, wp_slash( wp_json_encode( array( 'fp' => self::base( $term_id ), 'n' => count( Terms::items( $term_id, 200 ) ), 'day' => gmdate( 'Y-m-d' ) ) ) ) );
	}

	/** @return array{changed:bool,claims:array} */
	public static function check( $term_id ) {
		$out = array( 'changed' => false, 'claims' => array() );
		$t   = get_term( (int) $term_id );
		if ( ! $t instanceof \WP_Term || ! in_array( $t->taxonomy, Options::taxonomies(), true ) ) {
			return $out;
		}
		$texts = self::texts( $t );
		if ( ! $texts ) {
			delete_term_meta( $term_id, self::BASE );
			delete_term_meta( $term_id, self::CLAIMS );
			Opportunities::withdraw( 'own', 'category', 'term', $term_id );
			return $out;
		}
		$old = json_decode( (string) get_term_meta( $term_id, self::BASE, true ), true );
		if ( ! is_array( $old ) || empty( $old['fp'] ) ) {
			self::rebase( $term_id );
		} else {
			$sim = Fingerprint::similarity( $old['fp'], self::base( $term_id ) );
			$n   = count( Terms::items( $term_id, 200 ) );
			$out['changed'] = $sim < self::FLOOR && ( abs( $n - (int) $old['n'] ) >= 2 || $n >= 3 );
			if ( $out['changed'] ) {
				Opportunities::add(
					'own',
					'category',
					/* translators: %s: category name */
					sprintf( __( 'Category "%s" holds other items than when its texts were written', 'seo-suite' ), $t->name ),
					array( 'type' => 'term', 'id' => $term_id, 'score' => 30, 'key' => 'items|' . $old['day'], 'evidence' => array( 'items_then' => (int) $old['n'], 'items_now' => $n, 'shared' => round( 100 * $sim ) . '%', 'since' => $old['day'] ) )
				);
			} else {
				Opportunities::withdraw( 'own', 'category', 'term', $term_id, 'items|' . $old['day'] );
			}
		}
		foreach ( $texts as $label => $text ) {
			foreach ( Terms::claims( $term_id, $text ) as $c ) {
				$out['claims'][] = array( 'level' => $c['level'], 'where' => $label, 'text' => $c['text'], 'detail' => mb_substr( $c['detail'], 0, 200 ) );
			}
		}
		$out['claims'] = array_slice( $out['claims'], 0, 5 );
		if ( $out['claims'] ) {
			update_term_meta( $term_id, self::CLAIMS, wp_slash( wp_json_encode( $out['claims'] ) ) );
		} else {
			delete_term_meta( $term_id, self::CLAIMS );
		}
		$wrong = array_values( array_filter( $out['claims'], static function ( $c ) {
			return 'block' === $c['level'];
		} ) );
		if ( $wrong ) {
			Opportunities::add(
				'own',
				'category',
				/* translators: %s: category name */
				sprintf( __( 'Category "%s" says something its items do not support', 'seo-suite' ), $t->name ),
				array( 'type' => 'term', 'id' => $term_id, 'score' => 60, 'key' => 'claims', 'evidence' => array( 'claims' => array_map( static function ( $c ) {
					return $c['where'] . ': ' . $c['text'] . ' – ' . $c['detail'];
				}, array_slice( $wrong, 0, 3 ) ) ) )
			);
		} else {
			Opportunities::withdraw( 'own', 'category', 'term', $term_id, 'claims' );
		}
		return $out;
	}

	public static function claims( $term_id ) {
		$c = json_decode( (string) get_term_meta( $term_id, self::CLAIMS, true ), true );
		return is_array( $c ) ? $c : array();
	}
}
