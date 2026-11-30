<?php
/**
 * Turns an HTML document into facts: title, headings, main text, links, robots, structured data and product data.
 *
 * Everything returned was present in the HTML. Nothing is estimated.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Crawl;

use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Page_Parser {

	const MAX_LINKS = 500;

	const BLOCKS = ' address article aside blockquote br caption dd details dialog div dl dt fieldset figcaption figure footer form h1 h2 h3 h4 h5 h6 header hr legend li main nav ol option p pre section select summary table tbody td tfoot th thead title tr ul ';

	/** Site furniture that is never page content. */
	const NOISE = '/(?:^|[\s_-])(?:nav|navbar|navigation|menu|megamenu|breadcrumbs?|cookies?|consent|gdpr|popup|modal|newsletter|subscribe|share|social|skip-link|sidebar|widget-area|minicart|mini-cart|announcement|comments?-area|comment-respond)(?:$|[\s_-])/i';

	public static function parse( $html, $base_url = '' ) {
		$out  = array(
			'title'            => '',
			'meta_description' => '',
			'canonical'        => '',
			'robots'           => '',
			'noindex'          => false,
			'lang'             => '',
			'h1'               => array(),
			'h2'               => array(),
			'h3'               => array(),
			'headings'         => array(),
			'text'             => '',
			'word_count'       => 0,
			'body_words'       => 0,
			'js_only'          => false,
			'images'           => 0,
			'images_no_alt'    => 0,
			'internal_links'   => 0,
			'external_links'   => 0,
			'links'            => array(),
			'schema_types'     => array(),
			'schema_errors'    => 0,
			'published'        => '',
			'modified'         => '',
			'breadcrumb'       => array(),
			'product'          => null,
		);
		$html = (string) $html;
		if ( ! class_exists( 'DOMDocument' ) || '' === trim( $html ) ) {
			return $out;
		}
		$dom = self::dom( $html );
		$xp  = new \DOMXPath( $dom );

		foreach ( $xp->query( '//title[not(ancestor::svg)]' ) as $t ) {
			$out['title'] = self::line( $t->textContent );
			break;
		}
		$root = $xp->query( '//html' )->item( 0 );
		if ( $root ) {
			$out['lang'] = strtolower( trim( $root->getAttribute( 'lang' ) ) );
		}
		$meta = array();
		foreach ( $xp->query( '//meta[@content]' ) as $m ) {
			$name = strtolower( trim( $m->getAttribute( 'name' ) ? $m->getAttribute( 'name' ) : $m->getAttribute( 'property' ) ) );
			if ( '' === $name ) {
				continue;
			}
			$value = trim( $m->getAttribute( 'content' ) );
			if ( in_array( $name, array( 'robots', 'googlebot' ), true ) ) {
				$meta['robots'] = ( isset( $meta['robots'] ) ? $meta['robots'] . ', ' : '' ) . strtolower( $value );
			} elseif ( ! isset( $meta[ $name ] ) ) {
				$meta[ $name ] = $value;
			}
		}
		$out['meta_description'] = isset( $meta['description'] ) ? self::line( $meta['description'] ) : '';
		$out['robots']           = isset( $meta['robots'] ) ? $meta['robots'] : '';
		$out['noindex']          = (bool) preg_match( '/\b(noindex|none)\b/', $out['robots'] );
		$out['published']        = isset( $meta['article:published_time'] ) ? $meta['article:published_time'] : '';
		$out['modified']         = isset( $meta['article:modified_time'] ) ? $meta['article:modified_time'] : '';

		foreach ( $xp->query( '//link[@rel and @href]' ) as $l ) {
			if ( in_array( 'canonical', preg_split( '/\s+/', strtolower( trim( $l->getAttribute( 'rel' ) ) ) ), true ) ) {
				$out['canonical'] = self::absolute( trim( $l->getAttribute( 'href' ) ), $base_url );
				break;
			}
		}

		$data           = self::structured( $xp, $out );
		$out['product'] = self::product( $data, $xp, $meta );
		$scripts        = $xp->query( '//script[not(@type) or contains(@type,"javascript") or @type="module"]' )->length;

		// Links are counted on the whole page before site furniture is removed.
		foreach ( $xp->query( '//a[@href]' ) as $a ) {
			$href = self::absolute( trim( $a->getAttribute( 'href' ) ), $base_url );
			if ( '' === $href ) {
				continue;
			}
			$internal = self::same_site( $href, $base_url );
			++$out[ $internal ? 'internal_links' : 'external_links' ];
			if ( count( $out['links'] ) < self::MAX_LINKS ) {
				$out['links'][] = array(
					'url'      => $href,
					'text'     => mb_substr( self::line( $a->textContent ), 0, 160 ),
					'internal' => $internal,
					'nofollow' => false !== stripos( $a->getAttribute( 'rel' ), 'nofollow' ),
					'nav'      => self::in_furniture( $a ),
				);
			}
		}

		foreach ( iterator_to_array( $xp->query( '//script|//style|//noscript|//template|//svg|//iframe|//comment()' ) ) as $n ) {
			self::drop( $n );
		}
		$body = $xp->query( '//body' )->item( 0 );
		$body = $body ? $body : $dom->documentElement;
		if ( ! $body ) {
			return $out;
		}
		$out['body_words'] = Text::count_words( self::text_of( $body ) );

		self::strip_furniture( $xp, $body );
		$main = self::main( $xp, $body );

		// Headings and images come from the content.
		foreach ( $xp->query( './/h1|.//h2|.//h3|.//h4', $main ) as $n ) {
			$txt = mb_substr( self::line( self::text_of( $n ) ), 0, 160 );
			if ( '' === $txt || count( $out['headings'] ) >= 80 ) {
				continue;
			}
			$out['headings'][] = array( $n->nodeName, $txt );
			if ( isset( $out[ $n->nodeName ] ) && count( $out[ $n->nodeName ] ) < 25 ) {
				$out[ $n->nodeName ][] = $txt;
			}
		}
		if ( ! $out['h1'] ) {
			foreach ( $xp->query( '//h1' ) as $n ) {
				$txt = mb_substr( self::line( self::text_of( $n ) ), 0, 160 );
				if ( '' !== $txt ) {
					$out['h1'][] = $txt;
				}
			}
		}
		foreach ( $xp->query( './/img', $main ) as $img ) {
			++$out['images'];
			// alt="" is a valid way to mark a decorative image; only a missing attribute is an error.
			if ( ! $img->hasAttribute( 'alt' ) ) {
				++$out['images_no_alt'];
			}
		}
		$out['text']         = mb_substr( self::text_of( $main ), 0, 200000 );
		$out['word_count']   = Text::count_words( $out['text'] );
		$out['schema_types'] = array_values( array_unique( $out['schema_types'] ) );
		$out['js_only']      = $out['body_words'] < 30 && $scripts > 0 && ( $xp->query( '//*[@id="root" or @id="app" or @id="__next" or @id="__nuxt" or @id="___gatsby"]' )->length > 0 || $scripts >= 3 );
		return $out;
	}

	/** DOM with the right character set, whatever the page declares. */
	public static function dom( $html ) {
		$head = substr( $html, 0, 4096 );
		$from = preg_match( '/<meta[^>]+charset=["\']?\s*([a-z0-9_-]+)/i', $head, $c ) ? strtolower( $c[1] ) : '';
		if ( ! preg_match( '//u', $html ) && function_exists( 'mb_convert_encoding' ) ) {
			$known = array_map( 'strtolower', mb_list_encodings() );
			$alias = array(
				'iso-8859-1' => 'Windows-1252',
				'latin1'     => 'Windows-1252',
				'gb2312'     => 'CP936',
				'gbk'        => 'CP936',
				'big5'       => 'BIG-5',
				'shift_jis'  => 'SJIS-win',
			);
			$enc   = isset( $alias[ $from ] ) ? $alias[ $from ] : ( in_array( $from, $known, true ) && 'utf-8' !== $from ? $from : 'Windows-1252' );
			$html  = mb_convert_encoding( $html, 'UTF-8', 'utf-8' === $from ? 'UTF-8' : $enc );
		}
		if ( '' !== $from && 'utf-8' !== $from ) {
			$html = preg_replace( '/(<meta[^>]+charset=["\']?\s*)[a-z0-9_-]+/i', '$1utf-8', $html, 1 );
		}
		$prev = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return $dom;
	}

	/* Text ----------------------------------------------------------------- */

	/** Text of a node with a break at every block, so words never run together. */
	public static function text_of( \DOMNode $node ) {
		$buf = '';
		self::walk( $node, $buf );
		return trim( (string) preg_replace( '/[ \t\r\x{00a0}]*\n\s*/u', "\n", preg_replace( '/[ \t\r\x{00a0}]+/u', ' ', $buf ) ) );
	}

	private static function walk( \DOMNode $node, &$buf ) {
		if ( XML_TEXT_NODE === $node->nodeType || XML_CDATA_SECTION_NODE === $node->nodeType ) {
			$buf .= str_replace( "\n", ' ', $node->nodeValue );
			return;
		}
		$block = XML_ELEMENT_NODE === $node->nodeType && false !== strpos( self::BLOCKS, ' ' . $node->nodeName . ' ' );
		if ( $block ) {
			$buf .= "\n";
		}
		if ( $node->hasChildNodes() ) {
			foreach ( $node->childNodes as $child ) {
				self::walk( $child, $buf );
			}
		}
		if ( $block ) {
			$buf .= "\n";
		} elseif ( XML_ELEMENT_NODE === $node->nodeType && in_array( $node->nodeName, array( 'button', 'label' ), true ) ) {
			$buf .= ' ';
		}
	}

	private static function line( $s ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $s ) );
	}

	private static function drop( \DOMNode $n ) {
		if ( $n->parentNode ) {
			$n->parentNode->removeChild( $n );
		}
	}

	private static function in_furniture( \DOMNode $n ) {
		for ( $p = $n->parentNode; $p && XML_ELEMENT_NODE === $p->nodeType; $p = $p->parentNode ) {
			if ( in_array( $p->nodeName, array( 'nav', 'footer', 'aside' ), true ) || ( 'header' === $p->nodeName && ! self::inside( $p, array( 'article', 'main' ) ) ) || in_array( $p->getAttribute( 'role' ), array( 'navigation', 'banner', 'contentinfo', 'complementary' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	private static function inside( \DOMNode $n, array $names ) {
		for ( $p = $n->parentNode; $p && XML_ELEMENT_NODE === $p->nodeType; $p = $p->parentNode ) {
			if ( in_array( $p->nodeName, $names, true ) ) {
				return true;
			}
		}
		return false;
	}

	private static function strip_furniture( \DOMXPath $xp, \DOMNode $body ) {
		$drop = array();
		foreach ( $xp->query( './/nav|.//footer|.//aside|.//form|.//dialog|.//header|.//*[@role or @hidden or @class or @id]', $body ) as $n ) {
			$name = $n->nodeName;
			$role = strtolower( $n->getAttribute( 'role' ) );
			if ( in_array( $name, array( 'nav', 'aside', 'dialog' ), true ) || in_array( $role, array( 'navigation', 'banner', 'contentinfo', 'search', 'dialog', 'alertdialog', 'complementary' ), true ) || $n->hasAttribute( 'hidden' ) ) {
				$drop[] = $n;
			} elseif ( in_array( $name, array( 'header', 'footer' ), true ) ) {
				if ( ! self::inside( $n, array( 'article', 'main' ) ) ) {
					$drop[] = $n;
				}
			} elseif ( 'form' === $name ) {
				// Some themes wrap a whole product in its cart form.
				if ( Text::count_words( self::text_of( $n ) ) < 60 && ! $xp->query( './/h1|.//h2', $n )->length ) {
					$drop[] = $n;
				}
			} elseif ( ! in_array( $name, array( 'html', 'body', 'main', 'article' ), true ) && preg_match( self::NOISE, $n->getAttribute( 'class' ) . ' ' . $n->getAttribute( 'id' ) ) && ! $xp->query( './/main|.//article|.//h1', $n )->length ) {
				$drop[] = $n;
			}
		}
		foreach ( $drop as $n ) {
			self::drop( $n );
		}
	}

	private static function main( \DOMXPath $xp, \DOMNode $body ) {
		$total = Text::count_words( self::text_of( $body ) );
		foreach ( array( './/main|.//*[@role="main"]', './/article', './/*[@itemprop="articleBody"]' ) as $q ) {
			$best = null;
			$most = 0;
			foreach ( $xp->query( $q, $body ) as $n ) {
				$w = Text::count_words( self::text_of( $n ) );
				if ( $w > $most ) {
					$most = $w;
					$best = $n;
				}
			}
			if ( $best && $most >= 0.3 * $total ) {
				return $best;
			}
		}
		return $body;
	}

	/* Structured data ------------------------------------------------------- */

	/** @return array[] every JSON-LD node on the page */
	private static function structured( \DOMXPath $xp, array &$out ) {
		$nodes = array();
		foreach ( $xp->query( '//script[@type]' ) as $s ) {
			if ( 0 !== stripos( trim( $s->getAttribute( 'type' ) ), 'application/ld+json' ) ) {
				continue;
			}
			$raw = trim( preg_replace( '/^\s*(?:<!--|\/\*\s*<!\[CDATA\[\s*\*\/)|(?:-->|\/\*\s*\]\]>\s*\*\/)\s*$/', '', $s->textContent ) );
			if ( '' === $raw ) {
				continue;
			}
			$json = json_decode( $raw, true );
			if ( ! is_array( $json ) ) {
				// Raw line breaks inside strings are a common, harmless mistake.
				$json = json_decode( preg_replace( '/[\x00-\x1f]+/', ' ', $raw ), true );
			}
			if ( ! is_array( $json ) ) {
				++$out['schema_errors'];
				continue;
			}
			self::collect( $json, $nodes, 0 );
		}
		foreach ( $nodes as $n ) {
			foreach ( (array) $n['@type'] as $type ) {
				if ( is_string( $type ) && count( $out['schema_types'] ) < 60 ) {
					$out['schema_types'][] = $type;
				}
			}
			if ( '' === $out['published'] && isset( $n['datePublished'] ) && is_string( $n['datePublished'] ) ) {
				$out['published'] = $n['datePublished'];
			}
			if ( '' === $out['modified'] && isset( $n['dateModified'] ) && is_string( $n['dateModified'] ) ) {
				$out['modified'] = $n['dateModified'];
			}
			if ( in_array( 'BreadcrumbList', (array) $n['@type'], true ) && ! $out['breadcrumb'] && isset( $n['itemListElement'] ) && is_array( $n['itemListElement'] ) ) {
				foreach ( $n['itemListElement'] as $i ) {
					$name = is_array( $i ) ? ( isset( $i['name'] ) ? $i['name'] : ( isset( $i['item']['name'] ) ? $i['item']['name'] : '' ) ) : '';
					if ( is_string( $name ) && '' !== trim( $name ) && count( $out['breadcrumb'] ) < 10 ) {
						$out['breadcrumb'][] = self::line( $name );
					}
				}
			}
		}
		foreach ( $xp->query( '//*[@itemscope and @itemtype]' ) as $n ) {
			if ( preg_match( '#schema\.org/(\w+)#i', $n->getAttribute( 'itemtype' ), $m ) && count( $out['schema_types'] ) < 60 ) {
				$out['schema_types'][] = $m[1];
			}
		}
		return $nodes;
	}

	private static function collect( $node, array &$nodes, $depth ) {
		if ( ! is_array( $node ) || $depth > 12 || count( $nodes ) > 300 ) {
			return;
		}
		if ( isset( $node['@type'] ) ) {
			$nodes[] = $node;
		}
		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				self::collect( $child, $nodes, $depth + 1 );
			}
		}
	}

	private static function scalar( $v ) {
		if ( is_array( $v ) ) {
			$v = isset( $v['name'] ) ? $v['name'] : ( isset( $v['@value'] ) ? $v['@value'] : ( isset( $v[0] ) ? $v[0] : '' ) );
			return is_array( $v ) ? self::scalar( $v ) : self::line( (string) $v );
		}
		return is_scalar( $v ) ? self::line( html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ) ) : '';
	}

	/** Product facts from JSON-LD, then microdata, then Open Graph. Missing values stay empty. */
	private static function product( array $nodes, \DOMXPath $xp, array $meta ) {
		$p = array(
			'name'      => '',
			'brand'     => '',
			'sku'       => '',
			'gtin'      => '',
			'mpn'       => '',
			'price'     => '',
			'price_max' => '',
			'regular'   => '',
			'currency'  => '',
			'stock'     => '',
			'category'  => '',
			'valid_to'  => '',
			'variants'  => 0,
			'source'    => '',
		);
		$products = array();
		foreach ( $nodes as $n ) {
			if ( array_intersect( array( 'Product', 'ProductGroup', 'IndividualProduct' ), (array) $n['@type'] ) ) {
				$products[] = $n;
			}
		}
		if ( $products ) {
			$own = $products[0];
			foreach ( $products as $n ) {
				if ( in_array( 'ProductGroup', (array) $n['@type'], true ) ) {
					$own = $n;
					break;
				}
			}
			$names = array();
			foreach ( $products as $n ) {
				$names[ isset( $n['name'] ) ? self::scalar( $n['name'] ) : '' ] = true;
			}
			// A list page repeats many products; none of them is "the" product of the page.
			if ( count( $names ) > 4 && empty( $own['hasVariant'] ) ) {
				return null;
			}
			$p['source'] = 'json-ld';
			foreach ( array( 'name', 'brand', 'sku', 'mpn', 'category' ) as $k ) {
				$p[ $k ] = isset( $own[ $k ] ) ? mb_substr( self::scalar( $own[ $k ] ), 0, 190 ) : '';
			}
			foreach ( array( 'gtin', 'gtin13', 'gtin14', 'gtin12', 'gtin8' ) as $k ) {
				if ( '' === $p['gtin'] && ! empty( $own[ $k ] ) ) {
					$p['gtin'] = self::scalar( $own[ $k ] );
				}
			}
			$offers = isset( $own['offers'] ) ? array( $own['offers'] ) : array();
			if ( ! empty( $own['hasVariant'] ) && is_array( $own['hasVariant'] ) ) {
				$p['variants'] = count( $own['hasVariant'] );
				foreach ( $own['hasVariant'] as $v ) {
					if ( is_array( $v ) && isset( $v['offers'] ) ) {
						$offers[] = $v['offers'];
					}
				}
			}
			self::offers( $offers, $p );
		}
		if ( '' === $p['price'] ) {
			$scope = $xp->query( '//*[@itemscope and contains(@itemtype,"schema.org/Product")]' );
			$scope = 1 === $scope->length ? $scope->item( 0 ) : null;
			if ( $scope ) {
				$p['source'] = '' !== $p['source'] ? $p['source'] : 'microdata';
				foreach ( array( 'name' => 'name', 'sku' => 'sku', 'brand' => 'brand', 'gtin' => 'gtin13', 'mpn' => 'mpn', 'price' => 'price', 'currency' => 'priceCurrency', 'stock' => 'availability' ) as $key => $prop ) {
					$n = $xp->query( './/*[@itemprop="' . $prop . '"]', $scope )->item( 0 );
					if ( $n && '' === $p[ $key ] ) {
						$val       = $n->hasAttribute( 'content' ) ? $n->getAttribute( 'content' ) : ( $n->hasAttribute( 'href' ) ? $n->getAttribute( 'href' ) : $n->textContent );
						$p[ $key ] = 'price' === $key ? self::number( $val ) : ( 'stock' === $key ? self::stock( $val ) : mb_substr( self::line( $val ), 0, 190 ) );
					}
				}
			}
		}
		foreach ( array( 'product:price:amount', 'og:price:amount' ) as $k ) {
			if ( '' === $p['price'] && ! empty( $meta[ $k ] ) ) {
				$p['price']    = self::number( $meta[ $k ] );
				$p['source']   = '' !== $p['source'] ? $p['source'] : 'open-graph';
				$c             = str_replace( 'amount', 'currency', $k );
				$p['currency'] = '' === $p['currency'] && ! empty( $meta[ $c ] ) ? strtoupper( $meta[ $c ] ) : $p['currency'];
			}
		}
		if ( '' === $p['stock'] && ! empty( $meta['product:availability'] ) ) {
			$p['stock'] = self::stock( $meta['product:availability'] );
		}
		if ( '' === $p['source'] ) {
			return null;
		}
		if ( '' === $p['name'] && ! empty( $meta['og:title'] ) ) {
			$p['name'] = mb_substr( self::line( $meta['og:title'] ), 0, 190 );
		}
		return '' === $p['name'] && '' === $p['price'] ? null : $p;
	}

	private static function offers( array $offers, array &$p ) {
		$prices = array();
		$stocks = array();
		$queue  = $offers;
		$guard  = 0;
		while ( $queue && ++$guard < 400 ) {
			$o = array_shift( $queue );
			if ( ! is_array( $o ) ) {
				continue;
			}
			if ( isset( $o[0] ) ) {
				foreach ( $o as $x ) {
					$queue[] = $x;
				}
				continue;
			}
			if ( isset( $o['priceType'] ) && preg_match( '/(List|Strikethrough|SRP|MSRP|Regular)/i', self::scalar( $o['priceType'] ) ) ) {
				$n            = isset( $o['price'] ) ? self::number( $o['price'] ) : '';
				$p['regular'] = '' !== $n ? $n : $p['regular'];
				continue;
			}
			foreach ( array( 'price', 'lowPrice', 'highPrice' ) as $k ) {
				if ( isset( $o[ $k ] ) && '' !== self::number( $o[ $k ] ) ) {
					$prices[] = self::number( $o[ $k ] );
				}
			}
			if ( isset( $o['priceSpecification'] ) && ( ! isset( $o['price'] ) || preg_match( '/(List|Strikethrough|SRP|MSRP|Regular)/i', (string) wp_json_encode( $o['priceSpecification'] ) ) ) ) {
				$queue[] = $o['priceSpecification'];
			}
			if ( '' === $p['currency'] && ! empty( $o['priceCurrency'] ) ) {
				$p['currency'] = strtoupper( self::scalar( $o['priceCurrency'] ) );
			}
			if ( ! empty( $o['availability'] ) ) {
				$stocks[] = self::stock( self::scalar( $o['availability'] ) );
			}
			if ( '' === $p['valid_to'] && ! empty( $o['priceValidUntil'] ) ) {
				$p['valid_to'] = substr( self::scalar( $o['priceValidUntil'] ), 0, 10 );
			}
			if ( '' === $p['sku'] && ! empty( $o['sku'] ) ) {
				$p['sku'] = self::scalar( $o['sku'] );
			}
			if ( isset( $o['offers'] ) ) {
				$queue[] = $o['offers'];
			}
		}
		if ( $prices ) {
			usort( $prices, static function ( $a, $b ) { return (float) $a <=> (float) $b; } );
			$p['price'] = $prices[0];
			$max        = end( $prices );
			if ( (float) $max > (float) $p['price'] ) {
				$p['price_max'] = $max;
			}
		}
		if ( $stocks ) {
			$p['stock'] = in_array( 'in', $stocks, true ) ? 'in' : $stocks[0];
		}
	}

	/** "1,299.00", "1.299,00" and "৳1299" become 1299; anything unclear becomes ''. */
	public static function number( $v ) {
		if ( is_array( $v ) ) {
			return '';
		}
		$v = trim( preg_replace( '/[^0-9.,]/', '', (string) $v ), '.,' );
		if ( '' === $v ) {
			return '';
		}
		$dot   = strrpos( $v, '.' );
		$comma = strrpos( $v, ',' );
		if ( false !== $dot && false !== $comma ) {
			$v = $dot > $comma ? str_replace( ',', '', $v ) : str_replace( ',', '.', str_replace( '.', '', $v ) );
		} elseif ( false !== $comma ) {
			$v = preg_match( '/,\d{1,2}$/', $v ) && 1 === substr_count( $v, ',' ) ? str_replace( ',', '.', $v ) : str_replace( ',', '', $v );
		} elseif ( substr_count( $v, '.' ) > 1 ) {
			$v = str_replace( '.', '', $v );
		}
		return is_numeric( $v ) ? (string) round( (float) $v, 4 ) : '';
	}

	private static function stock( $v ) {
		$v = strtolower( preg_replace( '/[^a-z]/i', '', (string) $v ) );
		if ( false !== strpos( $v, 'outofstock' ) || false !== strpos( $v, 'soldout' ) || 'oos' === $v ) {
			return 'out';
		}
		foreach ( array( 'instock' => 'in', 'limitedavailability' => 'in', 'onlineonly' => 'in', 'instoreonly' => 'in', 'preorder' => 'preorder', 'presale' => 'preorder', 'backorder' => 'backorder', 'discontinued' => 'discontinued' ) as $k => $to ) {
			if ( false !== strpos( $v, $k ) ) {
				return $to;
			}
		}
		return '';
	}

	/* URLs ------------------------------------------------------------------ */

	public static function host( $url ) {
		$h = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return 0 === strpos( $h, 'www.' ) ? substr( $h, 4 ) : $h;
	}

	/** Same site: the host itself, its www variant, or one of its subdomains. */
	public static function same_site( $url, $base ) {
		$a = self::host( $url );
		$b = self::host( $base );
		if ( '' === $a || '' === $b ) {
			return '' === $a;
		}
		$under = static function ( $long, $short ) {
			return substr( $long, -strlen( $short ) - 1 ) === '.' . $short;
		};
		return $a === $b || $under( $a, $b ) || ( substr_count( $a, '.' ) >= 1 && strlen( $a ) > 6 && $under( $b, $a ) );
	}

	/** Absolute form of a link; '' for anchors, mail, phone and script links. */
	public static function absolute( $href, $base ) {
		$href = trim( (string) $href );
		if ( '' === $href || '#' === $href[0] ) {
			return '';
		}
		if ( preg_match( '#^([a-z][a-z0-9+.-]*):#i', $href, $m ) ) {
			return in_array( strtolower( $m[1] ), array( 'http', 'https' ), true ) ? $href : '';
		}
		$p = wp_parse_url( (string) $base );
		if ( empty( $p['host'] ) ) {
			return $href;
		}
		$scheme = isset( $p['scheme'] ) ? $p['scheme'] : 'https';
		$origin = $scheme . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
		if ( 0 === strpos( $href, '//' ) ) {
			return $scheme . ':' . $href;
		}
		if ( '/' === $href[0] ) {
			$path = $href;
		} elseif ( '?' === $href[0] ) {
			$path = ( isset( $p['path'] ) ? $p['path'] : '/' ) . $href;
		} else {
			$dir  = isset( $p['path'] ) ? preg_replace( '#[^/]*$#', '', $p['path'] ) : '/';
			$path = ( '' === $dir ? '/' : $dir ) . $href;
		}
		$tail = '';
		if ( preg_match( '/^([^?#]*)([?#].*)$/', $path, $m ) ) {
			$path = $m[1];
			$tail = $m[2];
		}
		$parts = array();
		foreach ( explode( '/', $path ) as $seg ) {
			if ( '..' === $seg ) {
				if ( count( $parts ) > 1 ) {
					array_pop( $parts );
				}
			} elseif ( '.' !== $seg ) {
				$parts[] = $seg;
			}
		}
		return $origin . implode( '/', $parts ) . $tail;
	}

	/** One spelling per page: no fragment, no tracking parameters, lower-case host. */
	public static function normalise( $url ) {
		$p = wp_parse_url( trim( (string) $url ) );
		if ( ! is_array( $p ) || empty( $p['host'] ) || ! isset( $p['scheme'] ) || ! in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		$q = '';
		if ( ! empty( $p['query'] ) ) {
			$keep = array();
			foreach ( explode( '&', $p['query'] ) as $pair ) {
				if ( '' !== $pair && ! preg_match( '/^(utm_|fbclid|gclid|gbraid|wbraid|msclkid|mc_|_ga|_gl|ref=|srsltid|yclid|igshid|sid=|phpsessid|sessionid)/i', $pair ) ) {
					$keep[] = $pair;
				}
			}
			sort( $keep );
			$q = $keep ? '?' . implode( '&', $keep ) : '';
		}
		$path = isset( $p['path'] ) && '' !== $p['path'] ? preg_replace( '#/{2,}#', '/', $p['path'] ) : '/';
		$port = isset( $p['port'] ) && ! in_array( (int) $p['port'], array( 80, 443 ), true ) ? ':' . $p['port'] : '';
		return strtolower( $p['scheme'] ) . '://' . strtolower( $p['host'] ) . $port . $path . $q;
	}
}
