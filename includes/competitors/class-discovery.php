<?php
/**
 * Finds a competitor's pages: sitemaps, feeds, public product feeds and links on pages that were read.
 *
 * Only documents the site publishes for everyone, only when robots.txt allows it.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Competitors;

use SEO_Suite\Crawl\Fetcher;
use SEO_Suite\Crawl\Page_Parser;

defined( 'ABSPATH' ) || exit;

final class Discovery {

	const MAX_SITEMAPS = 60;
	const SKIP         = '#\.(?:jpe?g|png|gif|webp|avif|svg|ico|css|js|mjs|json|xml|gz|zip|rar|pdf|docx?|xlsx?|pptx?|mp[34]|webm|mov|avi|woff2?|ttf|eot|txt|csv)$|/(?:wp-admin|wp-json|wp-login|xmlrpc|cart|checkout|my-account|account|login|register|wishlist|compare|feed|trackback|embed)(?:/|$|\.)|/page/\d+/?$|/cdn-cgi/#i';
	const SKIP_QUERY   = '/(?:^|&)(?:add-to-cart|orderby|filter|s|q|search|replytocom|share|sort|variant|min_price|max_price|page|paged|limit|view)(?:_|=|\[|$)/i';

	/** @var array<int,array> Known addresses of the competitor in work: hash => row. */
	private static $known = array();

	private static $known_for = 0;

	/** Addresses left out because of the page cap. */
	private static $cut = 0;

	/** Begin a discovery run. */
	public static function start( array $comp ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . Store::t( 'comp_jobs' ) . '` WHERE comp_id = %d AND kind NOT IN (\'sitemap\',\'feed\')', $comp['id'] ) ); // phpcs:ignore WordPress.DB
		$wpdb->update( Store::t( 'comp_jobs' ), array( 'status' => 'idle', 'tries' => 0 ), array( 'comp_id' => $comp['id'] ) ); // phpcs:ignore WordPress.DB
		self::job( $comp['id'], 'home', $comp['home'] );
		Store::info( $comp['id'], array( 'run' => Store::now(), 'run_new' => 0, 'run_errors' => 0, 'cut' => 0 ) );
	}

	/** Add a document to fetch in this run. */
	public static function job( $comp_id, $kind, $url ) {
		global $wpdb;
		$t    = Store::t( 'comp_jobs' );
		$hash = md5( $kind . '|' . $url );
		$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE comp_id = %d AND hash = %s", $comp_id, $hash ) ); // phpcs:ignore WordPress.DB
		$data = array( 'status' => 'open', 'run_at' => Store::now(), 'note' => '' );
		if ( $id ) {
			$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = 'open', run_at = %s, note = '' WHERE id = %d AND status = 'idle'", $data['run_at'], $id ) ); // phpcs:ignore WordPress.DB
			return;
		}
		$wpdb->insert( $t, $data + array( 'comp_id' => $comp_id, 'kind' => $kind, 'url' => $url, 'hash' => $hash ) ); // phpcs:ignore WordPress.DB
	}

	public static function next_job( $comp_id ) {
		global $wpdb;
		$t = Store::t( 'comp_jobs' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE comp_id = %d AND status = 'open' AND run_at <= %s ORDER BY id ASC LIMIT 1", $comp_id, Store::now() ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public static function open_jobs( $comp_id ) {
		global $wpdb;
		$t = Store::t( 'comp_jobs' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE comp_id = %d AND status = 'open'", $comp_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Fetch one discovery document.
	 *
	 * @return array|\WP_Error The fetch result, for crawl health.
	 */
	public static function work( array $comp, array $job ) {
		global $wpdb;
		$t     = Store::t( 'comp_jobs' );
		$begin = microtime( true );
		$res   = Fetcher::get(
			$job['url'],
			array(
				'site'     => $comp['home'],
				'gap'      => Crawler::gap(),
				'wait'     => Crawler::wait(),
				'etag'     => $job['etag'],
				'modified' => $job['modified'],
				'accept'   => 'home' === $job['kind'] ? 'text/html' : '*/*',
				'max'      => 'home' === $job['kind'] ? Fetcher::MAX_BYTES : 2 * Fetcher::MAX_BYTES,
			)
		);
		if ( is_wp_error( $res ) ) {
			if ( 'seo_suite_fetch_wait' === $res->get_error_code() ) {
				return $res;
			}
			Store::log( $comp['id'], $job['kind'], $job['url'], 0, ( microtime( true ) - $begin ) * 1000, 0, $res->get_error_message() );
			self::failed( $comp, $job, $res->get_error_message(), in_array( $res->get_error_code(), array( 'seo_suite_fetch_robots', 'seo_suite_fetch_offsite', 'seo_suite_fetch_private', 'seo_suite_fetch_url' ), true ) );
			return $res;
		}
		Store::log( $comp['id'], $job['kind'], $job['url'], $res['status'], ( microtime( true ) - $begin ) * 1000, $res['bytes'], $res['truncated'] ? 'truncated' : '' );
		if ( 304 === $res['status'] && 'home' !== $job['kind'] ) {
			$u = Store::t( 'comp_urls' );
			$wpdb->query( $wpdb->prepare( "UPDATE `{$u}` SET seen_at = %s WHERE comp_id = %d AND src = %s", Store::now(), $comp['id'], $job['hash'] ) ); // phpcs:ignore WordPress.DB
			foreach ( (array) ( isset( $comp['info']['children'][ $job['hash'] ] ) ? $comp['info']['children'][ $job['hash'] ] : array() ) as $child ) {
				self::job( $comp['id'], 'sitemap', $child );
			}
			self::done( $job, $res, 'unchanged' );
			return $res;
		}
		if ( 200 !== $res['status'] ) {
			$gone = in_array( $res['status'], array( 401, 404, 410 ), true );
			self::failed( $comp, $job, 'HTTP ' . $res['status'], $gone || in_array( $res['status'], array( 403, 429 ), true ), ! $gone );
			return $res;
		}
		switch ( $job['kind'] ) {
			case 'home':
				$note = self::home( $comp, $res );
				break;
			case 'sitemap':
				$note = self::sitemap( $comp, $job, $res );
				break;
			case 'feed':
				$note = self::feed( $comp, $job, $res );
				break;
			default:
				$note = self::shop( $comp, $job, $res );
		}
		self::done( $job, $res, $note );
		if ( 'confirm' === $note && 'confirm' !== $job['note'] ) {
			// Changed prices are read a second time.
			$wpdb->update( $t, array( 'status' => 'open', 'run_at' => Store::now( 1200 ), 'etag' => '', 'modified' => '' ), array( 'id' => $job['id'] ) ); // phpcs:ignore WordPress.DB
		}
		return $res;
	}

	private static function done( array $job, array $res, $note ) {
		global $wpdb;
		$wpdb->update( Store::t( 'comp_jobs' ), array( 'status' => 'done', 'tries' => 0, 'etag' => $res['etag'], 'modified' => $res['modified'], 'note' => mb_substr( (string) $note, 0, 190 ) ), array( 'id' => $job['id'] ) ); // phpcs:ignore WordPress.DB
	}

	private static function failed( array $comp, array $job, $why, $final, $counts = true ) {
		global $wpdb;
		$tries = (int) $job['tries'] + 1;
		$stop  = $final || $tries >= 3;
		$wpdb->update( // phpcs:ignore WordPress.DB
			Store::t( 'comp_jobs' ),
			array( 'status' => $stop ? 'failed' : 'open', 'tries' => $tries, 'run_at' => Store::now( 900 * $tries ), 'etag' => '', 'modified' => '', 'note' => mb_substr( $why, 0, 190 ) ),
			array( 'id' => $job['id'] )
		);
		if ( $stop && $counts && 'sitemap' === $job['kind'] ) {
			$c = Store::get( $comp['id'] );
			Store::info( $comp['id'], array( 'run_errors' => ( isset( $c['info']['run_errors'] ) ? (int) $c['info']['run_errors'] : 0 ) + 1 ) );
		}
		if ( $stop && 'home' === $job['kind'] ) {
			self::seed( $comp ); // The home page may be closed while sitemaps are open.
		}
	}

	/* Documents -------------------------------------------------------------- */

	private static function seed( array $comp ) {
		$rules = Fetcher::robots( $comp['home'] );
		$maps  = array();
		if ( ! is_wp_error( $rules ) ) {
			foreach ( $rules['sitemaps'] as $s ) {
				$s = Page_Parser::absolute( $s, $comp['home'] );
				if ( '' !== $s && Page_Parser::same_site( $s, $comp['home'] ) ) {
					$maps[] = $s;
				}
			}
		}
		if ( ! $maps ) {
			foreach ( array( 'sitemap_index.xml', 'sitemap.xml', 'wp-sitemap.xml' ) as $f ) {
				$maps[] = $comp['home'] . $f;
			}
		}
		foreach ( array_slice( $maps, 0, 20 ) as $m ) {
			self::job( $comp['id'], 'sitemap', $m );
		}
	}

	private static function home( array $comp, array $res ) {
		self::seed( $comp );
		self::add( $comp, $comp['home'], array( 'source' => 'home', 'kind' => 'home' ) );
		$n = 0;
		if ( preg_match_all( '#<link\b[^>]*type=["\']application/(?:rss|atom)\+xml["\'][^>]*>#i', $res['body'], $m ) ) {
			foreach ( $m[0] as $tag ) {
				if ( preg_match( '/href=["\']([^"\']+)/i', $tag, $h ) && false === stripos( $h[1], 'comments' ) && $n < 2 ) {
					$f = Page_Parser::absolute( html_entity_decode( $h[1], ENT_QUOTES, 'UTF-8' ), $res['url'] );
					if ( '' !== $f && Page_Parser::same_site( $f, $comp['home'] ) ) {
						self::job( $comp['id'], 'feed', $f );
						++$n;
					}
				}
			}
		}
		$shop = '';
		if ( preg_match( '#/plugins/woocommerce/|class="[^"]*\bwoocommerce(?:-page|-js|\b)#i', $res['body'] ) ) {
			$shop = 'woo';
			self::job( $comp['id'], 'woo', $comp['home'] . 'wp-json/wc/store/v1/products?per_page=50&page=1' );
		} elseif ( preg_match( '#cdn\.shopify\.com|Shopify\.theme#', $res['body'] ) ) {
			$shop = 'shopify';
			self::job( $comp['id'], 'shopify', $comp['home'] . 'products.json?limit=100&page=1' );
		}
		foreach ( Page_Parser::parse( $res['body'], $res['url'] )['links'] as $l ) {
			if ( $l['internal'] && ! $l['nofollow'] ) {
				self::add( $comp, $l['url'], array( 'source' => 'link' ) );
			}
		}
		Store::info( $comp['id'], array( 'shop' => $shop ) );
		return $shop;
	}

	/** XML without entities or a document type; gzip only up to a fixed size. */
	public static function xml( $body ) {
		if ( "\x1f\x8b" === substr( $body, 0, 2 ) ) {
			$body = function_exists( 'gzdecode' ) ? @gzdecode( $body, 31457280 ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		if ( ! is_string( $body ) || '' === $body || false !== stripos( $body, '<!DOCTYPE' ) || false !== stripos( $body, '<!ENTITY' ) || ! class_exists( 'XMLReader' ) ) {
			return null;
		}
		$r    = new \XMLReader();
		$prev = libxml_use_internal_errors( true );
		$ok   = $r->XML( ltrim( $body, "\xEF\xBB\xBF \r\n\t" ), null, LIBXML_NONET | LIBXML_COMPACT );
		libxml_use_internal_errors( $prev );
		return $ok ? $r : null;
	}

	/** Entries of an XML list: for each $element the text of some children. */
	private static function entries( $body, array $elements, array $fields, $max ) {
		$r   = self::xml( $body );
		$out = array();
		if ( ! $r ) {
			return $out;
		}
		$prev = libxml_use_internal_errors( true );
		$cur  = null;
		$in   = '';
		while ( @$r->read() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$name = strtolower( $r->localName );
			if ( \XMLReader::ELEMENT === $r->nodeType ) {
				if ( in_array( $name, $elements, true ) && null === $cur ) {
					$cur = array( '_' => $name );
				} elseif ( null !== $cur && in_array( $name, $fields, true ) && $r->depth > 0 && ! isset( $cur[ $name ] ) ) {
					if ( 'link' === $name && $r->getAttribute( 'href' ) ) {
						$rel = (string) $r->getAttribute( 'rel' );
						if ( '' === $rel || 'alternate' === $rel ) {
							$cur['link'] = $r->getAttribute( 'href' );
						}
					} elseif ( ! $r->isEmptyElement && ( 'loc' !== $name || '' === $r->prefix || 'image' !== $r->prefix && 'video' !== $r->prefix ) ) {
						$in = $name;
					}
				}
			} elseif ( '' !== $in && ( \XMLReader::TEXT === $r->nodeType || \XMLReader::CDATA === $r->nodeType ) ) {
				$cur[ $in ] = ( isset( $cur[ $in ] ) ? $cur[ $in ] : '' ) . $r->value;
			} elseif ( \XMLReader::END_ELEMENT === $r->nodeType ) {
				if ( $name === $in ) {
					$in = '';
				} elseif ( null !== $cur && $name === $cur['_'] ) {
					$out[] = $cur;
					$cur   = null;
					if ( count( $out ) >= $max ) {
						break;
					}
				}
			}
		}
		$r->close();
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return $out;
	}

	private static function sitemap( array $comp, array $job, array $res ) {
		global $wpdb;
		$rows = self::entries( $res['body'], array( 'url', 'sitemap' ), array( 'loc', 'lastmod' ), 60000 );
		if ( ! $rows && preg_match( '#^\s*https?://#', $res['body'] ) ) {
			foreach ( array_slice( preg_split( '/\s+/', trim( $res['body'] ) ), 0, 60000 ) as $u ) {
				$rows[] = array( '_' => 'url', 'loc' => $u );
			}
		}
		if ( ! $rows ) {
			return 'no entries';
		}
		$children = array();
		$n        = 0;
		$with     = 0;
		$dates    = array();
		$jobs     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . Store::t( 'comp_jobs' ) . '` WHERE comp_id = %d AND kind = \'sitemap\'', $comp['id'] ) ); // phpcs:ignore WordPress.DB
		$kind     = self::kind_hint( $job['url'] );
		foreach ( $rows as $r ) {
			$loc = isset( $r['loc'] ) ? trim( html_entity_decode( $r['loc'], ENT_QUOTES, 'UTF-8' ) ) : '';
			if ( '' === $loc || ! Page_Parser::same_site( $loc, $comp['home'] ) ) {
				continue;
			}
			if ( 'sitemap' === $r['_'] ) {
				if ( $jobs + count( $children ) < self::MAX_SITEMAPS ) {
					$children[] = $loc;
				}
				continue;
			}
			++$n;
			$lm = isset( $r['lastmod'] ) ? trim( $r['lastmod'] ) : '';
			if ( '' !== $lm ) {
				++$with;
				$dates[ $lm ] = true;
			}
			self::add( $comp, $loc, array( 'source' => 'sitemap', 'kind' => $kind, 'lastmod' => $lm, 'src' => $job['hash'] ) );
		}
		foreach ( $children as $c ) {
			self::job( $comp['id'], 'sitemap', $c );
		}
		$c    = Store::get( $comp['id'] );
		$set  = array();
		$list = isset( $c['info']['children'] ) ? $c['info']['children'] : array();
		if ( $children ) {
			$list[ $job['hash'] ] = array_slice( $children, 0, self::MAX_SITEMAPS );
			$set['children']      = $list;
		}
		if ( self::$cut ) {
			$set['cut'] = ( isset( $c['info']['cut'] ) ? (int) $c['info']['cut'] : 0 ) + self::$cut;
			self::$cut  = 0;
		}
		if ( $n ) {
			$maps                  = isset( $c['info']['maps'] ) ? $c['info']['maps'] : array();
			$maps[ $job['hash'] ] = array( $n, $with, count( $dates ) );
			$set['maps']           = array_slice( $maps, -100, null, true );
		}
		if ( $set ) {
			Store::info( $comp['id'], $set );
		}
		return $children ? count( $children ) . ' sitemaps' : $n . ' addresses';
	}

	private static function feed( array $comp, array $job, array $res ) {
		$n = 0;
		foreach ( self::entries( $res['body'], array( 'item', 'entry' ), array( 'link', 'pubdate', 'published', 'updated' ), 200 ) as $r ) {
			if ( ! empty( $r['link'] ) ) {
				$date = isset( $r['published'] ) ? $r['published'] : ( isset( $r['pubdate'] ) ? $r['pubdate'] : '' );
				$ts   = '' !== $date ? strtotime( $date ) : false;
				self::add( $comp, trim( $r['link'] ), array( 'source' => 'feed', 'kind' => 'post', 'published' => $ts ? gmdate( 'Y-m-d', $ts ) : '' ) );
				++$n;
			}
		}
		return $n . ' entries';
	}

	/** Public product lists of WooCommerce and Shopify. */
	private static function shop( array $comp, array $job, array $res ) {
		$d    = json_decode( $res['body'], true );
		$list = 'shopify' === $job['kind'] ? ( isset( $d['products'] ) ? $d['products'] : null ) : $d;
		if ( ! is_array( $list ) || ( $list && ! isset( $list[0] ) ) ) {
			return 'no product list';
		}
		$n       = 0;
		$pending = 0;
		foreach ( $list as $p ) {
			$row = is_array( $p ) ? ( 'shopify' === $job['kind'] ? self::shopify( $comp, $p ) : self::woo( $p ) ) : null;
			if ( ! $row || '' === $row['url'] || ! Page_Parser::same_site( $row['url'], $comp['home'] ) ) {
				continue;
			}
			++$n;
			$u = self::add( $comp, $row['url'], array( 'source' => 'shop', 'kind' => 'product', 'published' => $row['published'] ) );
			if ( $u && 'outside' !== $u['state'] ) {
				$pending += 'pending' === Products::observe( $comp, $u, $row['product'] ) ? 1 : 0;
			}
		}
		$per = 'shopify' === $job['kind'] ? 100 : 50;
		if ( count( $list ) >= $per && preg_match( '/page=(\d+)/', $job['url'], $m ) && (int) $m[1] < 40 && Store::count_urls( $comp['id'] ) < $comp['page_cap'] ) {
			self::job( $comp['id'], $job['kind'], preg_replace( '/page=\d+$/', 'page=' . ( (int) $m[1] + 1 ), $job['url'] ) );
		}
		return $pending ? 'confirm' : $n . ' products';
	}

	private static function woo( array $p ) {
		$pr   = isset( $p['prices'] ) && is_array( $p['prices'] ) ? $p['prices'] : array();
		$unit = isset( $pr['currency_minor_unit'] ) ? (int) $pr['currency_minor_unit'] : 2;
		$val  = static function ( $k ) use ( $pr, $unit ) {
			return isset( $pr[ $k ] ) && is_numeric( $pr[ $k ] ) && (float) $pr[ $k ] > 0 ? (string) round( (float) $pr[ $k ] / pow( 10, $unit ), 4 ) : '';
		};
		$cat  = isset( $p['categories'][0]['name'] ) ? $p['categories'][0]['name'] : '';
		$max  = isset( $pr['price_range']['max_amount'] ) && is_numeric( $pr['price_range']['max_amount'] ) ? (string) round( (float) $pr['price_range']['max_amount'] / pow( 10, $unit ), 4 ) : '';
		return array(
			'url'       => isset( $p['permalink'] ) && is_string( $p['permalink'] ) ? $p['permalink'] : '',
			'published' => '',
			'product'   => array(
				'name'      => isset( $p['name'] ) ? wp_strip_all_tags( html_entity_decode( (string) $p['name'], ENT_QUOTES, 'UTF-8' ) ) : '',
				'sku'       => isset( $p['sku'] ) && is_scalar( $p['sku'] ) ? (string) $p['sku'] : '',
				'price'     => $val( 'price' ),
				'price_max' => $max,
				'regular'   => $val( 'regular_price' ),
				'currency'  => isset( $pr['currency_code'] ) ? (string) $pr['currency_code'] : '',
				'stock'     => isset( $p['is_in_stock'] ) ? ( $p['is_in_stock'] ? 'in' : 'out' ) : '',
				'category'  => wp_strip_all_tags( (string) $cat ),
				'source'    => 'feed',
			),
		);
	}

	private static function shopify( array $comp, array $p ) {
		if ( empty( $p['handle'] ) || empty( $p['variants'] ) || ! is_array( $p['variants'] ) ) {
			return null;
		}
		$prices = array();
		$reg    = array();
		$stock  = '';
		foreach ( $p['variants'] as $v ) {
			if ( isset( $v['price'] ) && is_numeric( $v['price'] ) ) {
				$prices[] = (float) $v['price'];
			}
			if ( ! empty( $v['compare_at_price'] ) && is_numeric( $v['compare_at_price'] ) ) {
				$reg[] = (float) $v['compare_at_price'];
			}
			if ( isset( $v['available'] ) ) {
				$stock = $v['available'] ? 'in' : ( 'in' === $stock ? 'in' : 'out' );
			}
		}
		return array(
			'url'       => $comp['home'] . 'products/' . rawurlencode( $p['handle'] ),
			'published' => isset( $p['published_at'] ) ? substr( (string) $p['published_at'], 0, 10 ) : '',
			'product'   => array(
				'name'      => isset( $p['title'] ) ? wp_strip_all_tags( (string) $p['title'] ) : '',
				'brand'     => isset( $p['vendor'] ) ? (string) $p['vendor'] : '',
				'sku'       => 1 === count( $p['variants'] ) && ! empty( $p['variants'][0]['sku'] ) ? (string) $p['variants'][0]['sku'] : '',
				'price'     => $prices ? (string) min( $prices ) : '',
				'price_max' => $prices && max( $prices ) > min( $prices ) ? (string) max( $prices ) : '',
				'regular'   => $reg ? (string) max( $reg ) : '',
				'stock'     => $stock,
				'category'  => isset( $p['product_type'] ) ? (string) $p['product_type'] : '',
				'source'    => 'feed',
			),
		);
	}

	/* Addresses -------------------------------------------------------------- */

	public static function kind_hint( $url ) {
		$u = strtolower( $url );
		if ( preg_match( '#product[_-]?cat|categor|collection|taxonom|brand|product[_-]?tag|(?:^|[/_-])tag#', $u ) ) {
			return 'category';
		}
		if ( preg_match( '#/(?:products?|shop|item|p|dp|prod)/[^/?]+|product#', $u ) ) {
			return 'product';
		}
		if ( preg_match( '#/(?:blog|news|articles?|posts?|stories|guides?|20\d\d)/|post-sitemap|posts-post|blog#', $u ) ) {
			return 'post';
		}
		return 'page';
	}

	/** Forget the cached list of addresses (tests, next competitor). */
	public static function reset() {
		self::$known     = array();
		self::$known_for = 0;
	}

	private static function known( $comp_id ) {
		global $wpdb;
		if ( self::$known_for !== (int) $comp_id ) {
			self::$known     = array();
			self::$known_for = (int) $comp_id;
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, url_hash, state, lastmod, kind, source FROM `' . Store::t( 'comp_urls' ) . '` WHERE comp_id = %d', $comp_id ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
				self::$known[ $r['url_hash'] ] = $r;
			}
		}
	}

	/**
	 * Remember an address.
	 *
	 * @return array|null The stored row (short form), or null when it is not followed.
	 */
	public static function add( array $comp, $url, array $o ) {
		global $wpdb;
		$url = Page_Parser::normalise( $url );
		if ( '' === $url || strlen( $url ) > 1000 || ! Page_Parser::same_site( $url, $comp['home'] ) ) {
			return null;
		}
		$p = wp_parse_url( $url );
		if ( preg_match( self::SKIP, isset( $p['path'] ) ? $p['path'] : '/' ) || ( isset( $p['query'] ) && preg_match( self::SKIP_QUERY, $p['query'] ) ) || ! Store::in_sections( $comp, $url ) ) {
			return null;
		}
		self::known( $comp['id'] );
		$hash = md5( $url );
		$now  = Store::now();
		$lm   = isset( $o['lastmod'] ) ? mb_substr( (string) $o['lastmod'], 0, 32 ) : '';
		if ( isset( self::$known[ $hash ] ) ) {
			$k   = self::$known[ $hash ];
			$set = array( 'seen_at' => $now );
			if ( in_array( $o['source'], array( 'sitemap', 'shop' ), true ) ) {
				if ( 'sitemap' === $o['source'] ) {
					$set['source'] = 'sitemap';
				}
				if ( isset( $o['src'] ) ) {
					$set['src'] = $o['src'];
				}
				if ( 'unlisted' === $k['state'] ) {
					$set['state'] = 'live';
				}
				if ( '' !== $lm && $lm !== $k['lastmod'] ) {
					$set['lastmod'] = $lm;
					if ( '' !== $k['lastmod'] && in_array( $k['state'], array( 'live', 'unlisted' ), true ) ) {
						$set['next_check'] = $now;
						$set['flags']      = 2; // Looked at because lastmod moved; baseline flag no longer matters.
					}
				}
				$wpdb->update( Store::t( 'comp_urls' ), $set, array( 'id' => $k['id'] ) ); // phpcs:ignore WordPress.DB
				self::$known[ $hash ] = array_merge( $k, array_intersect_key( $set, $k ) );
			}
			return self::$known[ $hash ] + array( 'url' => $url );
		}
		if ( count( self::$known ) >= $comp['page_cap'] ) {
			++self::$cut;
			return null;
		}
		$kind = ! empty( $o['kind'] ) && 'page' !== $o['kind'] ? $o['kind'] : ( '/' === ( isset( $p['path'] ) ? $p['path'] : '/' ) && empty( $p['query'] ) ? 'home' : self::kind_hint( isset( $p['path'] ) ? $p['path'] : '/' ) );
		$row  = array(
			'comp_id'    => $comp['id'],
			'url'        => $url,
			'url_hash'   => $hash,
			'kind'       => $kind,
			'state'      => 'new',
			'source'     => $o['source'],
			'src'        => isset( $o['src'] ) ? $o['src'] : '',
			'lastmod'    => '' !== $lm ? $lm : ( isset( $o['published'] ) ? $o['published'] : '' ),
			'flags'      => empty( $comp['baseline_at'] ) ? 1 : 0,
			'first_seen' => $now,
			'seen_at'    => $now,
			'next_check' => $now,
		);
		if ( ! $wpdb->insert( Store::t( 'comp_urls' ), $row ) ) { // phpcs:ignore WordPress.DB
			return null;
		}
		$row['id']            = (int) $wpdb->insert_id;
		self::$known[ $hash ] = array_intersect_key( $row, array_flip( array( 'id', 'url_hash', 'state', 'lastmod', 'kind', 'source' ) ) );
		return $row;
	}

	/* End of a run ------------------------------------------------------------ */

	/** How far this site's lastmod can be relied on: good|poor|none. */
	public static function lastmod_score( array $info ) {
		$n = 0;
		$w = 0;
		$d = 0;
		foreach ( isset( $info['maps'] ) ? $info['maps'] : array() as $m ) {
			$n += $m[0];
			$w += $m[1];
			$d += $m[2];
		}
		if ( ! $w ) {
			return 'none';
		}
		$hit  = isset( $info['lm_hit'] ) ? (int) $info['lm_hit'] : 0;
		$miss = isset( $info['lm_miss'] ) ? (int) $info['lm_miss'] : 0;
		if ( $w < 0.8 * $n || ( $w > 4 && $d < 0.2 * $w ) || ( $hit + $miss >= 5 && $hit < 0.5 * ( $hit + $miss ) ) ) {
			return 'poor';
		}
		return 'good';
	}

	public static function finish( array $comp ) {
		global $wpdb;
		$u     = Store::t( 'comp_urls' );
		$info  = $comp['info'];
		$since = isset( $info['run'] ) ? $info['run'] : '';
		$t     = Store::t( 'comp_jobs' );
		$maps  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE comp_id = %d AND kind = 'sitemap' AND status = 'done'", $comp['id'] ) ); // phpcs:ignore WordPress.DB
		if ( '' !== $since && $maps && empty( $info['run_errors'] ) && ! empty( $info['maps'] ) ) {
			// A missing sitemap entry is a hint, not proof: the page is looked at next.
			$wpdb->query( $wpdb->prepare( "UPDATE `{$u}` SET state = 'unlisted', next_check = %s WHERE comp_id = %d AND source = 'sitemap' AND state = 'live' AND seen_at < %s", Store::now(), $comp['id'], $since ) ); // phpcs:ignore WordPress.DB
		}
		$every = Store::EVERY[ isset( Store::EVERY[ $comp['frequency'] ] ) ? $comp['frequency'] : 'weekly' ];
		Store::update( $comp['id'], array( 'last_run' => Store::now(), 'next_run' => Store::now( $every * HOUR_IN_SECONDS ) ) );
		Store::info( $comp['id'], array( 'run' => null, 'lastmod' => self::lastmod_score( $info ), 'sitemaps' => $maps ) );
		self::reset();
	}
}
