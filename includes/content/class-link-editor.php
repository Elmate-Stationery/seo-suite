<?php
/**
 * Puts one link into existing text, changes one address, and takes both back. Only text the visitor reads is touched:
 * never headings, code, buttons, captions, shortcodes or blocks of other plugins.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\Indexables\Link_Tracker;

defined( 'ABSPATH' ) || exit;

final class Link_Editor {

	const CLOSED = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'kbd', 'script', 'style', 'button', 'figcaption', 'figure', 'iframe', 'svg', 'select', 'textarea', 'label', 'form', 'th', 'caption', 'nav', 'cite' );
	const BLOCKS = array( 'core/paragraph', 'core/list', 'core/list-item', 'core/quote', 'core/table', 'core/group', 'core/columns', 'core/column', 'core/media-text', 'core/cover', 'core/details', 'core/freeform' );

	/** Pattern that finds a phrase as whole words, whatever its spaces and apostrophes look like. */
	private static function pattern( $phrase ) {
		$p = preg_quote( trim( $phrase ), '/' );
		$p = str_replace( '&', '&(?:amp;)?', $p );
		$p = preg_replace( '/\s+/u', '(?:\\s|&nbsp;|&\\#160;)+', $p );
		$p = preg_replace( "/['’]/u", "(?:'|’|&#8217;|&rsquo;|&#039;)", $p );
		return '/(?<![\p{L}\p{N}_-])(' . $p . ')(?![\p{L}\p{N}_-])/iu';
	}

	/**
	 * Text pieces a link may go into.
	 *
	 * @return array{0:string[],1:int[]} Tokens and the numbers of the usable ones.
	 */
	private static function open_tokens( $html ) {
		$tokens = wp_html_split( (string) $html );
		$depth  = 0;
		$stack  = array();
		$open   = array();
		foreach ( $tokens as $n => $tok ) {
			if ( '' === $tok ) {
				continue;
			}
			if ( '<' === $tok[0] && preg_match( '#^<!--\s+(/)?wp:([a-z0-9/_-]+)(?:\s.*?)?(/)?-->$#is', $tok, $m ) ) {
				$name = false === strpos( $m[2], '/' ) ? 'core/' . $m[2] : $m[2];
				if ( '/' === $m[1] ) {
					array_pop( $stack );
				} elseif ( empty( $m[3] ) ) {
					$stack[] = $name;
				}
				continue;
			}
			if ( preg_match( '#^<(/?)([a-z][a-z0-9-]*)#i', $tok, $m ) ) {
				if ( in_array( strtolower( $m[2] ), self::CLOSED, true ) && '/>' !== substr( $tok, -2 ) ) {
					$depth = max( 0, $depth + ( '/' === $m[1] ? -1 : 1 ) );
				}
				continue;
			}
			if ( '<' === $tok[0] && preg_match( '#^<[!/?]#', $tok ) ) {
				continue;
			}
			if ( 0 === $depth && ! array_diff( $stack, self::BLOCKS ) && '' !== trim( $tok ) ) {
				$open[] = $n;
			}
		}
		return array( $tokens, $open );
	}

	/** Positions of shortcodes in a piece of text. */
	private static function in_shortcode( $text, $pos ) {
		if ( preg_match_all( '/\[[^\]\[]*\]/', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $s ) {
				if ( $pos >= $s[1] && $pos < $s[1] + strlen( $s[0] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * First place a phrase could become a link.
	 *
	 * @return array{anchor:string,before:string,after:string,token:int,pos:int}|null
	 */
	public static function find( $html, $phrase ) {
		if ( mb_strlen( trim( $phrase ) ) < 4 ) {
			return null;
		}
		$re = self::pattern( $phrase );
		list( $tokens, $open ) = self::open_tokens( $html );
		foreach ( $open as $n ) {
			$off = 0;
			while ( preg_match( $re, $tokens[ $n ], $m, PREG_OFFSET_CAPTURE, $off ) ) {
				$pos = $m[1][1];
				if ( ! self::in_shortcode( $tokens[ $n ], $pos ) ) {
					$b = substr( $tokens[ $n ], 0, $pos );
					$a = substr( $tokens[ $n ], $pos + strlen( $m[1][0] ) );
					return array(
						'anchor' => $m[1][0],
						'before' => mb_substr( preg_replace( '/\s+/u', ' ', html_entity_decode( $b, ENT_QUOTES, 'UTF-8' ) ), -80 ),
						'after'  => mb_substr( preg_replace( '/\s+/u', ' ', html_entity_decode( $a, ENT_QUOTES, 'UTF-8' ) ), 0, 80 ),
						'token'  => $n,
						'pos'    => $pos,
					);
				}
				$off = $pos + strlen( $m[1][0] );
			}
		}
		return null;
	}

	/** @return array{html:string,link:string,anchor:string}|null */
	public static function insert( $html, $phrase, $url ) {
		$f = self::find( $html, $phrase );
		if ( ! $f ) {
			return null;
		}
		$tokens = wp_html_split( (string) $html );
		$link   = '<a href="' . esc_url( $url ) . '">' . $f['anchor'] . '</a>';
		$t      = $tokens[ $f['token'] ];
		$tokens[ $f['token'] ] = substr( $t, 0, $f['pos'] ) . $link . substr( $t, $f['pos'] + strlen( $f['anchor'] ) );
		return array( 'html' => implode( '', $tokens ), 'link' => $link, 'anchor' => $f['anchor'] );
	}

	/** Take back exactly the link that was put in. Null when it is not there any more, or not clear which one it is. */
	public static function remove( $html, $link, $anchor ) {
		if ( '' === $link || 1 !== substr_count( $html, $link ) ) {
			return null;
		}
		return str_replace( $link, $anchor, $html );
	}

	/**
	 * Change the address of links.
	 *
	 * @return array{html:string,n:int}
	 */
	public static function readdress( $html, $from, $to ) {
		$n   = 0;
		$out = preg_replace_callback(
			'/(<a\s[^>]*?(?<![\w-])href\s*=\s*)(["\'])(.*?)\2/is',
			static function ( $m ) use ( $from, $to, &$n ) {
				$abs = Link_Tracker::absolute( $m[3] );
				if ( '' === $abs || mb_substr( $abs, 0, 255 ) !== $from ) {
					return $m[0];
				}
				$n++;
				$frag = strpos( $abs, '#' );
				$new  = false !== $frag && false === strpos( $to, '#' ) ? $to . substr( $abs, $frag ) : $to;
				return $m[1] . $m[2] . esc_url( $new ) . $m[2];
			},
			(string) $html
		);
		return array( 'html' => null === $out ? (string) $html : $out, 'n' => null === $out ? 0 : $n );
	}

	/** Number of links and words, so a text never becomes a list of links. */
	public static function density( $html ) {
		return array( count( Link_Tracker::extract( $html, false ) ), \SEO_Suite\Text::word_count( $html ) );
	}
}
