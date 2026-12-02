<?php
/**
 * Decides what really changed on a competitor page. A change counts only when a second look confirms it.
 * Text that differs between two looks is learned as noise; text that changes on many pages becomes one template change.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Competitors;

use SEO_Suite\Crawl\Page_Parser;
use SEO_Suite\Evidence\Alerts;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Differ {

	const CONFIRM  = 1200; // Seconds until the second look.
	const NOISE    = 800;
	const TEMPLATE = 5; // Same text changed on this many pages.
	const GROUP    = 10;

	/* Reading --------------------------------------------------------------- */

	/** The part of the parsed page that is stored. */
	public static function facts( array $f ) {
		sort( $f['schema_types'] );
		return array(
			'title'     => mb_substr( $f['title'], 0, 250 ),
			'meta'      => mb_substr( $f['meta_description'], 0, 400 ),
			'canonical' => $f['canonical'],
			'noindex'   => (bool) $f['noindex'],
			'h1'        => $f['h1'] ? $f['h1'][0] : '',
			'headings'  => array_slice( $f['headings'], 0, 60 ),
			'schema'    => array_slice( $f['schema_types'], 0, 30 ),
			'words'     => (int) $f['word_count'],
			'lang'      => $f['lang'],
			'published' => $f['published'],
			'modified'  => $f['modified'],
			'links'     => (int) $f['internal_links'],
			'images'    => (int) $f['images'],
			'product'   => $f['product'],
		);
	}

	/** @return array<string,string> Hash => text block. Lines without letters (counters, dates, prices) are left out. */
	public static function blocks( $text ) {
		$out = array();
		foreach ( explode( "\n", (string) $text ) as $line ) {
			$line = trim( $line );
			if ( preg_match_all( '/\p{L}/u', $line ) >= 3 ) {
				$out[ self::shape( $line ) ] = $line;
			}
		}
		return $out;
	}

	/** The same sentence with other digits is the same block. */
	public static function shape( $line ) {
		return 'b' . substr( md5( preg_replace( '/[\d.,:]+/u', '#', mb_strtolower( preg_replace( '/\s+/u', ' ', $line ) ) ) ), 0, 12 );
	}

	private static function noise( array $comp ) {
		return isset( $comp['info']['noise'] ) && is_array( $comp['info']['noise'] ) ? array_fill_keys( $comp['info']['noise'], true ) : array();
	}

	private static function learn( $comp_id, array $hashes ) {
		if ( ! $hashes ) {
			return;
		}
		$c    = Store::get( $comp_id );
		$list = isset( $c['info']['noise'] ) ? $c['info']['noise'] : array();
		Store::info( $comp_id, array( 'noise' => array_slice( array_values( array_unique( array_merge( $list, array_map( 'strval', $hashes ) ) ) ), -self::NOISE ) ) );
	}

	private static function hash( array $facts, array $blocks, array $noise ) {
		return md5( wp_json_encode( array( $facts['title'], $facts['meta'], $facts['canonical'], $facts['noindex'], $facts['h1'], $facts['schema'], array_keys( array_diff_key( $blocks, $noise ) ) ) ) );
	}

	private static function pack( $v ) {
		return gzcompress( wp_json_encode( $v, JSON_INVALID_UTF8_SUBSTITUTE ), 6 );
	}

	private static function unpack( $v ) {
		$d = is_string( $v ) && '' !== $v ? @gzuncompress( $v, 4194304 ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$d = false !== $d ? json_decode( $d, true ) : null;
		return is_array( $d ) ? $d : null;
	}

	/** @return array{facts:array,text:string,at:string}|null */
	public static function snapshot( $id ) {
		global $wpdb;
		$t = Store::t( 'comp_snaps' );
		$r = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB
		if ( ! $r ) {
			return null;
		}
		$b = self::unpack( $r['body'] );
		return array( 'facts' => (array) json_decode( (string) $r['facts'], true ), 'text' => $b && isset( $b['t'] ) ? $b['t'] : '', 'at' => $r['created_at'] );
	}

	private static function save( array $comp, array $u, array $facts, $text, $hash, array $set ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			Store::t( 'comp_snaps' ),
			array( 'comp_id' => $comp['id'], 'url_id' => $u['id'], 'facts' => wp_json_encode( $facts ), 'body' => self::pack( array( 't' => $text ) ), 'created_at' => Store::now() )
		);
		Store::set_url( $u['id'], $set + array( 'snapshot_id' => (int) $wpdb->insert_id, 'hash' => $hash, 'title' => $facts['title'], 'words' => $facts['words'], 'changed_at' => Store::now(), 'pending' => null ) );
	}

	/* One page --------------------------------------------------------------- */

	public static function process( array $comp, array $u, array $res, array $parsed ) {
		$set = array(
			'etag'       => $res['etag'],
			'modified'   => $res['modified'],
			'fails'      => 0,
			'gone_count' => 0,
			'gone_since' => null,
			'note'       => '',
			'checked_at' => Store::now(),
			'next_check' => Crawler::next_for( $comp, $u ),
		);
		if ( $parsed['js_only'] ) {
			Store::set_url( $u['id'], array_merge( $set, array( 'state' => 'render', 'note' => 'needs rendering', 'pending' => null ) ) );
			return;
		}
		$has = (int) $u['snapshot_id'] > 0;
		if ( ! $has && '' !== $parsed['canonical'] && Page_Parser::same_site( $parsed['canonical'], $comp['home'] ) && untrailingslashit( Page_Parser::normalise( $parsed['canonical'] ) ) !== untrailingslashit( $u['url'] ) ) {
			Discovery::add( $comp, $parsed['canonical'], array( 'source' => 'link' ) );
			Store::set_url( $u['id'], array_merge( $set, array( 'state' => 'dup', 'note' => mb_substr( $parsed['canonical'], 0, 120 ) ) ) );
			return;
		}
		$facts  = self::facts( $parsed );
		$blocks = self::blocks( $parsed['text'] );
		$noise  = self::noise( $comp );
		$hash   = self::hash( $facts, $blocks, $noise );
		$u      = self::kind( $u, $facts, $set );
		$again  = false;
		$set['state'] = 'unlisted' === $u['state'] ? 'unlisted' : 'live';
		if ( $facts['product'] && 'category' !== $u['kind'] ) {
			$again = 'pending' === Products::observe( $comp, $u, $facts['product'] );
		}
		if ( $again ) {
			$set['next_check'] = Store::now( self::CONFIRM );
		}

		if ( ! $has ) {
			self::save( $comp, $u, $facts, $parsed['text'], $hash, $set );
			self::indexes( $comp, $u, $facts, $parsed );
			if ( ! ( (int) $u['flags'] & 1 ) ) {
				self::found( $comp, $u, $facts );
			}
			return;
		}
		if ( $hash === $u['hash'] ) {
			Crawler::score( $comp, $u, false );
			Store::set_url( $u['id'], array_merge( $set, array( 'pending' => null ) ) );
			return;
		}
		$pend = self::unpack( $u['pending'] );
		if ( ! $pend ) {
			Store::set_url( $u['id'], array_merge( $set, array( 'pending' => self::pack( array( 'f' => $facts, 't' => $parsed['text'] ) ), 'next_check' => Store::now( self::CONFIRM ) ) ) );
			return;
		}

		// Second look.
		$old   = self::snapshot( $u['snapshot_id'] );
		$old   = $old ? $old : array( 'facts' => $facts, 'text' => $parsed['text'] );
		$o     = self::blocks( $old['text'] );
		$p     = self::blocks( $pend['t'] );
		$learn = array_keys( array_diff_key( $p, $blocks ) + array_diff_key( $blocks, $p ) );
		self::learn( $comp['id'], $learn );
		$noise  += array_fill_keys( $learn, true );
		$clean   = array_diff_key( $blocks, $noise );
		$before  = array_diff_key( $o, $noise );
		$hash    = self::hash( $facts, $blocks, $noise );
		$changes = self::compare( $old['facts'], $facts, $pend['f'], $before, $clean );
		Crawler::score( $comp, $u, (bool) $changes );
		if ( ! $changes ) {
			Store::set_url( $u['id'], array_merge( $set, array( 'pending' => null, 'hash' => $hash ) ) );
			return;
		}
		self::save( $comp, $u, $facts, $parsed['text'], $hash, $set );
		self::indexes( $comp, $u, $facts, $parsed );
		foreach ( $changes as $c ) {
			self::record( $comp, $u, $c['kind'], $c['severity'], $c['title'], $c['before'], $c['after'], isset( $c['data'] ) ? $c['data'] : array() );
		}
	}

	private static function kind( array $u, array $facts, array &$set ) {
		$k = $u['kind'];
		if ( 'home' !== $k ) {
			if ( $facts['product'] && ( '' !== $facts['product']['price'] || 'json-ld' === $facts['product']['source'] ) ) {
				$k = 'product';
			} elseif ( array_intersect( array( 'Article', 'BlogPosting', 'NewsArticle' ), $facts['schema'] ) ) {
				$k = 'post';
			} elseif ( array_intersect( array( 'CollectionPage', 'ProductCollection', 'OfferCatalog' ), $facts['schema'] ) && 'post' !== $k ) {
				$k = 'category';
			}
		}
		if ( $k !== $u['kind'] ) {
			$u['kind']   = $k;
			$set['kind'] = $k;
		}
		return $u;
	}

	private static function indexes( array $comp, array $u, array $facts, array $parsed ) {
		global $wpdb;
		Keywords::index( $comp['id'], $u['id'], $u['url'], $facts, $parsed['text'] );
		$t = Store::t( 'comp_links' );
		$wpdb->delete( $t, array( 'from_id' => $u['id'] ) ); // phpcs:ignore WordPress.DB
		$seen = array();
		foreach ( $parsed['links'] as $l ) {
			$hash = md5( Page_Parser::normalise( $l['url'] ) );
			if ( $l['internal'] && ! $l['nav'] && $hash !== $u['url_hash'] && ! isset( $seen[ $hash ] ) && count( $seen ) < 60 ) {
				$seen[ $hash ] = true;
				$wpdb->insert( $t, array( 'comp_id' => $comp['id'], 'from_id' => $u['id'], 'to_hash' => $hash, 'anchor' => $l['text'] ) ); // phpcs:ignore WordPress.DB
			}
		}
	}

	private static function found( array $comp, array $u, array $facts ) {
		$date = '' !== $facts['published'] ? $facts['published'] : $u['lastmod'];
		$ts   = '' !== $date ? strtotime( $date ) : false;
		$new  = $ts && '' !== $facts['published'] && $ts >= time() - 30 * DAY_IN_SECONDS;
		$kind = 'category' === $u['kind'] ? 'new_category' : ( 'product' === $u['kind'] ? 'new_product' : 'new_page' );
		self::record(
			$comp,
			$u,
			$kind,
			'category' === $u['kind'] ? 3 : 2,
			$new ? __( 'Newly published', 'seo-suite' ) : __( 'Newly discovered (publication date not known)', 'seo-suite' ),
			'',
			'' !== $facts['title'] ? $facts['title'] : $u['url'],
			array( 'published' => $new ? gmdate( 'Y-m-d', $ts ) : '', 'words' => $facts['words'], 'page_kind' => $u['kind'] )
		);
	}

	/** Facts must be the same in both new looks; text was already cleaned of what differed. */
	private static function compare( array $old, array $new, array $pend, array $before, array $after ) {
		$out    = array();
		$fields = array(
			'title'     => array( 2, __( 'Title changed', 'seo-suite' ) ),
			'h1'        => array( 2, __( 'Main heading changed', 'seo-suite' ) ),
			'meta'      => array( 1, __( 'Meta description changed', 'seo-suite' ) ),
			'canonical' => array( 2, __( 'Canonical address changed', 'seo-suite' ) ),
			'noindex'   => array( 2, $new['noindex'] ? __( 'Now asks not to be indexed', 'seo-suite' ) : __( 'May be indexed again', 'seo-suite' ) ),
			'schema'    => array( 1, __( 'Structured data types changed', 'seo-suite' ) ),
		);
		foreach ( $fields as $k => $f ) {
			$a = isset( $old[ $k ] ) ? $old[ $k ] : '';
			if ( $a !== $new[ $k ] && isset( $pend[ $k ] ) && $pend[ $k ] === $new[ $k ] ) {
				$str = static function ( $v ) {
					return is_array( $v ) ? implode( ', ', $v ) : ( is_bool( $v ) ? ( $v ? 'noindex' : 'index' ) : (string) $v );
				};
				$out[] = array( 'kind' => $k, 'severity' => $f[0], 'title' => $f[1], 'before' => $str( $a ), 'after' => $str( $new[ $k ] ) );
			}
		}
		$add = array_diff_key( $after, $before );
		$rem = array_diff_key( $before, $after );
		if ( $add || $rem ) {
			$w     = Text::count_words( implode( "\n", $add ) ) + Text::count_words( implode( "\n", $rem ) );
			$size  = max( 1, Text::count_words( implode( "\n", $before ) ), Text::count_words( implode( "\n", $after ) ) );
			$ratio = min( 1, $w / ( 2 * $size ) );
			$ratio = $add && $rem ? $ratio : min( 1, $w / $size );
			$short = static function ( $list ) {
				return array_map(
					static function ( $s ) {
						return mb_substr( $s, 0, 300 );
					},
					array_slice( array_values( $list ), 0, 20 )
				);
			};
			$out[] = array(
				'kind'     => 'content',
				'severity' => $ratio < 0.05 ? 1 : ( $ratio < 0.3 ? 2 : 3 ),
				/* translators: %d: percent */
				'title'    => sprintf( __( 'Text changed (about %d%%)', 'seo-suite' ), max( 1, (int) round( 100 * $ratio ) ) ),
				'before'   => (string) ( isset( $old['words'] ) ? $old['words'] : '' ),
				'after'    => (string) $new['words'],
				'data'     => array(
					'added'   => $short( $add ),
					'removed' => $short( $rem ),
					'ratio'   => round( $ratio, 3 ),
					'blocks'  => array_slice( array_map( 'strval', array_merge( array_keys( $add ), array_keys( $rem ) ) ), 0, 80 ),
					'drop'    => ! empty( $old['words'] ) ? round( 1 - $new['words'] / $old['words'], 2 ) : 0,
				),
			);
		}
		return $out;
	}

	/* Changes ---------------------------------------------------------------- */

	/** @return int Change ID, 0 when the same change was recorded in the last 14 days. */
	public static function record( array $comp, array $u, $kind, $severity, $title, $before, $after, array $data = array() ) {
		global $wpdb;
		$t  = Store::t( 'comp_changes' );
		$fp = md5( $u['id'] . '|' . $kind . '|' . $after . '|' . ( isset( $data['blocks'] ) ? implode( ',', $data['blocks'] ) : '' ) );
		// phpcs:ignore WordPress.DB
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE fp = %s AND created_at > %s LIMIT 1", $fp, Store::now( -14 * DAY_IN_SECONDS ) ) ) ) {
			return 0;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$t,
			array(
				'comp_id'    => $comp['id'],
				'url_id'     => (int) $u['id'],
				'kind'       => $kind,
				'severity'   => (int) $severity,
				'title'      => mb_substr( $title, 0, 250 ),
				'before_v'   => mb_substr( (string) $before, 0, 2000 ),
				'after_v'    => mb_substr( (string) $after, 0, 2000 ),
				'data'       => wp_json_encode( $data ),
				'status'     => 'new',
				'fp'         => $fp,
				'created_at' => Store::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	private static function status( array $ids, $status, $alert = 0 ) {
		global $wpdb;
		if ( $ids ) {
			$in = implode( ',', array_map( 'intval', $ids ) );
			$t  = Store::t( 'comp_changes' );
			$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = %s, alert_id = %d WHERE id IN ({$in})", $status, $alert ) ); // phpcs:ignore WordPress.DB
		}
	}

	/** Every active competitor; called hourly. */
	public static function classify_all() {
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return;
		}
		foreach ( Store::all( 'active' ) as $c ) {
			self::classify( $c );
		}
	}

	/** Group, rate and report changes that are old enough for grouping. */
	public static function classify( array $comp, $age = 3600 ) {
		global $wpdb;
		$t = Store::t( 'comp_changes' );
		$x = Store::t( 'comp_urls' );
		// phpcs:ignore WordPress.DB
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.*, x.url, x.kind AS page_kind, x.watch, x.title AS page_title FROM `{$t}` c LEFT JOIN `{$x}` x ON x.id = c.url_id WHERE c.comp_id = %d AND c.status = 'new' AND c.created_at <= %s ORDER BY c.id ASC LIMIT 2000", $comp['id'], Store::now( -$age ) ), ARRAY_A );
		if ( ! $rows ) {
			return 0;
		}
		foreach ( $rows as &$r ) {
			$r['data'] = (array) json_decode( (string) $r['data'], true );
		}
		unset( $r );
		$rows = self::structure( $comp, $rows );
		$rows = self::template( $comp, $rows );
		$rows = self::grouped( $comp, $rows );
		$n    = 0;
		foreach ( $rows as $r ) {
			$sev = self::severity( $r );
			$wpdb->update( $t, array( 'severity' => $sev ), array( 'id' => $r['id'] ) ); // phpcs:ignore WordPress.DB
			$id  = 0;
			if ( $sev >= 2 ) {
				$name = '' !== (string) $r['page_title'] ? $r['page_title'] : (string) $r['url'];
				$id   = Alerts::add(
					'competitor',
					$r['kind'],
					$sev - 1,
					$comp['name'] . ': ' . $r['title'] . ' - ' . mb_substr( $name, 0, 120 ),
					array( 'url' => $r['url'], 'change' => (int) $r['id'], 'before' => mb_substr( $r['before_v'], 0, 300 ), 'after' => mb_substr( $r['after_v'], 0, 300 ) ),
					array( 'ref' => $comp['id'], 'key' => $r['fp'] )
				);
				$n   += $id ? 1 : 0;
			}
			self::status( array( $r['id'] ), 'done', $id );
		}
		return $n;
	}

	/** 1 low, 2 medium, 3 high, 4 critical. */
	private static function severity( array $r ) {
		$s = (int) $r['severity'];
		if ( 'content' === $r['kind'] && $s >= 3 && ! in_array( $r['page_kind'], array( 'home', 'category', 'product', 'page' ), true ) ) {
			$s = 2;
		}
		if ( in_array( $r['kind'], array( 'new_page', 'new_product', 'new_category' ), true ) && 2 === $s && Keywords::relevant( $r['after_v'] ) ) {
			$s = 3;
		}
		if ( (int) $r['watch'] ) {
			$s = 'content' === $r['kind'] && isset( $r['data']['ratio'] ) && $r['data']['ratio'] >= 0.3 ? 4 : $s + 1;
		}
		if ( 'price' === $r['kind'] && ! empty( $r['data']['own'] ) ) {
			$s = isset( $r['data']['percent'] ) && $r['data']['percent'] <= -20 ? 4 : 3;
		}
		return max( 1, min( 4, $s ) );
	}

	/** Text suddenly missing on many pages usually means the site was rebuilt or the parser no longer fits. */
	private static function structure( array $comp, array $rows ) {
		$drop = array();
		$all  = 0;
		foreach ( $rows as $r ) {
			if ( 'content' === $r['kind'] ) {
				++$all;
				if ( isset( $r['data']['drop'] ) && $r['data']['drop'] >= 0.7 ) {
					$drop[] = (int) $r['id'];
				}
			}
		}
		if ( count( $drop ) < 5 || count( $drop ) < 0.5 * $all ) {
			return $rows;
		}
		/* translators: 1: competitor, 2: number */
		$a = Alerts::add( 'competitor', 'structure', 1, sprintf( __( '%1$s: site structure changed. Text can no longer be read on %2$d pages, so their changes are held back.', 'seo-suite' ), $comp['name'], count( $drop ) ), array( 'url' => $comp['home'] ), array( 'ref' => $comp['id'] ) );
		self::status( $drop, 'held', $a );
		return array_filter(
			$rows,
			static function ( $r ) use ( $drop ) {
				return ! in_array( (int) $r['id'], $drop, true );
			}
		);
	}

	private static function template( array $comp, array $rows ) {
		global $wpdb;
		$t     = Store::t( 'comp_changes' );
		$count = array();
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT url_id, data FROM `{$t}` WHERE comp_id = %d AND kind = 'content' AND created_at > %s", $comp['id'], Store::now( -7 * DAY_IN_SECONDS ) ), ARRAY_A ) as $c ) {
			$d = json_decode( (string) $c['data'], true );
			foreach ( isset( $d['blocks'] ) ? $d['blocks'] : array() as $b ) {
				$count[ $b ][ $c['url_id'] ] = true;
			}
		}
		$tpl = array();
		foreach ( $count as $b => $urls ) {
			if ( count( $urls ) >= self::TEMPLATE ) {
				$tpl[] = (string) $b;
			}
		}
		if ( ! $tpl ) {
			return $rows;
		}
		self::learn( $comp['id'], $tpl );
		$hit = array();
		$out = array();
		foreach ( $rows as $r ) {
			$own = 'content' === $r['kind'] && ! empty( $r['data']['blocks'] ) ? array_diff( array_map( 'strval', $r['data']['blocks'] ), $tpl ) : array( 1 );
			if ( ! $own || ( 'content' === $r['kind'] && count( $own ) < 0.1 * count( $r['data']['blocks'] ) ) ) {
				$hit[] = $r;
			} else {
				$out[] = $r;
			}
		}
		if ( $hit ) {
			$ids = array_column( $hit, 'id' );
			/* translators: 1: competitor, 2: number */
			$a = Alerts::add( 'competitor', 'template', 1, sprintf( __( '%1$s: template change. The same text changed on %2$d pages.', 'seo-suite' ), $comp['name'], count( $hit ) ), array( 'url' => $hit[0]['url'], 'added' => isset( $hit[0]['data']['added'] ) ? array_slice( $hit[0]['data']['added'], 0, 3 ) : array(), 'removed' => isset( $hit[0]['data']['removed'] ) ? array_slice( $hit[0]['data']['removed'], 0, 3 ) : array() ), array( 'ref' => $comp['id'], 'key' => md5( implode( ',', $tpl ) ) ) );
			self::status( $ids, 'template', $a );
		}
		return $out;
	}

	/** The same kind of change on many pages at once is one message. */
	private static function grouped( array $comp, array $rows ) {
		$kinds = array();
		foreach ( $rows as $r ) {
			$kinds[ $r['kind'] ][] = $r;
		}
		$out   = array();
		$total = max( 1, Store::count_urls( $comp['id'] ) );
		foreach ( $kinds as $kind => $list ) {
			if ( count( $list ) < self::GROUP || in_array( $kind, array( 'content', 'price' ), true ) ) {
				$out = array_merge( $out, $list );
				continue;
			}
			$single = array();
			$many   = array();
			foreach ( $list as $r ) {
				if ( (int) $r['watch'] || ( 0 === strpos( $kind, 'new_' ) && self::severity( $r ) >= 3 && count( $single ) < 10 ) ) {
					$single[] = $r;
				} else {
					$many[] = $r;
				}
			}
			$out = array_merge( $out, $single );
			if ( ! $many ) {
				continue;
			}
			$wide = 'deleted' === $kind && count( $many ) >= 0.2 * $total;
			$ex   = array();
			foreach ( array_slice( $many, 0, 20 ) as $r ) {
				$ex[] = '' !== (string) $r['after_v'] && 0 === strpos( $kind, 'new_' ) ? $r['after_v'] : (string) $r['url'];
			}
			/* translators: 1: competitor, 2: what happened, 3: number */
			$a = Alerts::add( 'competitor', $kind . '_many', $wide ? 3 : ( in_array( $kind, array( 'meta', 'schema', 'moved' ), true ) ? 1 : 2 ), sprintf( __( '%1$s: %2$s on %3$d pages', 'seo-suite' ), $comp['name'], $many[0]['title'], count( $many ) ), array( 'url' => $comp['home'], 'examples' => $ex ), array( 'ref' => $comp['id'], 'key' => gmdate( 'oW' ) ) );
			self::status( array_column( $many, 'id' ), 'grouped', $a );
		}
		return $out;
	}

	/** Changes for the screen. */
	public static function search( array $f, $page = 1, $per = 25 ) {
		global $wpdb;
		$t     = Store::t( 'comp_changes' );
		$x     = Store::t( 'comp_urls' );
		$where = array( '1=1' );
		$args  = array();
		foreach ( array( 'comp' => 'c.comp_id', 'url' => 'c.url_id' ) as $k => $col ) {
			if ( ! empty( $f[ $k ] ) ) {
				$where[] = $col . ' = %d';
				$args[]  = (int) $f[ $k ];
			}
		}
		if ( ! empty( $f['kind'] ) ) {
			$where[] = 'c.kind = %s';
			$args[]  = $f['kind'];
		}
		if ( ! empty( $f['severity'] ) ) {
			$where[] = 'c.severity >= %d';
			$args[]  = (int) $f['severity'];
		}
		if ( ! empty( $f['since'] ) ) {
			$where[] = 'c.created_at >= %s';
			$args[]  = $f['since'];
		}
		$w = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB
		$n    = "SELECT COUNT(*) FROM `{$t}` c WHERE {$w}";
		$q    = "SELECT c.*, x.url, x.title AS page_title, x.kind AS page_kind FROM `{$t}` c LEFT JOIN `{$x}` x ON x.id = c.url_id WHERE {$w} ORDER BY c.id DESC LIMIT %d OFFSET %d";
		$tot  = (int) $wpdb->get_var( $args ? $wpdb->prepare( $n, $args ) : $n );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $q, array_merge( $args, array( $per, ( max( 1, $page ) - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		$items = array();
		foreach ( $rows as $r ) {
			$d       = (array) json_decode( (string) $r['data'], true );
			$items[] = array(
				'id'       => (int) $r['id'],
				'comp'     => (int) $r['comp_id'],
				'url_id'   => (int) $r['url_id'],
				'url'      => (string) $r['url'],
				'page'     => (string) $r['page_title'],
				'type'     => (string) $r['page_kind'],
				'kind'     => $r['kind'],
				'severity' => (int) $r['severity'],
				'title'    => $r['title'],
				'before'   => $r['before_v'],
				'after'    => $r['after_v'],
				'added'    => isset( $d['added'] ) ? $d['added'] : array(),
				'removed'  => isset( $d['removed'] ) ? $d['removed'] : array(),
				'note'     => isset( $d['ai'] ) ? $d['ai'] : null,
				'status'   => $r['status'],
				'at'       => $r['created_at'],
			);
		}
		return array( 'items' => $items, 'total' => $tot, 'per' => $per );
	}
}
