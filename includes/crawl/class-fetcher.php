<?php
/**
 * Polite, safe HTTP for pages the site owner does not control.
 *
 * Honours robots.txt and Crawl-delay, spaces requests per host, never leaves the allowed site on a redirect,
 * never reaches private addresses, and identifies itself with a fixed name that does not reveal this website.
 * A site that says no is left alone: nothing here tries to look like a browser.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Crawl;

use SEO_Suite\Expiring_Store;

defined( 'ABSPATH' ) || exit;

final class Fetcher {

	const AGENT     = 'SEOSuiteBot';
	const MAX_BYTES = 6291456;

	/** Resolved addresses for the request in progress. */
	private static $pin = array();

	public static function user_agent() {
		return 'Mozilla/5.0 (compatible; ' . self::AGENT . '/1.0)';
	}

	/**
	 * @param array $args site (URL every hop must stay on), timeout, max, robots (bool), etag, modified, wait (seconds it may wait for its turn), accept, own.
	 * @return array|\WP_Error array( url, status, body, etag, modified, type, bytes … )
	 */
	public static function get( $url, array $args = array() ) {
		$args += array(
			'site'     => '',
			'timeout'  => 15,
			'max'      => self::MAX_BYTES,
			'robots'   => true,
			'etag'     => '',
			'modified' => '',
			'wait'     => 5,
			'accept'   => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5',
			'own'      => false,
			'gap'      => 2.0,
		);
		$seen = array();
		for ( $hop = 0; $hop <= 4; $hop++ ) {
			if ( '' === Page_Parser::normalise( $url ) ) {
				return self::err( 'url', __( 'Not a valid web address.', 'seo-suite' ) );
			}
			$url = preg_replace( '/#.*$/', '', trim( $url ) );
			if ( isset( $seen[ $url ] ) ) {
				return self::err( 'loop', __( 'The page redirects in a loop.', 'seo-suite' ) );
			}
			$seen[ $url ] = true;
			if ( '' !== $args['site'] && ! Page_Parser::same_site( $url, $args['site'] ) ) {
				/* translators: %s: host */
				return self::err( 'offsite', sprintf( __( 'The page redirects to another website (%s).', 'seo-suite' ), Page_Parser::host( $url ) ) );
			}
			$safe = self::safe_host( $url, $args['own'] );
			if ( is_wp_error( $safe ) ) {
				return $safe;
			}
			if ( $args['robots'] ) {
				$rules = self::robots( $url );
				if ( is_wp_error( $rules ) ) {
					return $rules;
				}
				$p    = wp_parse_url( $url );
				$path = ( isset( $p['path'] ) ? $p['path'] : '/' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
				if ( ! Robots::allowed( $rules, $path ) ) {
					return self::err( 'robots', __( 'The site\'s robots.txt asks not to fetch this page.', 'seo-suite' ) );
				}
				if ( ! self::turn( $url, max( (float) $rules['delay'], (float) $args['gap'] ), $args['wait'] ) ) {
					return self::err( 'wait', __( 'Waiting before the next request to this site.', 'seo-suite' ) );
				}
			}
			$headers = array( 'Accept' => $args['accept'] );
			if ( '' !== $args['etag'] ) {
				$headers['If-None-Match'] = $args['etag'];
			}
			if ( '' !== $args['modified'] ) {
				$headers['If-Modified-Since'] = $args['modified'];
			}
			$res = self::request( $url, $headers, $args );
			if ( is_wp_error( $res ) ) {
				return self::err( 'network', $res->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				$to = self::header( $res, 'location' );
				if ( '' === $to ) {
					return self::err( 'http', 'HTTP ' . $code, $code );
				}
				$url = Page_Parser::absolute( $to, $url );
				continue;
			}
			$body = (string) wp_remote_retrieve_body( $res );
			return array(
				'url'       => $url,
				'status'    => $code,
				'body'      => $body,
				'bytes'     => strlen( $body ),
				'truncated' => strlen( $body ) >= (int) $args['max'],
				'etag'      => substr( self::header( $res, 'etag' ), 0, 190 ),
				'modified'  => substr( self::header( $res, 'last-modified' ), 0, 64 ),
				'type'      => self::header( $res, 'content-type' ),
				'robots'    => self::header( $res, 'x-robots-tag' ),
				'retry'     => (int) self::header( $res, 'retry-after' ),
				'hops'      => $hop,
			);
		}
		return self::err( 'loop', __( 'Too many redirects.', 'seo-suite' ) );
	}

	private static function request( $url, array $headers, array $args ) {
		add_action( 'http_api_curl', array( __CLASS__, 'pin' ), 10, 3 );
		$res = wp_remote_get(
			$url,
			array(
				'timeout'             => (int) $args['timeout'],
				'redirection'         => 0,
				'limit_response_size' => (int) $args['max'],
				'user-agent'          => self::user_agent(),
				'headers'             => $headers,
				'reject_unsafe_urls'  => ! $args['own'],
				'sslverify'           => true,
			)
		);
		remove_action( 'http_api_curl', array( __CLASS__, 'pin' ), 10 );
		return $res;
	}

	/** Connect only to the address that was checked, so DNS cannot change its answer in between. */
	public static function pin( $handle, $r = array(), $url = '' ) {
		$p = wp_parse_url( $url );
		if ( ! empty( $p['host'] ) && isset( self::$pin[ strtolower( $p['host'] ) ] ) && defined( 'CURLOPT_RESOLVE' ) ) {
			$port = isset( $p['port'] ) ? (int) $p['port'] : ( 'https' === strtolower( (string) $p['scheme'] ) ? 443 : 80 );
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $p['host'] . ':' . $port . ':' . self::$pin[ strtolower( $p['host'] ) ] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/** True for a public address on a normal web port, otherwise an error. */
	public static function safe_host( $url, $own = false ) {
		$p    = wp_parse_url( $url );
		$host = strtolower( (string) ( isset( $p['host'] ) ? $p['host'] : '' ) );
		if ( $own && '' !== $host && Page_Parser::host( $url ) === Page_Parser::host( home_url( '/' ) ) ) {
			return true;
		}
		$bad = self::err( 'private', __( 'This address is not a public website.', 'seo-suite' ) );
		if ( '' === $host || isset( $p['user'] ) || isset( $p['pass'] ) ) {
			return $bad;
		}
		if ( isset( $p['port'] ) && ! in_array( (int) $p['port'], array( 80, 443 ), true ) ) {
			return $bad;
		}
		$plain = trim( $host, '[]' );
		if ( filter_var( $plain, FILTER_VALIDATE_IP ) ) {
			return self::public_ip( $plain ) ? true : $bad;
		}
		if ( false === strpos( $host, '.' ) || preg_match( '/\.(local|localhost|internal|intranet|lan|home|test|invalid|example)$/', $host ) || preg_match( '/^[\d.x]+$/', $host ) ) {
			return $bad;
		}
		/** Lets tests and unusual hosting replace DNS lookups. Return a list of addresses. */
		$ips = apply_filters( 'seo_suite_resolve_host', null, $host );
		if ( null === $ips ) {
			$ips = gethostbynamel( $host );
		}
		if ( ! is_array( $ips ) || ! $ips ) {
			return self::err( 'dns', __( 'The website address could not be found.', 'seo-suite' ) );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::public_ip( $ip ) ) {
				return $bad;
			}
		}
		self::$pin[ $host ] = reset( $ips );
		return true;
	}

	public static function public_ip( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		if ( false !== strpos( $ip, ':' ) ) {
			// IPv4 inside IPv6, NAT64, 6to4, unique-local, link-local and multicast.
			return ! preg_match( '/^(::|64:ff9b:|2002:|f[cd]|fe[89ab]|ff)/i', $ip );
		}
		$n = ip2long( $ip );
		foreach ( array( '100.64.0.0/10', '192.0.0.0/24', '192.88.99.0/24', '198.18.0.0/15', '224.0.0.0/3' ) as $cidr ) {
			list( $net, $bits ) = explode( '/', $cidr );
			$mask = -1 << ( 32 - (int) $bits );
			if ( ( $n & $mask ) === ( ip2long( $net ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	/** Cached robots.txt. A server error means "stay away for now". */
	public static function robots( $url ) {
		$p      = wp_parse_url( $url );
		$origin = strtolower( $p['scheme'] . '://' . $p['host'] ) . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
		$key    = 'robots_' . md5( $origin );
		$hit    = Expiring_Store::get( $key );
		if ( is_array( $hit ) ) {
			return empty( $hit['down'] ) ? $hit : self::err( 'robots_down', __( 'The site\'s robots.txt is not available right now.', 'seo-suite' ) );
		}
		$at  = $origin . '/robots.txt';
		$res = null;
		for ( $i = 0; $i < 4; $i++ ) {
			$safe = self::safe_host( $at );
			if ( is_wp_error( $safe ) ) {
				return $safe;
			}
			$res = self::request( $at, array(), array( 'timeout' => 10, 'max' => 524288, 'own' => false ) );
			if ( is_wp_error( $res ) || ! in_array( (int) wp_remote_retrieve_response_code( $res ), array( 301, 302, 303, 307, 308 ), true ) ) {
				break;
			}
			$at = Page_Parser::absolute( self::header( $res, 'location' ), $at );
		}
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( 0 === $code || $code >= 500 || 429 === $code ) {
			Expiring_Store::set( $key, array( 'down' => 1 ), 30 * MINUTE_IN_SECONDS );
			return self::err( 'robots_down', __( 'The site\'s robots.txt is not available right now.', 'seo-suite' ) );
		}
		$txt   = 200 === $code ? (string) wp_remote_retrieve_body( $res ) : '';
		$rules = Robots::parse( preg_match( '/^\s*</', $txt ) ? '' : $txt, self::AGENT );
		Expiring_Store::set( $key, $rules, DAY_IN_SECONDS );
		return $rules;
	}

	/** One request per host at a time, spaced by Crawl-delay (at least 2 seconds, at most 30). */
	private static function turn( $url, $delay, $wait ) {
		$gap  = min( 30, max( (float) apply_filters( 'seo_suite_crawl_gap', 2.0 ), (float) $delay ) );
		$key  = 'seo_suite_crawl_' . md5( Page_Parser::host( $url ) );
		$next = (float) get_transient( $key );
		$now  = microtime( true );
		if ( $next > $now ) {
			if ( $next - $now > (float) $wait ) {
				return false;
			}
			usleep( (int) ( ( $next - $now ) * 1000000 ) );
		}
		set_transient( $key, microtime( true ) + $gap, 5 * MINUTE_IN_SECONDS );
		return true;
	}

	private static function header( $res, $name ) {
		$v = wp_remote_retrieve_header( $res, $name );
		return trim( is_array( $v ) ? (string) end( $v ) : (string) $v );
	}

	private static function err( $code, $msg, $http = 0 ) {
		return new \WP_Error( 'seo_suite_fetch_' . $code, $msg, array( 'status' => 400, 'http' => $http ) );
	}
}
