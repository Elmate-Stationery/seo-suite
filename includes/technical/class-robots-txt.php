<?php
/**
 * Virtual robots.txt additions (only applies when no physical robots.txt exists).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Technical;

use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Robots_Txt {

	public function register() {
		add_filter( 'robots_txt', array( $this, 'filter' ), 20, 2 );
	}

	public function filter( $output, $public ) {
		if ( '0' === (string) $public ) {
			return $output;
		}
		$o = Options::section( 'crawl_optimization' );

		$rules = array();
		if ( $o['deny_search_crawling'] ) {
			$rules[] = 'Disallow: /?s=';
			$rules[] = 'Disallow: /page/*/?s=';
			$rules[] = 'Disallow: /search/';
		}
		if ( $o['deny_wp_json_crawling'] ) {
			$rules[] = 'Disallow: /wp-json/';
			$rules[] = 'Disallow: /?rest_route=';
		}
		if ( $rules ) {
			$block = implode( "\n", $rules ) . "\n";
			if ( preg_match( '/^User-agent:[ \t]*\*[ \t]*$/mi', $output ) ) {
				$output = preg_replace( '/^(User-agent:[ \t]*\*[ \t]*)$/mi', '$1' . "\n" . rtrim( $block ), $output, 1 );
			} else {
				$output = "User-agent: *\n" . $block . "\n" . $output;
			}
		}

		$bots = array(
			'deny_adsbot_crawling'          => 'AdsBot-Google',
			'deny_ccbot_crawling'           => 'CCBot',
			'deny_google_extended_crawling' => 'Google-Extended',
			'deny_gptbot_crawling'          => 'GPTBot',
		);
		foreach ( $bots as $key => $agent ) {
			if ( $o[ $key ] ) {
				$output .= "\nUser-agent: {$agent}\nDisallow: /\n";
			}
		}

		if ( Options::enabled( 'enable_xml_sitemap' ) ) {
			$output .= "\nSitemap: " . home_url( '/sitemap_index.xml' ) . "\n";
		}
		return $output;
	}
}
