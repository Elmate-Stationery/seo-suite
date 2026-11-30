<?php
/**
 * Imports SEO data from other plugins (post meta mapped to SEO Suite meta).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Tools;

use SEO_Suite\Indexables\Builder;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Redirects\Store;

defined( 'ABSPATH' ) || exit;

final class Importer {

	const BATCH = 40;

	/** source => [label, meta keys that signal data]. */
	public static function sources() {
		return array(
			'yoast'    => array( 'Yoast SEO', array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_canonical', '_yoast_wpseo_opengraph-title' ) ),
			'rankmath' => array( 'Rank Math', array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url', 'rank_math_robots' ) ),
			'aioseo'   => array( 'All in One SEO', array( '_aioseo_title', '_aioseo_description', '_aioseo_keyphrases' ) ),
			'seopress' => array( 'SEOPress', array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical' ) ),
		);
	}

	private static function ids_sql( $source ) {
		global $wpdb;
		$keys = self::sources()[ $source ][1];
		$ph   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		return array( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ({$ph})", $keys ), $keys ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function count( $source ) {
		global $wpdb;
		if ( ! isset( self::sources()[ $source ] ) ) {
			return 0;
		}
		list( $sql ) = self::ids_sql( $source );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM ({$sql}) t" );
	}

	public static function detect() {
		$out = array();
		foreach ( self::sources() as $slug => $def ) {
			$out[ $slug ] = array(
				'label'     => $def[0],
				'posts'     => self::count( $slug ),
				'redirects' => 'yoast' === $slug ? count( self::yoast_redirects() ) : 0,
			);
		}
		return $out;
	}

	/* Variable conversion --------------------------------------------------- */

	public static function convert_vars( $source, $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$known = array( 'title', 'sitename', 'sitedesc', 'sep', 'page', 'excerpt', 'category', 'tag', 'date', 'modified', 'name', 'id', 'currentyear', 'currentdate', 'currentmonth', 'currentday', 'primary_category', 'searchphrase', 'term_title', 'focuskw' );
		switch ( $source ) {
			case 'rankmath':
				return preg_replace_callback( '/(?<!%)%([a-z_]+)%(?!%)/', static function ( $m ) use ( $known ) {
					$map = array( 'sitename' => 'sitename', 'sitedesc' => 'sitedesc', 'excerpt' => 'excerpt', 'currentyear' => 'currentyear' );
					$n   = isset( $map[ $m[1] ] ) ? $map[ $m[1] ] : $m[1];
					return in_array( $n, $known, true ) ? '%%' . $n . '%%' : $m[0];
				}, $text );
			case 'aioseo':
				$map = array(
					'#post_title'   => '%%title%%', '#site_title' => '%%sitename%%', '#tagline' => '%%sitedesc%%', '#separator_sa' => '%%sep%%',
					'#post_excerpt' => '%%excerpt%%', '#post_date' => '%%date%%', '#current_year' => '%%currentyear%%', '#author_name' => '%%name%%',
					'#taxonomy_title' => '%%term_title%%', '#page_number' => '%%page%%', '#categories' => '%%category%%', '#current_date' => '%%currentdate%%',
				);
				return strtr( $text, $map );
			case 'seopress':
				$map = array(
					'%%post_title%%' => '%%title%%', '%%sitetitle%%' => '%%sitename%%', '%%tagline%%' => '%%sitedesc%%', '%%post_excerpt%%' => '%%excerpt%%',
					'%%post_date%%' => '%%date%%', '%%post_modified_date%%' => '%%modified%%', '%%current_year%%' => '%%currentyear%%', '%%post_author%%' => '%%name%%',
					'%%post_category%%' => '%%category%%', '%%post_tag%%' => '%%tag%%', '%%term_title%%' => '%%term_title%%', '%%current_pagination%%' => '%%page%%',
				);
				return strtr( $text, $map );
		}
		return $text; // Yoast variables use the same %%name%% format.
	}

	/* Mapping ------------------------------------------------------------------ */

	/** @return array<string,mixed> SEO Suite meta key => value. */
	private static function map_post( $source, $id ) {
		$g   = static function ( $key ) use ( $id ) {
			$v = get_post_meta( $id, $key, true );
			return is_scalar( $v ) ? (string) $v : '';
		};
		$out = array();

		switch ( $source ) {
			case 'yoast':
				$out = array(
					'title'            => $g( '_yoast_wpseo_title' ),
					'metadesc'         => $g( '_yoast_wpseo_metadesc' ),
					'focuskw'          => $g( '_yoast_wpseo_focuskw' ),
					'canonical'        => $g( '_yoast_wpseo_canonical' ),
					'breadcrumb_title' => $g( '_yoast_wpseo_bctitle' ),
					'noindex'          => $g( '_yoast_wpseo_meta-robots-noindex' ),
					'nofollow'         => '1' === $g( '_yoast_wpseo_meta-robots-nofollow' ) ? '1' : '',
					'cornerstone'      => '1' === $g( '_yoast_wpseo_is_cornerstone' ) ? '1' : '',
					'og_title'         => $g( '_yoast_wpseo_opengraph-title' ),
					'og_desc'          => $g( '_yoast_wpseo_opengraph-description' ),
					'og_image'         => $g( '_yoast_wpseo_opengraph-image' ),
					'og_image_id'      => $g( '_yoast_wpseo_opengraph-image-id' ),
					'tw_title'         => $g( '_yoast_wpseo_twitter-title' ),
					'tw_desc'          => $g( '_yoast_wpseo_twitter-description' ),
					'tw_image'         => $g( '_yoast_wpseo_twitter-image' ),
					'tw_image_id'      => $g( '_yoast_wpseo_twitter-image-id' ),
					'schema_page'      => $g( '_yoast_wpseo_schema_page_type' ),
					'schema_article'   => $g( '_yoast_wpseo_schema_article_type' ),
				);
				$adv = explode( ',', $g( '_yoast_wpseo_meta-robots-adv' ) );
				foreach ( array( 'noimageindex', 'noarchive', 'nosnippet' ) as $flag ) {
					$out[ $flag ] = in_array( $flag, $adv, true ) ? '1' : '';
				}
				break;

			case 'rankmath':
				$kws = array_filter( array_map( 'trim', explode( ',', $g( 'rank_math_focus_keyword' ) ) ) );
				$out = array(
					'title'            => $g( 'rank_math_title' ),
					'metadesc'         => $g( 'rank_math_description' ),
					'focuskw'          => $kws ? array_shift( $kws ) : '',
					'canonical'        => $g( 'rank_math_canonical_url' ),
					'breadcrumb_title' => $g( 'rank_math_breadcrumb_title' ),
					'cornerstone'      => 'on' === $g( 'rank_math_pillar_content' ) ? '1' : '',
					'og_title'         => $g( 'rank_math_facebook_title' ),
					'og_desc'          => $g( 'rank_math_facebook_description' ),
					'og_image'         => $g( 'rank_math_facebook_image' ),
					'tw_title'         => $g( 'rank_math_twitter_title' ),
					'tw_desc'          => $g( 'rank_math_twitter_description' ),
					'tw_image'         => $g( 'rank_math_twitter_image' ),
				);
				if ( $kws ) {
					$out['extra_kw'] = wp_json_encode( array_map( static function ( $k ) { return array( 'keyword' => $k, 'synonyms' => '' ); }, array_slice( array_values( $kws ), 0, 4 ) ) );
				}
				$robots = get_post_meta( $id, 'rank_math_robots', true );
				$robots = is_array( $robots ) ? $robots : array();
				if ( $robots ) {
					$out['noindex']  = in_array( 'noindex', $robots, true ) ? '1' : ( in_array( 'index', $robots, true ) ? '2' : '' );
					$out['nofollow'] = in_array( 'nofollow', $robots, true ) ? '1' : '';
					foreach ( array( 'noarchive', 'noimageindex', 'nosnippet' ) as $flag ) {
						$out[ $flag ] = in_array( $flag, $robots, true ) ? '1' : '';
					}
				}
				break;

			case 'aioseo':
				$kp  = json_decode( $g( '_aioseo_keyphrases' ), true );
				$out = array(
					'title'    => $g( '_aioseo_title' ),
					'metadesc' => $g( '_aioseo_description' ),
					'focuskw'  => is_array( $kp ) && isset( $kp['focus']['keyphrase'] ) ? (string) $kp['focus']['keyphrase'] : '',
				);
				break;

			case 'seopress':
				$out = array(
					'title'        => $g( '_seopress_titles_title' ),
					'metadesc'     => $g( '_seopress_titles_desc' ),
					'focuskw'      => $g( '_seopress_analysis_target_kw' ),
					'canonical'    => $g( '_seopress_robots_canonical' ),
					'noindex'      => 'yes' === $g( '_seopress_robots_index' ) ? '1' : '',
					'nofollow'     => 'yes' === $g( '_seopress_robots_follow' ) ? '1' : '',
					'noarchive'    => 'yes' === $g( '_seopress_robots_archive' ) ? '1' : '',
					'noimageindex' => 'yes' === $g( '_seopress_robots_imageindex' ) ? '1' : '',
					'nosnippet'    => 'yes' === $g( '_seopress_robots_snippet' ) ? '1' : '',
					'og_title'     => $g( '_seopress_social_fb_title' ),
					'og_desc'      => $g( '_seopress_social_fb_desc' ),
					'og_image'     => $g( '_seopress_social_fb_img' ),
					'tw_title'     => $g( '_seopress_social_twitter_title' ),
					'tw_desc'      => $g( '_seopress_social_twitter_desc' ),
					'tw_image'     => $g( '_seopress_social_twitter_img' ),
				);
				break;
		}

		foreach ( array( 'title', 'metadesc', 'og_title', 'og_desc', 'tw_title', 'tw_desc' ) as $key ) {
			if ( isset( $out[ $key ] ) ) {
				$out[ $key ] = self::convert_vars( $source, $out[ $key ] );
			}
		}
		return array_filter( $out, static function ( $v ) { return '' !== $v && null !== $v; } );
	}

	/** Import one batch. @return array{processed:int,total:int,next:int,done:bool,imported:int} */
	public static function run( $source, $offset, $overwrite = false ) {
		global $wpdb;
		if ( ! isset( self::sources()[ $source ] ) ) {
			return array( 'processed' => 0, 'total' => 0, 'next' => 0, 'done' => true, 'imported' => 0 );
		}
		list( $sql ) = self::ids_sql( $source );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM ({$sql}) t ORDER BY post_id ASC LIMIT %d OFFSET %d", self::BATCH, (int) $offset ) );
		$total = self::count( $source );

		$imported = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! in_array( get_post_type( $id ), Options::post_types(), true ) ) {
				continue;
			}
			foreach ( self::map_post( $source, $id ) as $key => $value ) {
				if ( $overwrite || '' === Meta::post( $id, $key ) ) {
					Meta::set_post( $id, $key, $value );
					\SEO_Suite\AI\Ownership::mark( 'meta:' . $key, $id, Meta::post( $id, $key ), 'imported' );
				}
			}
			Builder::build_post( $id );
			++$imported;
		}
		$next = (int) $offset + count( $ids );
		return array(
			'processed' => count( $ids ),
			'total'     => $total,
			'next'      => $next,
			'done'      => count( $ids ) < self::BATCH || $next >= $total,
			'imported'  => $imported,
		);
	}

	/* Redirects (Yoast Premium option) ------------------------------------------ */

	public static function yoast_redirects() {
		$out = array();
		foreach ( array( 'wpseo-premium-redirects-base', 'wpseo-premium-redirects-export-plain', 'wpseo-premium-redirects' ) as $opt ) {
			$data = get_option( $opt, array() );
			if ( ! is_array( $data ) ) {
				continue;
			}
			foreach ( $data as $key => $row ) {
				if ( is_array( $row ) && isset( $row['origin'] ) ) {
					$out[] = array(
						'origin' => $row['origin'],
						'target' => isset( $row['url'] ) ? $row['url'] : ( isset( $row['target'] ) ? $row['target'] : '' ),
						'type'   => isset( $row['type'] ) ? (int) $row['type'] : 301,
						'format' => isset( $row['format'] ) && 'regex' === $row['format'] ? 'regex' : 'plain',
					);
				} elseif ( is_string( $row ) && is_string( $key ) ) {
					$out[] = array( 'origin' => $key, 'target' => $row, 'type' => 301, 'format' => 'plain' );
				}
			}
		}
		return $out;
	}

	public static function import_redirects() {
		$created = 0;
		$skipped = 0;
		foreach ( self::yoast_redirects() as $row ) {
			$res = Store::create( $row );
			if ( is_wp_error( $res ) ) {
				++$skipped;
			} else {
				++$created;
			}
		}
		return array( 'created' => $created, 'skipped' => $skipped );
	}
}
