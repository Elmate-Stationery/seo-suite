<?php
/**
 * XML sitemaps: /sitemap_index.xml, /{type}-sitemap{n}.xml and the XSL stylesheet.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Technical;

use SEO_Suite\Database;
use SEO_Suite\Expiring_Store;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Sitemaps {

	const VAR_TYPE = 'seo_sitemap';
	const VAR_PAGE = 'seo_sitemap_page';
	const VAR_XSL  = 'seo_sitemap_xsl';

	public function register() {
		add_action( 'init', array( $this, 'rewrites' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'serve' ), 0 );
		add_action( 'seo_suite_content_changed', array( __CLASS__, 'invalidate' ) );
		add_action( 'seo_suite_options_updated', array( __CLASS__, 'invalidate' ) );
		if ( Options::enabled( 'enable_xml_sitemap' ) ) {
			add_filter( 'wp_sitemaps_enabled', '__return_false' );
		}
	}

	public function rewrites() {
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?' . self::VAR_TYPE . '=index', 'top' );
		add_rewrite_rule( '^wp-sitemap\.xml$', 'index.php?' . self::VAR_TYPE . '=legacy', 'top' );
		add_rewrite_rule( '^([^/]+?)-sitemap([0-9]+)?\.xml$', 'index.php?' . self::VAR_TYPE . '=$matches[1]&' . self::VAR_PAGE . '=$matches[2]', 'top' );
		add_rewrite_rule( '^seo-sitemap\.xsl$', 'index.php?' . self::VAR_XSL . '=1', 'top' );
	}

	public function query_vars( $vars ) {
		$vars[] = self::VAR_TYPE;
		$vars[] = self::VAR_PAGE;
		$vars[] = self::VAR_XSL;
		return $vars;
	}

	public static function invalidate() {
		Expiring_Store::delete_prefix( 'sitemap:' );
	}

	/* Serving -------------------------------------------------------------- */

	public function serve() {
		if ( get_query_var( self::VAR_XSL ) ) {
			$this->send( $this->xsl(), 'text/xsl' );
		}
		$type = get_query_var( self::VAR_TYPE );
		if ( '' === (string) $type ) {
			return;
		}
		if ( ! Options::enabled( 'enable_xml_sitemap' ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		if ( 'legacy' === $type ) {
			wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301 );
			exit;
		}

		$page = max( 1, (int) get_query_var( self::VAR_PAGE ) );
		$key  = 'sitemap:' . $type . ':' . $page;
		$xml  = Expiring_Store::get( $key );
		if ( null === $xml ) {
			$xml = 'index' === $type ? $this->build_index() : $this->build_type( $type, $page );
			if ( null === $xml ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				nocache_headers();
				return;
			}
			Expiring_Store::set( $key, $xml, DAY_IN_SECONDS );
		}
		$this->send( $xml, 'application/xml' );
	}

	private function send( $body, $mime ) {
		status_header( 200 );
		header( 'Content-Type: ' . $mime . '; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		header( 'Cache-Control: public, max-age=3600' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/* Providers ------------------------------------------------------------ */

	private function per_page() {
		return max( 50, (int) Options::get( 'sitemaps', 'max_entries', 1000 ) );
	}

	/** Post types that belong in the sitemap (setting "Include in the XML sitemap"). */
	private function post_types() {
		return array_values(
			array_filter(
				Options::post_types(),
				static function ( $pt ) {
					return (bool) Options::post_type( $pt )['include_in_sitemap'];
				}
			)
		);
	}

	/** Taxonomies that belong in the sitemap. */
	private function taxonomies() {
		return array_values(
			array_filter(
				Options::taxonomies(),
				static function ( $tax ) {
					return (bool) Options::taxonomy( $tax )['include_in_sitemap'];
				}
			)
		);
	}

	/** Integer IDs from a comma-separated setting. */
	private function excluded_ids( $key ) {
		return array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) Options::get( 'sitemaps', $key, '' ) ) ) ) ) );
	}

	private function post_where( $post_type ) {
		global $wpdb;
		$setting_noindex = Options::post_type( $post_type )['noindex'];
		$sql = $wpdb->prepare( "p.post_type = %s AND p.post_status = 'publish' AND p.post_password = ''", $post_type );
		$exclude = "p.ID NOT IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_seo_noindex' AND meta_value = '1')";
		$sql    .= " AND p.ID NOT IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_seo_sitemap_exclude' AND meta_value = '1')";
		$ids     = array_merge( $this->excluded_ids( 'exclude_post_ids' ), $this->off_canonical_posts( $post_type ), array_map( 'absint', (array) apply_filters( 'seo_suite_sitemap_excluded_posts', array(), $post_type ) ) );
		if ( $ids ) {
			$sql .= ' AND p.ID NOT IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')';
		}
		if ( $setting_noindex ) {
			$sql .= " AND p.ID IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_seo_noindex' AND meta_value = '2')";
		} else {
			$sql .= ' AND ' . $exclude;
		}
		return $sql;
	}

	private $off = array();

	/** Pages that name another address as the original do not belong in the sitemap. */
	private function off_canonical_posts( $post_type ) {
		global $wpdb;
		if ( isset( $this->off[ $post_type ] ) ) {
			return $this->off[ $post_type ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, m.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_seo_canonical' WHERE p.post_type = %s AND p.post_status = 'publish' AND m.meta_value <> ''", $post_type ) );
		$out  = array();
		foreach ( $rows as $r ) {
			if ( ! self::same_address( $r->meta_value, get_permalink( (int) $r->ID ) ) ) {
				$out[] = (int) $r->ID;
			}
		}
		$this->off[ $post_type ] = $out;
		return $out;
	}

	private function off_canonical_terms( $taxonomy ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id, m.meta_value FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->termmeta} m ON m.term_id = tt.term_id AND m.meta_key = '_seo_canonical' WHERE tt.taxonomy = %s AND m.meta_value <> ''", $taxonomy ) );
		$out  = array();
		foreach ( $rows as $r ) {
			$link = get_term_link( (int) $r->term_id, $taxonomy );
			if ( ! is_wp_error( $link ) && ! self::same_address( $r->meta_value, $link ) ) {
				$out[] = (int) $r->term_id;
			}
		}
		return $out;
	}

	private static function same_address( $a, $b ) {
		$a = '' !== $a && '/' === $a[0] && 0 !== strpos( $a, '//' ) ? home_url( $a ) : $a;
		return untrailingslashit( set_url_scheme( $a, 'https' ) ) === untrailingslashit( set_url_scheme( (string) $b, 'https' ) );
	}

	private function post_count( $post_type ) {
		global $wpdb;
		$where = $this->post_where( $post_type );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$where}" );
	}

	private function post_lastmod( $post_type ) {
		global $wpdb;
		$where = $this->post_where( $post_type );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_var( "SELECT MAX(COALESCE(lm.meta_value, p.post_modified_gmt)) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} lm ON lm.post_id = p.ID AND lm.meta_key = '_seo_lastmod' WHERE {$where}" );
	}

	/** A term's own choice wins over the setting of its taxonomy, as in the robots tag. */
	private function term_meta_query( $taxonomy ) {
		return array(
			'relation' => 'AND',
			self::index_meta_query( Options::taxonomy( $taxonomy )['noindex'] ),
			array(
				'relation' => 'OR',
				array( 'key' => '_seo_sitemap_exclude', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_seo_sitemap_exclude', 'value' => '1', 'compare' => '!=' ),
			),
		);
	}

	private function taxonomy_terms( $taxonomy, $offset, $number ) {
		return get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => $number,
				'offset'     => $offset,
				'orderby'    => 'term_id',
				'exclude'    => array_merge( $this->excluded_ids( 'exclude_term_ids' ), $this->off_canonical_terms( $taxonomy ) ),
				'meta_query' => $this->term_meta_query( $taxonomy ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	private function taxonomy_count( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'fields'     => 'count',
				'exclude'    => array_merge( $this->excluded_ids( 'exclude_term_ids' ), $this->off_canonical_terms( $taxonomy ) ),
				'meta_query' => $this->term_meta_query( $taxonomy ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return is_wp_error( $terms ) ? 0 : (int) $terms;
	}

	/** When each term's listing last really changed: its own text or a page in it (sub-terms included). */
	private function term_lastmods( $taxonomy ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tt.parent, MAX(COALESCE(lm.meta_value, p.post_modified_gmt)) AS m, MAX(tm.meta_value) AS own
				FROM {$wpdb->term_taxonomy} tt
				LEFT JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
				LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_status = 'publish'
				LEFT JOIN {$wpdb->postmeta} lm ON lm.post_id = p.ID AND lm.meta_key = '_seo_lastmod'
				LEFT JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id AND tm.meta_key = '_seo_lastmod'
				WHERE tt.taxonomy = %s GROUP BY tt.term_id, tt.parent",
				$taxonomy
			)
		);
		// phpcs:enable
		$out    = array();
		$parent = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r->term_id ]    = max( (string) $r->m, (string) $r->own );
			$parent[ (int) $r->term_id ] = (int) $r->parent;
		}
		foreach ( $parent as $id => $up ) {
			for ( $i = 0; $up && $i < 10; $i++ ) {
				if ( isset( $out[ $up ] ) && $out[ $id ] > $out[ $up ] ) {
					$out[ $up ] = $out[ $id ];
				}
				$up = isset( $parent[ $up ] ) ? $parent[ $up ] : 0;
			}
		}
		return $out;
	}

	private function author_lastmod( $user_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_var( $wpdb->prepare( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_author = %d AND post_status = 'publish' AND post_type = 'post'", $user_id ) );
	}

	private static function index_meta_query( $setting_noindex ) {
		if ( $setting_noindex ) {
			return array( 'key' => '_seo_noindex', 'value' => '2' );
		}
		return array(
			'relation' => 'OR',
			array( 'key' => '_seo_noindex', 'compare' => 'NOT EXISTS' ),
			array( 'key' => '_seo_noindex', 'value' => '1', 'compare' => '!=' ),
		);
	}

	private function author_count() {
		$q = new \WP_User_Query( $this->author_query_args( array( 'number' => 1, 'count_total' => true ) ) );
		return (int) $q->get_total();
	}

	/** Authors allowed in the sitemap (excludes users who opted out of search results). */
	private function author_query_args( array $extra = array() ) {
		return array_merge(
			array(
				'has_published_posts' => true,
				'orderby'             => 'ID',
				'fields'              => array( 'ID' ),
				'meta_query'          => array( self::index_meta_query( Options::get( 'author_archives', 'noindex_author' ) ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			),
			$extra
		);
	}

	private function authors_enabled() {
		return Options::get( 'sitemaps', 'include_authors' ) && ! Options::get( 'author_archives', 'disable_author' );
	}

	/* Builders ------------------------------------------------------------- */

	private function build_index() {
		$per     = $this->per_page();
		$entries = array();

		foreach ( $this->post_types() as $pt ) {
			$count = $this->post_count( $pt );
			if ( 0 === $count && ! ( 'page' === $pt && 'posts' === get_option( 'show_on_front' ) ) ) {
				continue;
			}
			$pages   = max( 1, (int) ceil( $count / $per ) );
			$lastmod = $this->post_lastmod( $pt );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$entries[] = array( home_url( '/' . $pt . '-sitemap' . ( $i > 1 ? $i : '' ) . '.xml' ), $lastmod );
			}
		}

		foreach ( $this->taxonomies() as $tax ) {
			$count = $this->taxonomy_count( $tax );
			if ( ! $count ) {
				continue;
			}
			$pages = max( 1, (int) ceil( $count / $per ) );
			$mods  = $this->term_lastmods( $tax );
			$last  = $mods ? max( $mods ) : null;
			for ( $i = 1; $i <= $pages; $i++ ) {
				$entries[] = array( home_url( '/' . $tax . '-sitemap' . ( $i > 1 ? $i : '' ) . '.xml' ), $last ? $last : null );
			}
		}

		if ( $this->authors_enabled() ) {
			$pages = (int) ceil( $this->author_count() / $per );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$entries[] = array( home_url( '/author-sitemap' . ( $i > 1 ? $i : '' ) . '.xml' ), null );
			}
		}

		$entries = apply_filters( 'seo_suite_sitemap_index_entries', $entries );
		$out     = $this->xml_open( 'sitemapindex' );
		foreach ( $entries as $e ) {
			$out .= '<sitemap><loc>' . esc_url( $e[0] ) . '</loc>' . ( $e[1] ? '<lastmod>' . esc_html( gmdate( 'c', strtotime( $e[1] . ' UTC' ) ) ) . '</lastmod>' : '' ) . "</sitemap>\n";
		}
		return $out . '</sitemapindex>';
	}

	private function build_type( $type, $page ) {
		$per    = $this->per_page();
		$offset = ( $page - 1 ) * $per;
		$urls   = array();

		if ( in_array( $type, $this->post_types(), true ) ) {
			global $wpdb;
			$where   = $this->post_where( $type );
			$content = Options::get( 'sitemaps', 'include_images' ) ? ', p.post_content' : '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_modified_gmt{$content} FROM {$wpdb->posts} p WHERE {$where} ORDER BY p.ID ASC LIMIT %d OFFSET %d", $per, $offset ) );
			if ( 1 === $page ) {
				if ( 'page' === $type && 'posts' === get_option( 'show_on_front' ) ) {
					$urls[] = array( 'loc' => home_url( '/' ), 'lastmod' => $this->post_lastmod( 'post' ), 'images' => array() );
				}
				$obj = get_post_type_object( $type );
				$set = Options::post_type( $type );
				if ( $obj && $obj->has_archive && ! $set['noindex'] && ! $set['archive_noindex'] ) {
					$link = get_post_type_archive_link( $type );
					if ( $link ) {
						$urls[] = array( 'loc' => $link, 'lastmod' => $this->post_lastmod( $type ), 'images' => array() );
					}
				}
			}
			update_postmeta_cache( array_map( 'intval', wp_list_pluck( (array) $rows, 'ID' ) ) );
			$front = ( 'page' === get_option( 'show_on_front' ) ) ? (int) get_option( 'page_on_front' ) : 0;
			foreach ( (array) $rows as $row ) {
				$loc = (int) $row->ID === $front ? home_url( '/' ) : get_permalink( (int) $row->ID );
				if ( ! $loc ) {
					continue;
				}
				$urls[] = array(
					'loc'     => $loc,
					'lastmod' => (int) $row->ID === (int) get_option( 'page_for_posts' ) ? max( (string) $this->post_lastmod( 'post' ), (string) $row->post_modified_gmt ) : Change_Tracker::lastmod( (int) $row->ID, $row->post_modified_gmt ),
					'images'  => $content ? $this->post_images( (int) $row->ID, $row->post_content ) : array(),
				);
			}
		} elseif ( in_array( $type, $this->taxonomies(), true ) ) {
			$terms = $this->taxonomy_terms( $type, $offset, $per );
			$mods  = $this->term_lastmods( $type );
			foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$urls[] = array( 'loc' => $link, 'lastmod' => ! empty( $mods[ $term->term_id ] ) ? $mods[ $term->term_id ] : null, 'images' => array() );
				}
			}
		} elseif ( 'author' === $type && $this->authors_enabled() ) {
			$users = get_users( $this->author_query_args( array( 'number' => $per, 'offset' => $offset ) ) );
			foreach ( $users as $u ) {
				$urls[] = array( 'loc' => get_author_posts_url( (int) $u->ID ), 'lastmod' => $this->author_lastmod( (int) $u->ID ), 'images' => array() );
			}
		} else {
			return null;
		}

		$hidden = 'author' === $type ? Options::get( 'author_archives', 'noindex_author' ) : ( taxonomy_exists( $type ) && Options::taxonomy( $type )['noindex'] );
		if ( ! $urls && ( $page > 1 || $hidden ) ) {
			return null;
		}

		$urls = apply_filters( 'seo_suite_sitemap_urls', $urls, $type, $page );
		$out  = $this->xml_open( 'urlset' );
		foreach ( $urls as $u ) {
			$out .= '<url><loc>' . esc_url( $u['loc'] ) . '</loc>';
			if ( ! empty( $u['lastmod'] ) ) {
				$out .= '<lastmod>' . esc_html( gmdate( 'c', strtotime( $u['lastmod'] . ' UTC' ) ) ) . '</lastmod>';
			}
			foreach ( $u['images'] as $img ) {
				$out .= '<image:image><image:loc>' . esc_url( $img ) . '</image:loc></image:image>';
			}
			$out .= "</url>\n";
		}
		return $out . '</urlset>';
	}

	private function post_images( $post_id, $content ) {
		$images = array();
		$thumb  = get_the_post_thumbnail_url( $post_id, 'full' );
		if ( $thumb ) {
			$images[] = $thumb;
		}
		if ( $content && preg_match_all( '/<img\s[^>]*src=(["\'])(.*?)\1/i', $content, $m ) ) {
			$home = wp_parse_url( home_url(), PHP_URL_HOST );
			foreach ( $m[2] as $src ) {
				if ( 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ) {
					$src = home_url( $src );
				}
				if ( wp_parse_url( $src, PHP_URL_HOST ) === $home ) {
					$images[] = $src;
				}
			}
		}
		return array_slice( array_values( array_unique( $images ) ), 0, 100 );
	}

	private function xml_open( $root ) {
		$ns = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
		if ( 'urlset' === $root ) {
			$ns .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
		}
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<?xml-stylesheet type="text/xsl" href="' . esc_url( home_url( '/seo-sitemap.xsl' ) ) . '"?>' . "\n"
			. '<' . $root . ' ' . $ns . ">\n";
	}

	private function xsl() {
		$name = esc_html( get_bloginfo( 'name' ) );
		return '<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="2.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:sitemap="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html><head><title>XML Sitemap</title><meta name="viewport" content="width=device-width, initial-scale=1"/>
<style>body{font:14px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#1e293b;margin:0;background:#f6f6f6}main{max-width:960px;margin:32px auto;padding:0 16px}h1{font-size:22px;margin:0 0 4px}p{color:#475569;margin:0 0 20px}table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #e2e4e7;border-radius:8px;overflow:hidden}th,td{text-align:left;padding:9px 12px;border-bottom:1px solid #e2e4e7;word-break:break-all}th{font-size:12px;color:#475569}a{color:#a61e69}</style></head>
<body><main><h1>XML Sitemap</h1><p>' . $name . '</p>
<xsl:if test="sitemap:sitemapindex"><table><tr><th>Sitemap</th><th>Last modified</th></tr>
<xsl:for-each select="sitemap:sitemapindex/sitemap:sitemap"><tr><td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td><td><xsl:value-of select="sitemap:lastmod"/></td></tr></xsl:for-each></table></xsl:if>
<xsl:if test="sitemap:urlset"><table><tr><th>URL</th><th>Images</th><th>Last modified</th></tr>
<xsl:for-each select="sitemap:urlset/sitemap:url"><tr><td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td><td><xsl:value-of select="count(image:image)"/></td><td><xsl:value-of select="sitemap:lastmod"/></td></tr></xsl:for-each></table></xsl:if>
</main></body></html>
</xsl:template>
</xsl:stylesheet>';
	}
}
