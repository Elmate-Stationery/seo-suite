<?php
/**
 * robots.txt rules (RFC 9309): longest match wins, our own group before "*".
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Crawl;

defined( 'ABSPATH' ) || exit;

final class Robots {

	/** @return array{rules:array,delay:float,sitemaps:string[]} */
	public static function parse( $txt, $agent = 'seosuitebot' ) {
		$groups   = array();
		$sitemaps = array();
		$agents   = array();
		$open     = false;
		foreach ( preg_split( '/\r\n|\r|\n/', substr( (string) $txt, 0, 512000 ) ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( ! preg_match( '/^\W*([a-z-]+)\s*:\s*(.*)$/i', $line, $m ) ) {
				continue;
			}
			$key = strtolower( $m[1] );
			$val = trim( $m[2] );
			if ( 'sitemap' === $key ) {
				if ( '' !== $val && count( $sitemaps ) < 20 ) {
					$sitemaps[] = $val;
				}
			} elseif ( 'user-agent' === $key ) {
				$name   = '*' === $val ? '*' : preg_replace( '/[^a-z_-].*$/', '', strtolower( $val ) );
				$agents = $open ? array( $name ) : array_merge( $agents, array( $name ) );
				$open   = false;
				if ( ! isset( $groups[ $name ] ) ) {
					$groups[ $name ] = array(
						'rules' => array(),
						'delay' => 0.0,
					);
				}
			} elseif ( in_array( $key, array( 'allow', 'disallow', 'crawl-delay' ), true ) ) {
				$open = true;
				foreach ( $agents as $a ) {
					if ( 'crawl-delay' === $key ) {
						$groups[ $a ]['delay'] = max( 0.0, (float) $val );
					} elseif ( '' !== $val ) {
						$groups[ $a ]['rules'][] = array( 'allow' === $key, $val );
					}
				}
			}
		}
		$agent = strtolower( $agent );
		$use   = isset( $groups['*'] ) ? $groups['*'] : array( 'rules' => array(), 'delay' => 0.0 );
		$size  = 0;
		foreach ( $groups as $name => $g ) {
			if ( '*' !== $name && strlen( $name ) > $size && 0 === strpos( $agent, (string) $name ) ) {
				$use  = $g;
				$size = strlen( $name );
			}
		}
		return array(
			'rules'    => $use['rules'],
			'delay'    => $use['delay'],
			'sitemaps' => $sitemaps,
		);
	}

	public static function allowed( array $robots, $path ) {
		$best = -1;
		$ok   = true;
		foreach ( $robots['rules'] as $r ) {
			list( $allow, $pattern ) = $r;
			$end = '$' === substr( $pattern, -1 );
			$raw = $end ? substr( $pattern, 0, -1 ) : $pattern;
			$re  = '#^' . str_replace( '\*', '.*', preg_quote( $raw, '#' ) ) . ( $end ? '$' : '' ) . '#';
			if ( preg_match( $re, $path ) ) {
				$len = strlen( $pattern );
				if ( $len > $best || ( $len === $best && $allow ) ) {
					$best = $len;
					$ok   = $allow;
				}
			}
		}
		return $ok;
	}
}
