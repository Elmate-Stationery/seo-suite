<?php
/**
 * Internal links: suggestions with their evidence, insertion after approval, new addresses for old links, and undo.
 * Phrases come from keyphrases, titles and real searches. No AI is asked.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\AI\Applier;
use SEO_Suite\Evidence\Audit;
use SEO_Suite\Database;
use SEO_Suite\Evidence\Changes;
use SEO_Suite\Evidence\Index_Status;
use SEO_Suite\Evidence\Stability;
use SEO_Suite\Evidence\Urls;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Indexables\Link_Check;
use SEO_Suite\Indexables\Link_Tracker;
use SEO_Suite\Indexables\Prominent_Words;
use SEO_Suite\Indexables\Repository;
use SEO_Suite\Meta;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Links {

	const TARGETS    = 40;
	const CAP        = 300;
	const PER_SOURCE = 3;
	const PER_TARGET = 5;
	const CURSOR     = 'seo_suite_link_cursor';

	public function register() {
		add_action( 'seo_suite_evidence_daily', array( __CLASS__, 'suggest' ), 30, 0 );
		add_action( 'deleted_post', array( __CLASS__, 'on_delete' ) );
	}

	private static function t() {
		return Database::table( 'link_suggestions' );
	}

	private static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	private static function err( $msg, $status = 400, $code = 'seo_suite_links', array $data = array() ) {
		return new \WP_Error( $code, $msg, array( 'status' => $status ) + $data );
	}

	public static function on_delete( $id ) {
		global $wpdb;
		$t = self::t();
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE status = 'new' AND ( ( source_type = 'post' AND source_id = %d ) OR ( target_type = 'post' AND target_id = %d ) )", $id, $id ) ); // phpcs:ignore WordPress.DB
	}

	/* Finding ----------------------------------------------------------------- */

	private static function indexable( $type, $id ) {
		$o = 'term' === $type ? get_term( $id ) : get_post( $id );
		if ( ! $o || is_wp_error( $o ) || ( 'post' === $type && ( 'publish' !== $o->post_status || '' !== $o->post_password ) ) ) {
			return false;
		}
		$r = Meta_Resolver::robots( 'term' === $type ? Context::for_term( $o ) : Context::for_post( $o ) );
		return ! empty( $r['index'] );
	}

	/** Pages that need links most. @return array<int,array{0:string,1:int,2:string}> Type, ID, why. */
	private static function targets( $limit ) {
		global $wpdb;
		$out = array();
		$add = static function ( $type, $id, $why ) use ( &$out, $limit ) {
			$k = $type . ':' . $id;
			if ( ! isset( $out[ $k ] ) && count( $out ) < $limit ) {
				$out[ $k ] = array( $type, (int) $id, $why );
			}
		};
		// A different part of the orphans each day, so all get their turn.
		$c     = (int) get_option( self::CURSOR, 0 );
		$half  = (int) floor( $limit / 2 );
		$total = Link_Check::orphans( 1, 1 )['total'];
		$pages = max( 1, (int) ceil( $total / max( 1, $half ) ) );
		foreach ( Link_Check::orphans( $c % $pages + 1, $half )['items'] as $o ) {
			$add( 'post', $o['id'], 'orphan' );
		}
		$s = Database::table( 'item_state' );
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( "SELECT object_type, object_id FROM `{$s}` WHERE content_info LIKE '%\"why\":\"position\"%' ORDER BY object_id" ) as $i => $r ) {
			$add( $r->object_type, $r->object_id, 'position' );
			if ( $i > 60 ) {
				break;
			}
		}
		$ix = Database::table( 'indexables' );
		$n  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$ix}` WHERE is_public = 1 AND incoming_link_count BETWEEN 0 AND 2 AND ( ( object_type = 'post' AND post_status = 'publish' ) OR object_type = 'term' )" ); // phpcs:ignore WordPress.DB
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT object_type, object_id FROM `{$ix}` WHERE is_public = 1 AND incoming_link_count BETWEEN 0 AND 2 AND ( ( object_type = 'post' AND post_status = 'publish' ) OR object_type = 'term' ) ORDER BY object_id DESC LIMIT %d OFFSET %d", $limit, $n > $limit ? ( $c * $half ) % $n : 0 ) ) as $r ) {
			$add( $r->object_type, $r->object_id, 'few' );
		}
		update_option( self::CURSOR, $c + 1, false );
		return array_values( $out );
	}

	/** Phrases that mean this page. @return array<string,array> Phrase => from, impressions, position. */
	private static function phrases( $type, $id ) {
		global $wpdb;
		$out = array();
		$add = static function ( $p, $from, array $x = array() ) use ( &$out ) {
			$p     = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $p, ENT_QUOTES, 'UTF-8' ) ) ) );
			$words = preg_split( '/\s+/u', $p );
			$k     = mb_strtolower( $p );
			// One word says too little, unless a person chose it as keyphrase.
			if ( '' === $p || isset( $out[ $k ] ) || count( $words ) > 6 || mb_strlen( $p ) < 5 || ( count( $words ) < 2 && 'focuskw' !== $from ) ) {
				return;
			}
			$out[ $k ] = array( 'phrase' => $p, 'from' => $from ) + $x;
		};
		$add( 'term' === $type ? Meta::term( $id, 'focuskw' ) : Meta::post( $id, 'focuskw' ), 'focuskw' );
		$o = 'term' === $type ? get_term( $id ) : get_post( $id );
		$add( 'term' === $type ? $o->name : $o->post_title, 'title' );
		$q = Database::table( 'gsc_queries' );
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT query, SUM(impressions) i, SUM(position*impressions)/SUM(impressions) p FROM `{$q}` WHERE url_hash = %s AND end_day >= %s GROUP BY query HAVING i >= 20 ORDER BY i DESC LIMIT 8", Urls::hash( Urls::of( $type, $id ) ), gmdate( 'Y-m-d', time() - 100 * DAY_IN_SECONDS ) ) ) as $r ) {
			$add( $r->query, 'gsc', array( 'impressions' => (int) $r->i, 'position' => round( (float) $r->p, 1 ) ) );
		}
		// A phrase that is another page's keyphrase would point Google to the wrong page.
		$ix = Database::table( 'indexables' );
		foreach ( array_keys( $out ) as $k ) {
			if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$ix}` WHERE primary_focus_keyword = %s AND is_public = 1 AND NOT ( object_type = %s AND object_id = %d )", $k, $type, $id ) ) ) { // phpcs:ignore WordPress.DB
				unset( $out[ $k ] );
			}
		}
		return $out;
	}

	/** Words two pages have in common, 0 to 1. */
	private static function overlap( $type, $id, $source ) {
		global $wpdb;
		$a = Repository::find( $type, $id );
		$b = Repository::find( 'post', $source );
		if ( ! $a || ! $b ) {
			return 0.0;
		}
		$t = Database::table( 'prominent_words' );
		$w = (float) $wpdb->get_var( $wpdb->prepare( "SELECT SUM( LEAST( x.weight, y.weight ) ) FROM `{$t}` x INNER JOIN `{$t}` y ON y.stem = x.stem AND y.indexable_id = %d WHERE x.indexable_id = %d", $b['id'], $a['id'] ) ); // phpcs:ignore WordPress.DB
		return min( 1.0, $w / 3 );
	}

	/** Can a link be written into this page's text? '' when yes. */
	public static function blocked( $post ) {
		if ( ! $post || ! in_array( $post->post_type, Options::post_types(), true ) ) {
			return __( 'This content type is not part of the SEO settings.', 'seo-suite' );
		}
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) || preg_match( '/\[(vc_row|et_pb_section|fl_builder|fusion_builder)/', $post->post_content ) ) {
			return __( 'This page is made with a page builder. Set the link there.', 'seo-suite' );
		}
		if ( '' !== Inventory::dynamic( $post ) ) {
			return __( 'Parts of this page are made by shortcodes or other blocks. Set the link in the editor.', 'seo-suite' );
		}
		return '';
	}

	public static function score( array $f ) {
		$s  = array( 'gsc' => 40, 'focuskw' => 35, 'title' => 30 )[ $f['from'] ];
		$s += 'gsc' === $f['from'] ? min( 15, 5 * log10( max( 1, $f['impressions'] ) ) ) : 0;
		$s += 'orphan' === $f['why'] ? 25 : ( $f['incoming'] <= 2 ? 10 : 0 );
		$s += 'position' === $f['why'] ? 15 : 0;
		return round( min( 100, $s + 20 * $f['overlap'] ), 1 );
	}

	/** Daily: look for places that already mention a page that needs links. */
	public static function suggest( $limit = self::TARGETS ) {
		global $wpdb;
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return 0;
		}
		if ( ! Options::enabled( 'enable_text_link_counter' ) || Link_Check::indexing() ) {
			return 0;
		}
		self::tidy();
		$t    = self::t();
		$open = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE status = 'new'" ); // phpcs:ignore WordPress.DB
		$n    = 0;
		$t0   = microtime( true );
		foreach ( $open < self::CAP ? self::targets( $limit ) : array() as $x ) {
			if ( $open + $n >= self::CAP || microtime( true ) - $t0 > 40 ) {
				break;
			}
			$n += self::suggest_for( $x[0], $x[1], $x[2] );
		}
		return $n;
	}

	public static function suggest_for( $type, $id, $why = 'few' ) {
		global $wpdb;
		if ( ! self::indexable( $type, $id ) ) {
			return 0;
		}
		// A page Google says is a duplicate or gone gets no links.
		$ix = Index_Status::of( $type, $id );
		if ( $ix && in_array( $ix['status'], array( 'not_found', 'soft404', 'duplicate', 'noindex' ), true ) ) {
			return 0;
		}
		$t     = self::t();
		$links = Database::table( 'links' );
		$i     = Database::table( 'indexables' );
		$in    = "'" . implode( "','", array_map( 'esc_sql', Options::post_types() ) ) . "'";
		$col   = 'term' === $type ? 'target_term_id' : 'target_post_id';
		$row   = Repository::find( $type, $id );
		$has   = $row ? (int) $row['incoming_link_count'] : 0;
		$room  = self::PER_TARGET - (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE status = 'new' AND target_type = %s AND target_id = %d", $type, $id ) ); // phpcs:ignore WordPress.DB
		$n     = 0;
		foreach ( $room > 0 ? self::phrases( $type, $id ) : array() as $p ) {
			// phpcs:ignore WordPress.DB
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN `{$i}` x ON x.object_type = 'post' AND x.object_id = p.ID AND x.is_public = 1 WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ({$in}) AND p.ID <> %d AND p.post_content LIKE %s AND NOT EXISTS ( SELECT 1 FROM `{$links}` l WHERE l.source_type = 'post' AND l.post_id = p.ID AND l.{$col} = %d ) ORDER BY p.post_modified DESC LIMIT 20", 'post' === $type ? $id : 0, '%' . $wpdb->esc_like( explode( ' ', $p['phrase'] )[0] ) . '%' . $wpdb->esc_like( (string) substr( strrchr( ' ' . $p['phrase'], ' ' ), 1 ) ) . '%', $id ) );
			foreach ( $ids as $src ) {
				if ( $n >= $room ) {
					break 2;
				}
				$n += self::consider( $type, $id, get_post( $src ), $p, array( 'why' => $why, 'incoming' => $has ) ) ? 1 : 0;
			}
		}
		return $n;
	}

	private static function consider( $type, $id, $post, array $p, array $f ) {
		global $wpdb;
		$t  = self::t();
		$fp = md5( 'new|post:' . $post->ID . "|{$type}:{$id}" );
		// One suggestion per pair, ever: what a person rejected is not asked again.
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE fp = %s", $fp ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		if ( mb_strtolower( trim( (string) Meta::post( $post->ID, 'focuskw' ) ) ) === mb_strtolower( $p['phrase'] ) || '' !== self::blocked( $post ) ) {
			return false;
		}
		list( $links, $words ) = Link_Editor::density( $post->post_content );
		$open                  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE status = 'new' AND source_type = 'post' AND source_id = %d", $post->ID ) ); // phpcs:ignore WordPress.DB
		if ( $open >= self::PER_SOURCE || $links + $open + 1 > max( 2, $words / 100 ) ) {
			return false;
		}
		$at = Link_Editor::find( $post->post_content, $p['phrase'] );
		if ( ! $at ) {
			return false;
		}
		$f += $p + array( 'overlap' => round( self::overlap( $type, $id, $post->ID ), 2 ) );
		// The same words on a page about something else are a coincidence.
		if ( 'focuskw' !== $f['from'] && $f['overlap'] < 0.1 ) {
			return false;
		}
		return (bool) $wpdb->insert( // phpcs:ignore WordPress.DB
			$t,
			array(
				'kind'        => 'new',
				'source_type' => 'post',
				'source_id'   => $post->ID,
				'target_type' => $type,
				'target_id'   => $id,
				'phrase'      => mb_substr( $p['phrase'], 0, 190 ),
				'anchor'      => mb_substr( $at['anchor'], 0, 190 ),
				'context'     => wp_json_encode( array( $at['before'], $at['after'] ) ),
				'url'         => Urls::of( $type, $id ),
				'score'       => self::score( $f ),
				'evidence'    => wp_json_encode( $f ),
				'status'      => 'new',
				'fp'          => $fp,
				'created_at'  => self::now(),
				'updated_at'  => self::now(),
			)
		);
	}

	/** Drop open suggestions that are no longer possible or needed. */
	public static function tidy() {
		global $wpdb;
		$t = self::t();
		foreach ( (array) $wpdb->get_results( "SELECT * FROM `{$t}` WHERE status = 'new'", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
			$p = get_post( $r['source_id'] );
			if ( ! $p || 'publish' !== $p->post_status || ! self::indexable( $r['target_type'], $r['target_id'] ) || self::linked( $r ) || ! Link_Editor::find( $p->post_content, $r['phrase'] ) ) {
				$wpdb->delete( $t, array( 'id' => $r['id'] ) ); // phpcs:ignore WordPress.DB
			}
		}
	}

	private static function linked( array $r ) {
		global $wpdb;
		$l   = Database::table( 'links' );
		$col = 'term' === $r['target_type'] ? 'target_term_id' : 'target_post_id';
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$l}` WHERE source_type = %s AND post_id = %d AND {$col} = %d LIMIT 1", $r['source_type'], $r['source_id'], $r['target_id'] ) ); // phpcs:ignore WordPress.DB
	}

	/* Reading ----------------------------------------------------------------- */

	public static function get( $id ) {
		global $wpdb;
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public static function counts() {
		global $wpdb;
		$t   = self::t();
		$out = array( 'new' => 0, 'applied' => 0, 'rejected' => 0, 'reverted' => 0 );
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) n FROM `{$t}` GROUP BY status" ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ $r->status ] = (int) $r->n;
		}
		return $out;
	}

	public static function search( $status, $page = 1, $per = 20 ) {
		global $wpdb;
		$t      = self::t();
		$status = in_array( $status, array( 'new', 'applied', 'rejected', 'reverted' ), true ) ? $status : 'new';
		$order  = 'new' === $status ? 'score DESC, id' : 'updated_at DESC, id DESC';
		$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE status = %s", $status ) ); // phpcs:ignore WordPress.DB
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE status = %s ORDER BY {$order} LIMIT %d OFFSET %d", $status, $per, ( max( 1, (int) $page ) - 1 ) * $per ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array( 'items' => array_map( array( __CLASS__, 'present' ), $rows ), 'total' => $total, 'per' => $per );
	}

	public static function present( array $r ) {
		$e   = (array) json_decode( (string) $r['evidence'], true );
		$why = array();
		if ( 'new' === $r['kind'] ) {
			$from = isset( $e['from'] ) ? $e['from'] : '';
			if ( 'gsc' === $from ) {
				/* translators: 1: impressions, 2: position */
				$why[] = sprintf( __( 'Google showed the target for these words %1$d times, on average at position %2$s (Search Console).', 'seo-suite' ), $e['impressions'], $e['position'] );
			} elseif ( 'focuskw' === $from ) {
				$why[] = __( 'These words are the keyphrase of the target.', 'seo-suite' );
			} else {
				$why[] = __( 'These words are the title of the target.', 'seo-suite' );
			}
			if ( isset( $e['why'] ) && 'orphan' === $e['why'] ) {
				$why[] = __( 'No page links to the target.', 'seo-suite' );
			} elseif ( isset( $e['incoming'] ) ) {
				/* translators: %d: pages */
				$why[] = sprintf( __( 'Pages linking to the target: %d.', 'seo-suite' ), $e['incoming'] );
			}
			if ( isset( $e['why'] ) && 'position' === $e['why'] ) {
				$why[] = __( 'The target is close to the first places in Search Console.', 'seo-suite' );
			}
			if ( ! empty( $e['overlap'] ) ) {
				/* translators: %d: percent */
				$why[] = sprintf( __( 'Shared topic words: %d%%.', 'seo-suite' ), round( 100 * $e['overlap'] ) );
			}
		}
		$hold = 'new' === $r['status'] ? Stability::hold( 'post', (int) $r['source_id'], array( 'link:post:' . $r['target_id'] ) ) : null;
		return array(
			'id'      => (int) $r['id'],
			'kind'    => $r['kind'],
			'source'  => Urls::describe( $r['source_type'], (int) $r['source_id'] ),
			'target'  => (int) $r['target_id'] ? Urls::describe( $r['target_type'], (int) $r['target_id'] ) : array( 'title' => $r['url'], 'url' => $r['url'], 'edit' => '', 'kind' => '' ),
			'anchor'  => html_entity_decode( $r['anchor'], ENT_QUOTES, 'UTF-8' ),
			'context' => (array) json_decode( (string) $r['context'], true ),
			'url'     => $r['url'],
			'score'   => (float) $r['score'],
			'why'     => $why,
			'status'  => $r['status'],
			'hold'    => $hold ? $hold['text'] : '',
			'date'    => $r['updated_at'],
			'can'     => Urls::can_edit( $r['source_type'], (int) $r['source_id'] ),
		);
	}

	/* Deciding ---------------------------------------------------------------- */

	private static function set( $id, array $cols ) {
		global $wpdb;
		$wpdb->update( self::t(), $cols + array( 'updated_at' => self::now() ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/** Change the status once, so a double click does nothing twice. */
	private static function claim( $id, $from, $to ) {
		global $wpdb;
		$t = self::t();
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = %s, user_id = %d, updated_at = %s WHERE id = %d AND status = %s", $to, get_current_user_id(), self::now(), (int) $id, $from ) ); // phpcs:ignore WordPress.DB
	}

	private static function open( $id, $status ) {
		$r = self::get( $id );
		if ( ! $r ) {
			return self::err( __( 'Not found.', 'seo-suite' ), 404 );
		}
		if ( ! Urls::can_edit( $r['source_type'], (int) $r['source_id'] ) ) {
			return self::err( __( 'You may not edit this page.', 'seo-suite' ), 403 );
		}
		return $r['status'] === $status ? $r : self::err( __( 'This was decided already.', 'seo-suite' ), 409 );
	}

	public static function reject( $id ) {
		$r = self::open( $id, 'new' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::claim( $id, 'new', 'rejected' );
		Audit::log( 'link_reject', array( 'id' => (int) $id ), $r['source_type'], (int) $r['source_id'] );
		do_action( 'seo_suite_review', 'reject', 'link', $r['source_type'], (int) $r['source_id'], array( 'phrase' => $r['phrase'] ) );
		return true;
	}

	/** Put the approved link into the text. */
	public static function apply( $id, $reason = '' ) {
		$r = self::open( $id, 'new' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$src = (int) $r['source_id'];
		clean_post_cache( $src );
		$post = get_post( $src );
		$why  = self::blocked( $post );
		if ( '' !== $why ) {
			return self::err( $why, 409 );
		}
		$type = $r['target_type'];
		$tid  = (int) $r['target_id'];
		if ( ! self::indexable( $type, $tid ) ) {
			return self::err( __( 'The target is not public any more.', 'seo-suite' ), 409 );
		}
		Link_Tracker::process( $post );
		if ( self::linked( $r ) ) {
			return self::err( __( 'The page links there already.', 'seo-suite' ), 409 );
		}
		$url = Urls::of( $type, $tid );
		$new = Link_Editor::insert( $post->post_content, $r['phrase'], $url );
		if ( ! $new ) {
			return self::err( __( 'The text was changed; these words are not there any more.', 'seo-suite' ), 409 );
		}
		$reason = sanitize_text_field( $reason );
		$key    = 'link:' . $type . ':' . $tid;
		$hold   = apply_filters( 'seo_suite_ai_hold', null, 'post', $src, $key, false, 0 );
		if ( $hold && '' === $reason ) {
			return self::err( $hold['text'], 409, 'seo_suite_hold', array( 'hold' => $hold ) );
		}
		if ( ! self::claim( $id, 'new', 'applied' ) ) {
			return self::err( __( 'This was decided already.', 'seo-suite' ), 409 );
		}
		$old    = $post->post_content;
		$change = Changes::record(
			'post',
			$src,
			array(
				'strategy' => 'links',
				'source'   => 'ai',
				/* translators: %s: page title */
				'summary'  => sprintf( __( 'Link to "%s" added', 'seo-suite' ), Urls::describe( $type, $tid )['title'] ),
				'reason'   => $r['phrase'],
				'override' => $hold ? $reason : '',
				'snapshot' => array( 'link' => array( 'anchor' => $new['anchor'], 'url' => $url ) ),
			)
		);
		$res    = Applier::put_content( $src, $new['html'] );
		$stored = (string) get_post( $src )->post_content;
		if ( is_wp_error( $res ) || 1 > substr_count( $stored, $new['link'] ) || str_replace( $new['link'], $new['anchor'], $stored ) !== str_replace( $new['link'], $new['anchor'], $old ) ) {
			// Something on the site changed the text while saving: put the page back.
			if ( ! is_wp_error( $res ) ) {
				Applier::put_content( $src, $old );
			}
			Changes::undo( $change );
			self::set( $id, array( 'status' => 'new' ) );
			return is_wp_error( $res ) ? $res : self::err( __( 'Another plugin changes text while saving. The page was put back.', 'seo-suite' ), 500 );
		}
		self::set( $id, array( 'change_id' => $change, 'url' => $url, 'undo_data' => wp_json_encode( array( 'link' => $new['link'], 'anchor' => $new['anchor'] ) ) ) );
		Link_Tracker::process( get_post( $src ) );
		Audit::log( 'link_add', array( 'id' => (int) $id, 'to' => $key ), 'post', $src );
		do_action( 'seo_suite_review', 'approve', 'link', 'post', $src, array( 'phrase' => $r['phrase'] ) );
		return true;
	}

	/* Addresses --------------------------------------------------------------- */

	/** Text of one place of a page. */
	private static function text( $type, $id, $place ) {
		if ( 'term' === $type ) {
			$t = get_term( $id );
			return $t && ! is_wp_error( $t ) ? (string) $t->description : '';
		}
		clean_post_cache( $id );
		$p = get_post( $id );
		return $p ? (string) ( 'excerpt' === $place ? $p->post_excerpt : $p->post_content ) : '';
	}

	private static function write( $type, $id, $place, $html ) {
		if ( 'term' === $type ) {
			$t = get_term( $id );
			return Jobs::save_term( $id, $t->taxonomy, $html );
		}
		if ( 'excerpt' === $place ) {
			$had = has_filter( 'excerpt_save_pre', 'wp_filter_post_kses' );
			if ( false !== $had ) {
				kses_remove_filters();
			}
			$r = wp_update_post( wp_slash( array( 'ID' => $id, 'post_excerpt' => $html ) ), true );
			if ( false !== $had ) {
				kses_init_filters();
			}
			return is_wp_error( $r ) ? $r : true;
		}
		return Applier::put_content( $id, $html );
	}

	/** Point one old link to where its redirect leads. */
	public static function readdress( $link_id ) {
		global $wpdb;
		$l = Database::table( 'links' );
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$l}` WHERE id = %d", (int) $link_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $r ) {
			return self::err( __( 'Not found.', 'seo-suite' ), 404 );
		}
		$type = $r['source_type'];
		$src  = (int) $r['post_id'];
		if ( ! Urls::can_edit( $type, $src ) ) {
			return self::err( __( 'You may not edit this page.', 'seo-suite' ), 403 );
		}
		// Judge again now: the redirect may be gone since the last check.
		$now = 'internal' === $r['type'] ? Link_Check::judge( $r['url'] ) : null;
		$to  = $now ? $now[1] : $r['state_to'];
		if ( ( $now && 'redirect' !== $now[0] ) || ( ! $now && 'redirect' !== $r['state'] ) || '' === $to || ! in_array( $r['place'], array( 'content', 'excerpt', 'desc' ), true ) ) {
			return self::err( __( 'There is no newer address for this link, or it is set in a page builder.', 'seo-suite' ), 409 );
		}
		$old = self::text( $type, $src, $r['place'] );
		$new = Link_Editor::readdress( $old, $r['url'], $to );
		if ( ! $new['n'] ) {
			return self::err( __( 'The text was changed; the link is not there any more.', 'seo-suite' ), 409 );
		}
		$change = Changes::record( $type, $src, array( 'strategy' => 'minor', 'source' => 'ai', 'summary' => __( 'Old link address updated', 'seo-suite' ), 'reason' => $r['url'] ) );
		$res    = self::write( $type, $src, $r['place'], $new['html'] );
		if ( is_wp_error( $res ) ) {
			Changes::undo( $change );
			return $res;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::t(),
			array(
				'kind'        => 'address',
				'source_type' => $type,
				'source_id'   => $src,
				'target_type' => '',
				'target_id'   => 0,
				'phrase'      => '',
				'anchor'      => mb_substr( $r['anchor'], 0, 190 ),
				'context'     => wp_json_encode( array( $r['url'], $to ) ),
				'url'         => mb_substr( $to, 0, 255 ),
				'evidence'    => '[]',
				'undo_data'   => wp_json_encode( array( 'place' => $r['place'], 'from' => $r['url'], 'to' => $to, 'old' => $old, 'stored' => md5( self::text( $type, $src, $r['place'] ) ) ) ),
				'status'      => 'applied',
				'change_id'   => $change,
				'user_id'     => get_current_user_id(),
				'fp'          => md5( 'address|' . $link_id . '|' . microtime() . wp_rand() ),
				'created_at'  => self::now(),
				'updated_at'  => self::now(),
			)
		);
		self::renew( $type, $src );
		Audit::log( 'link_address', array( 'from' => $r['url'], 'to' => $to, 'n' => $new['n'] ), $type, $src );
		return true;
	}

	private static function renew( $type, $id ) {
		if ( 'term' === $type ) {
			$t = get_term( $id );
			if ( $t && ! is_wp_error( $t ) ) {
				Link_Tracker::process_term( $t );
			}
		} elseif ( get_post( $id ) ) {
			Link_Tracker::process( get_post( $id ) );
		}
	}

	/** Every link to one old address, where this user may edit. @return array{done:int,errors:string[]} */
	public static function readdress_all( $url, $limit = 50 ) {
		global $wpdb;
		$l   = Database::table( 'links' );
		$out = array( 'done' => 0, 'errors' => array() );
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT MIN(id) FROM `{$l}` WHERE url = %s AND state = 'redirect' AND place IN ('content','excerpt','desc') GROUP BY source_type, post_id, place LIMIT %d", $url, $limit ) ) as $id ) {
			$r = self::readdress( (int) $id );
			if ( is_wp_error( $r ) ) {
				$out['errors'][] = $r->get_error_message();
			} else {
				$out['done']++;
			}
		}
		return $out;
	}

	/* Undo -------------------------------------------------------------------- */

	public static function undo( $id ) {
		$r = self::open( $id, 'applied' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$u     = (array) json_decode( (string) $r['undo_data'], true );
		$type  = $r['source_type'];
		$src   = (int) $r['source_id'];
		$place = isset( $u['place'] ) ? $u['place'] : 'content';
		$now   = self::text( $type, $src, $place );
		if ( 'new' === $r['kind'] ) {
			$html = Link_Editor::remove( $now, isset( $u['link'] ) ? $u['link'] : '', isset( $u['anchor'] ) ? $u['anchor'] : '' );
		} else {
			$html = md5( $now ) === $u['stored'] ? $u['old'] : null;
			if ( null === $html && false === strpos( $u['old'], $u['to'] ) ) {
				$b    = Link_Editor::readdress( $now, mb_substr( $u['to'], 0, 255 ), $u['from'] );
				$html = $b['n'] ? $b['html'] : null;
			}
		}
		if ( null === $html ) {
			return self::err( __( 'The text was changed since then. Please change the link in the editor.', 'seo-suite' ), 409 );
		}
		if ( ! self::claim( $id, 'applied', 'reverted' ) ) {
			return self::err( __( 'This was decided already.', 'seo-suite' ), 409 );
		}
		$res = self::write( $type, $src, $place, $html );
		if ( is_wp_error( $res ) ) {
			self::set( $id, array( 'status' => 'applied' ) );
			return $res;
		}
		Changes::undo( (int) $r['change_id'] );
		self::renew( $type, $src );
		Audit::log( 'link_undo', array( 'id' => (int) $id ), $type, $src );
		return true;
	}
}
