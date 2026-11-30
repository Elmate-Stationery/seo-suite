<?php
/**
 * Extracts links from pages, page builders and category descriptions into seo_links and maintains link counts.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Indexables;

use SEO_Suite\Database;
use SEO_Suite\Evidence\Urls;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Link_Tracker {

	private static $memo = array();

	/**
	 * Links in HTML.
	 *
	 * @return array<int,array{url:string,type:string,target:int,term:int,anchor:string,nofollow:int}>
	 */
	public static function extract( $html, $resolve = true ) {
		if ( '' === trim( (string) $html ) ) {
			return array();
		}
		preg_match_all( '#<a\s([^>]*)>(.*?)(?=</a\s*>|<a\s|$)#is', $html, $m, PREG_SET_ORDER );
		$links = array();
		foreach ( $m as $a ) {
			if ( ! preg_match( '/(?<![\w-])href\s*=\s*(["\'])(.*?)\1/is', $a[1], $h ) ) {
				continue;
			}
			$url = self::absolute( $h[2] );
			if ( '' === $url ) {
				continue;
			}
			$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $a[2] ), ENT_QUOTES, 'UTF-8' ) ) );
			if ( '' === $text && preg_match( '/<img\s[^>]*(?<![\w-])alt\s*=\s*(["\'])(.*?)\1/is', $a[2], $i ) ) {
				$text = trim( html_entity_decode( $i[2], ENT_QUOTES, 'UTF-8' ) );
			}
			$links[] = self::link( $url, $text, (bool) preg_match( '/(?<![\w-])rel\s*=\s*(["\'])[^"\']*nofollow/i', $a[1] ), $resolve );
		}
		return $links;
	}

	/** Full address of an href, '' for anything that is no page link. */
	public static function absolute( $href ) {
		$href = trim( html_entity_decode( (string) $href, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto|tel|javascript|sms|data):#i', $href ) ) {
			return '';
		}
		if ( 0 === strpos( $href, '//' ) ) {
			return set_url_scheme( $href );
		}
		if ( '/' === $href[0] ) {
			return preg_replace( '#^(https?://[^/]+).*$#', '$1', home_url( '/' ) ) . $href;
		}
		return preg_match( '#^https?://#i', $href ) ? $href : '';
	}

	private static function link( $url, $anchor, $nofollow, $resolve = true ) {
		$internal = self::is_own( $url );
		list( $type, $id ) = $internal && $resolve ? self::target( $url ) : array( '', 0 );
		return array(
			'url'      => $url,
			'type'     => $internal ? 'internal' : 'external',
			'target'   => 'post' === $type ? (int) $id : 0,
			'term'     => 'term' === $type ? (int) $id : 0,
			'anchor'   => mb_substr( $anchor, 0, 250 ),
			'nofollow' => $nofollow ? 1 : 0,
		);
	}

	/** Page or category behind an own address. An address that only redirects counts for where it leads. */
	private static function target( $url ) {
		$k = strtok( $url, '#' );
		if ( ! isset( self::$memo[ $k ] ) ) {
			if ( count( self::$memo ) > 500 ) {
				self::$memo = array();
			}
			$hit = Urls::map( $k );
			if ( '' === $hit[0] ) {
				$to  = Link_Check::redirect_target( $k );
				$hit = '' !== $to && 'gone' !== $to ? Urls::map( $to ) : $hit;
			}
			if ( '' === $hit[0] ) {
				// Drafts and planned pages keep their target, so the count is right once they are public.
				$id  = (int) url_to_postid( $k );
				$hit = $id ? array( 'post', $id ) : $hit;
			}
			self::$memo[ $k ] = $hit;
		}
		return self::$memo[ $k ];
	}

	/** Addresses may mean something else after a page moved. */
	public static function forget() {
		self::$memo = array();
	}

	/** This website, with or without www. */
	public static function is_own( $url ) {
		$strip = static function ( $u ) {
			return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
		};
		$host = $strip( $url );
		return '' !== $host && $host === $strip( home_url() );
	}

	/** All links of a page with the place they are in. */
	public static function links_of( \WP_Post $post ) {
		$out  = array();
		$seen = array();
		$add  = static function ( array $links, $place ) use ( &$out, &$seen ) {
			foreach ( $links as $l ) {
				$k = $l['url'] . "\n" . $l['anchor'];
				// Page builders keep a copy of their text in the content.
				if ( 'content' !== $place && isset( $seen[ $k ] ) ) {
					continue;
				}
				$seen[ $k ] = 1;
				$l['place'] = $place;
				$out[]      = $l;
			}
		};
		$add( self::extract( $post->post_content ), 'content' );
		if ( 'product' === $post->post_type ) {
			$add( self::extract( $post->post_excerpt ), 'excerpt' );
		}
		$extra = (string) apply_filters( 'seo_suite_extra_content', '', $post );
		$add( self::extract( $extra ), 'builder' );
		$data = get_post_meta( $post->ID, '_elementor_data', true );
		if ( $data && Options::get( 'integrations', 'elementor', true ) ) {
			$data = is_string( $data ) ? json_decode( $data, true ) : $data;
			$add( is_array( $data ) ? self::builder_links( $data ) : array(), 'builder' );
		}
		return $out;
	}

	/** Buttons and pictures of Elementor keep their link in the settings. */
	private static function builder_links( array $els ) {
		$out = array();
		foreach ( $els as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$s = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
			foreach ( $s as $k => $v ) {
				if ( is_array( $v ) && isset( $v['url'] ) && is_string( $v['url'] ) && false !== strpos( (string) $k, 'link' ) ) {
					$url = self::absolute( $v['url'] );
					if ( '' !== $url ) {
						$text = '';
						foreach ( array( 'text', 'title', 'title_text', 'caption' ) as $n ) {
							if ( '' === $text && ! empty( $s[ $n ] ) && is_string( $s[ $n ] ) ) {
								$text = trim( wp_strip_all_tags( $s[ $n ] ) );
							}
						}
						$out[] = self::link( $url, $text, ! empty( $v['nofollow'] ) );
					}
				}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$out = array_merge( $out, self::builder_links( $el['elements'] ) );
			}
		}
		return $out;
	}

	public static function process( \WP_Post $post ) {
		self::store( 'post', $post->ID, self::links_of( $post ) );
	}

	public static function process_term( \WP_Term $term ) {
		$links = array();
		foreach ( self::extract( $term->description ) as $l ) {
			$l['place'] = 'desc';
			$links[]    = $l;
		}
		self::store( 'term', $term->term_id, $links );
	}

	private static function store( $source, $id, array $links ) {
		global $wpdb;
		$t   = Database::table( 'links' );
		$old = self::targets( $source, $id );
		// Results of earlier checks are kept, so saving a page checks nothing twice.
		$known = array();
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, state, state_to, checked_at FROM `{$t}` WHERE source_type = %s AND post_id = %d AND checked_at IS NOT NULL", $source, $id ), ARRAY_A ) as $r ) {
			$known[ $r['url'] ] = $r;
		}
		$wpdb->delete( $t, array( 'source_type' => $source, 'post_id' => $id ) ); // phpcs:ignore WordPress.DB
		$own   = Repository::find( $source, $id );
		$count = 0;
		$new   = array( 'post' => array(), 'term' => array() );
		foreach ( $links as $l ) {
			$ix = 0;
			foreach ( array( 'post' => $l['target'], 'term' => $l['term'] ) as $tt => $tid ) {
				if ( $tid ) {
					$x            = Repository::find( $tt, $tid );
					$ix           = $x ? (int) $x['id'] : 0;
					$new[ $tt ][] = $tid;
				}
			}
			$count += 'internal' === $l['type'] ? 1 : 0;
			$url    = mb_substr( $l['url'], 0, 255 );
			$was    = isset( $known[ $url ] ) ? $known[ $url ] : null;
			$wpdb->insert( // phpcs:ignore WordPress.DB
				$t,
				array(
					'url'                 => $url,
					'source_type'         => $source,
					'post_id'             => $id,
					'target_post_id'      => $l['target'],
					'target_term_id'      => $l['term'],
					'type'                => $l['type'],
					'anchor'              => $l['anchor'],
					'place'               => $l['place'],
					'nofollow'            => $l['nofollow'],
					'state'               => $was ? $was['state'] : '',
					'state_to'            => $was ? $was['state_to'] : '',
					'checked_at'          => $was ? $was['checked_at'] : null,
					'indexable_id'        => $own ? (int) $own['id'] : null,
					'target_indexable_id' => $ix ? $ix : null,
				)
			);
		}
		if ( $own ) {
			$wpdb->update( Database::table( 'indexables' ), array( 'link_count' => $count ), array( 'id' => (int) $own['id'] ) ); // phpcs:ignore WordPress.DB
		}
		foreach ( array( 'post', 'term' ) as $tt ) {
			self::refresh_incoming( array_unique( array_merge( $old[ $tt ], $new[ $tt ] ) ), $tt );
		}
	}

	private static function targets( $source, $id ) {
		global $wpdb;
		$t   = Database::table( 'links' );
		$out = array( 'post' => array(), 'term' => array() );
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT target_post_id, target_term_id FROM `{$t}` WHERE source_type = %s AND post_id = %d", $source, $id ) ) as $r ) {
			if ( $r->target_post_id ) {
				$out['post'][] = (int) $r->target_post_id;
			}
			if ( $r->target_term_id ) {
				$out['term'][] = (int) $r->target_term_id;
			}
		}
		return $out;
	}

	public static function remove_post( $post_id ) {
		self::remove( 'post', $post_id );
	}

	public static function remove( $source, $id ) {
		global $wpdb;
		$old = self::targets( $source, $id );
		$wpdb->delete( Database::table( 'links' ), array( 'source_type' => $source, 'post_id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		foreach ( $old as $tt => $ids ) {
			self::refresh_incoming( $ids, $tt );
		}
	}

	/** Only public sources count: a draft passes no link to anyone, and a nofollow link is no recommendation. */
	private static function counted() {
		global $wpdb;
		$t = Database::table( 'links' );
		return "FROM `{$t}` l LEFT JOIN {$wpdb->posts} p ON l.source_type = 'post' AND p.ID = l.post_id WHERE l.type = 'internal' AND l.nofollow = 0 AND ( l.source_type = 'term' OR p.post_status = 'publish' )";
	}

	/** Recompute every incoming link count. */
	public static function refresh_all() {
		global $wpdb;
		$ix   = Database::table( 'indexables' );
		$from = self::counted();
		foreach ( array( 'post', 'term' ) as $tt ) {
			$col = 'post' === $tt ? 'target_post_id' : 'target_term_id';
			$wpdb->query( "UPDATE `{$ix}` i LEFT JOIN ( SELECT l.{$col} AS id, COUNT(DISTINCT l.source_type, l.post_id) AS n {$from} AND l.{$col} > 0 AND NOT ( l.source_type = '{$tt}' AND l.post_id = l.{$col} ) GROUP BY l.{$col} ) c ON c.id = i.object_id SET i.incoming_link_count = COALESCE( c.n, 0 ) WHERE i.object_type = '{$tt}'" ); // phpcs:ignore WordPress.DB
		}
	}

	/** Recompute incoming_link_count for the given pages or categories. */
	public static function refresh_incoming( array $ids, $tt = 'post' ) {
		global $wpdb;
		$from = self::counted();
		$col  = 'post' === $tt ? 'target_post_id' : 'target_term_id';
		foreach ( $ids as $id ) {
			if ( ! $id ) {
				continue;
			}
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT l.source_type, l.post_id) {$from} AND l.{$col} = %d AND NOT ( l.source_type = %s AND l.post_id = %d )", $id, $tt, $id ) ); // phpcs:ignore WordPress.DB
			$wpdb->update( Database::table( 'indexables' ), array( 'incoming_link_count' => $n ), array( 'object_type' => $tt, 'object_id' => $id ) ); // phpcs:ignore WordPress.DB
		}
	}
}
