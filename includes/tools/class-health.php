<?php
/**
 * Health check: fetches the pages crawlers and audit tools request and reports status, speed and content problems.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Tools;

use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Health {

	private static function fetch( $url ) {
		$start = microtime( true );
		$res   = wp_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'user-agent'  => 'SEO-Suite-Health-Check/' . SEO_SUITE_VERSION,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $res ) ) {
			return array( 'code' => 0, 'ms' => $ms, 'body' => '', 'error' => $res->get_error_message() );
		}
		return array(
			'code'  => (int) wp_remote_retrieve_response_code( $res ),
			'ms'    => $ms,
			'body'  => substr( (string) wp_remote_retrieve_body( $res ), 0, 300000 ),
			'error' => '',
		);
	}

	private static function worst( $a, $b ) {
		$rank = array( 'ok' => 0, 'warn' => 1, 'error' => 2 );
		return $rank[ $b ] > $rank[ $a ] ? $b : $a;
	}

	/** Build one result row from a fetch and a list of content problems. */
	private static function row( $id, $label, $url, array $f, array $problems, array $extra = array() ) {
		$status = 'ok';
		$msgs   = array();

		if ( '' !== $f['error'] ) {
			$status = 'error';
			/* translators: %s: error message. */
			$msgs[] = sprintf( __( 'The request failed: %s', 'seo-suite' ), $f['error'] );
		} elseif ( 200 !== $f['code'] ) {
			$status = 'error';
			/* translators: %d: HTTP status. */
			$msgs[] = sprintf( __( 'Expected HTTP 200 but got %d.', 'seo-suite' ), $f['code'] );
		}
		foreach ( $problems as $p ) {
			$status = self::worst( $status, $p[0] );
			$msgs[] = $p[1];
		}
		if ( $f['ms'] > 3000 ) {
			$status = self::worst( $status, 'error' );
			$msgs[] = __( 'Very slow (over 3 seconds). Audit tools such as Lighthouse give up on slow requests and report a timeout.', 'seo-suite' );
		} elseif ( $f['ms'] > 1500 ) {
			$status = self::worst( $status, 'warn' );
			$msgs[] = __( 'Slow (over 1.5 seconds). A page cache, or a static file where possible, makes this faster.', 'seo-suite' );
		}

		return array_merge(
			array(
				'id'       => $id,
				'label'    => $label,
				'url'      => $url,
				'status'   => $status,
				'code'     => $f['code'],
				'ms'       => $f['ms'],
				'messages' => $msgs,
			),
			$extra
		);
	}

	public static function run() {
		$rows = array();

		// Homepage.
		$url  = home_url( '/' );
		$f    = self::fetch( $url );
		$head = $f['body'];
		$p    = array();
		if ( '' !== $head ) {
			if ( ! preg_match( '/<meta[^>]+name=["\']description["\'][^>]*content=["\'][^"\']+["\']/i', $head ) && ! preg_match( '/<meta[^>]+content=["\'][^"\']+["\'][^>]*name=["\']description["\']/i', $head ) ) {
				$p[] = array( 'error', __( 'No meta description found in the page.', 'seo-suite' ) );
			}
			if ( ! preg_match( '/<title[^>]*>\s*[^<\s][^<]*<\/title>/i', $head ) ) {
				$p[] = array( 'error', __( 'No document title found.', 'seo-suite' ) );
			}
			if ( ! preg_match( '/<link[^>]+rel=["\']canonical["\']/i', $head ) ) {
				$p[] = array( 'warn', __( 'No canonical link found.', 'seo-suite' ) );
			}
			if ( preg_match( '/<meta[^>]+name=["\']robots["\'][^>]*content=["\'][^"\']*noindex/i', $head ) ) {
				$p[] = array( 'warn', __( 'The homepage is set to noindex.', 'seo-suite' ) );
			}
		}
		$rows[] = self::row( 'home', __( 'Homepage', 'seo-suite' ), $url, $f, $p );

		// robots.txt.
		$url      = home_url( '/robots.txt' );
		$f        = self::fetch( $url );
		$physical = file_exists( trailingslashit( ABSPATH ) . 'robots.txt' );
		$p        = array();
		if ( 200 === $f['code'] ) {
			if ( ! preg_match( '/^\s*user-agent\s*:/im', $f['body'] ) ) {
				$p[] = array( 'error', __( 'No "User-agent" line found, so crawlers treat robots.txt as invalid.', 'seo-suite' ) );
			}
			if ( Options::enabled( 'enable_xml_sitemap' ) && ! preg_match( '/^\s*sitemap\s*:/im', $f['body'] ) ) {
				$p[] = array( 'warn', __( 'No "Sitemap:" line found.', 'seo-suite' ) );
			}
			if ( false !== stripos( $f['body'], '<html' ) ) {
				$p[] = array( 'error', __( 'robots.txt returned an HTML page instead of plain text.', 'seo-suite' ) );
			}
		}
		$rows[] = self::row( 'robots', 'robots.txt', $url, $f, $p, array( 'static' => $physical, 'can_static' => ! $physical && File_Editor::allowed() ) );

		// Sitemap.
		if ( Options::enabled( 'enable_xml_sitemap' ) ) {
			$url = home_url( '/sitemap_index.xml' );
			$f   = self::fetch( $url );
			$p   = array();
			if ( 200 === $f['code'] && false === strpos( $f['body'], '<sitemapindex' ) ) {
				$p[] = array( 'error', __( 'The response is not a valid sitemap index.', 'seo-suite' ) );
			}
			$rows[] = self::row( 'sitemap', 'sitemap_index.xml', $url, $f, $p );
		}

		// llms.txt.
		if ( Options::enabled( 'enable_llms_txt' ) ) {
			$url = home_url( '/llms.txt' );
			$f   = self::fetch( $url );
			$p   = array();
			if ( 200 === $f['code'] && ! preg_match( '/^#\s+\S/m', $f['body'] ) ) {
				$p[] = array( 'error', __( 'No H1 heading found. llms.txt must be Markdown with at least one "# Title" line.', 'seo-suite' ) );
			}
			$rows[] = self::row( 'llms', 'llms.txt', $url, $f, $p, array( 'static' => (bool) Options::get( 'llms_txt', 'static_file', false ) ) );
		}

		return $rows;
	}
}
