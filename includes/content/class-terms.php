<?php
/**
 * What a category really contains, used as facts for its text and to check it.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\AI\Fingerprint;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Terms {

	/** Published items of a category, newest first. */
	public static function items( $term_id, $limit = 60 ) {
		$t   = get_term( $term_id );
		$tax = $t && ! is_wp_error( $t ) ? get_taxonomy( $t->taxonomy ) : null;
		if ( ! $tax ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'        => array_diff( (array) $tax->object_type, array( 'attachment' ) ),
				'post_status'      => 'publish',
				'numberposts'      => $limit,
				'suppress_filters' => true,
				'tax_query'        => array( array( 'taxonomy' => $t->taxonomy, 'terms' => array( (int) $term_id ) ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	/** Counted facts: items, price range, attributes. */
	public static function data( $term_id ) {
		$out = array( 'count' => 0, 'titles' => array(), 'attrs' => array(), 'min' => null, 'max' => null, 'stock' => 0, 'sale' => 0, 'products' => 0, 'text' => '' );
		foreach ( self::items( $term_id, 200 ) as $p ) {
			$out['count']++;
			if ( count( $out['titles'] ) < 60 ) {
				$out['titles'][] = wp_strip_all_tags( $p->post_title );
			}
			$out['text'] .= ' ' . $p->post_title . ' ' . mb_substr( Text::plain( $p->post_excerpt . ' ' . $p->post_content ), 0, 1500 );
			if ( 'product' !== $p->post_type || ! function_exists( 'wc_get_product' ) ) {
				continue;
			}
			$w = wc_get_product( $p->ID );
			if ( ! $w ) {
				continue;
			}
			$out['products']++;
			$price = $w->get_price();
			if ( is_numeric( $price ) ) {
				$out['min'] = null === $out['min'] ? (float) $price : min( $out['min'], (float) $price );
				$out['max'] = null === $out['max'] ? (float) $price : max( $out['max'], (float) $price );
			}
			$out['stock'] += $w->is_in_stock() ? 1 : 0;
			$out['sale']  += $w->is_on_sale() ? 1 : 0;
			foreach ( $w->get_attributes() as $a ) {
				if ( is_object( $a ) && is_callable( array( $a, 'get_name' ) ) ) {
					$n = wc_attribute_label( $a->get_name(), $w );
					foreach ( preg_split( '/\s*[,|]\s*/', wp_strip_all_tags( (string) $w->get_attribute( $a->get_name() ) ) ) as $v ) {
						if ( '' !== $v ) {
							$out['attrs'][ $n ][ $v ] = 1 + ( isset( $out['attrs'][ $n ][ $v ] ) ? $out['attrs'][ $n ][ $v ] : 0 );
						}
					}
				}
			}
		}
		return $out;
	}

	/** What the category is about: name, text, items and their properties. Order and prices do not matter. */
	public static function fingerprint( $term_id, $own_text = true ) {
		$t = get_term( $term_id );
		if ( ! $t instanceof \WP_Term ) {
			return Fingerprint::make( '', '' );
		}
		$d = self::data( $term_id );
		sort( $d['titles'] );
		$text = ( $own_text ? Text::plain( $t->description ) . ' ' : '' ) . implode( ' ', $d['titles'] );
		ksort( $d['attrs'] );
		foreach ( $d['attrs'] as $n => $vals ) {
			ksort( $vals );
			$text .= ' ' . $n . ' ' . implode( ' ', array_keys( $vals ) );
		}
		return Fingerprint::make( $t->name, $text );
	}

	public static function facts( $term_id ) {
		$t = get_term( $term_id );
		if ( ! $t || is_wp_error( $t ) ) {
			return '';
		}
		$d   = self::data( $term_id );
		$out = 'Category: ' . wp_strip_all_tags( $t->name );
		if ( $t->parent ) {
			$p    = get_term( $t->parent );
			$out .= $p && ! is_wp_error( $p ) ? "\nPart of: " . wp_strip_all_tags( $p->name ) : '';
		}
		$kids = get_terms( array( 'taxonomy' => $t->taxonomy, 'parent' => $t->term_id, 'hide_empty' => true, 'fields' => 'names', 'number' => 20 ) );
		if ( ! is_wp_error( $kids ) && $kids ) {
			$out .= "\nContains: " . implode( ', ', $kids );
		}
		if ( $d['count'] ) {
			$out .= "\nItems now in it: " . implode( '; ', array_slice( $d['titles'], 0, 40 ) );
		}
		foreach ( array_slice( $d['attrs'], 0, 8, true ) as $n => $vals ) {
			arsort( $vals );
			$out .= "\n" . $n . ' (of some items): ' . implode( ', ', array_slice( array_keys( $vals ), 0, 12 ) );
		}
		$desc = Text::plain( $t->description );
		return $out . ( '' !== $desc ? "\nCurrent description: " . $desc : '' );
	}

	/**
	 * Claims in a category text that its real items do not support.
	 *
	 * @return array[] Findings as of Checks.
	 */
	public static function claims( $term_id, $html ) {
		$d    = self::data( $term_id );
		$out  = array();
		$add  = static function ( $level, $code, $text, $detail ) use ( &$out ) {
			$out[] = array( 'id' => md5( $code . '|' . $detail ), 'level' => $level, 'code' => $code, 'text' => $text, 'detail' => $detail );
		};
		$hay  = ' ' . mb_strtolower( $d['text'] . ' ' . implode( ' ', $d['titles'] ) ) . ' ';
		foreach ( $d['attrs'] as $vals ) {
			$hay .= mb_strtolower( implode( ' ', array_keys( $vals ) ) ) . ' ';
		}
		foreach ( Checks::sentences( $html ) as $s ) {
			if ( preg_match( '/\b(all|every|each|always|any of our|none of)\b|সব |প্রতিটি|\balle\b|\btous\b|\btodos\b/iu', $s ) ) {
				$add( 'confirm', 'all_items', __( 'Says something about all items of the category', 'seo-suite' ), $s );
			}
			if ( preg_match( '/[$€£৳¥]\s?\d|\d\s?(usd|eur|bdt|taka)/iu', $s ) ) {
				$add( 'block', 'category_price', __( 'Prices change: they do not belong into a category text', 'seo-suite' ), $s );
			}
			if ( preg_match( '/\b(\d{2,})\+?\s+(products?|items?|models?|designs?|varieties)\b/iu', $s, $m ) && (int) $m[1] !== $d['count'] ) {
				/* translators: %d: number of items */
				$add( 'block', 'category_count', sprintf( __( 'States a number of items; the category has %d', 'seo-suite' ), $d['count'] ), $s );
			}
			if ( preg_match( '/\b(on sale|discount|in stock|sold out|new arrivals?)\b/iu', $s ) ) {
				$add( 'confirm', 'category_state', __( 'Describes something that changes (stock, sale, new items)', 'seo-suite' ), $s );
			}
			// Materials and similar properties must occur in at least one item.
			if ( $d['count'] && preg_match_all( '/\b(oak|teak|mahogany|walnut|pine|bamboo|leather|cotton|silk|linen|wool|polyester|steel|aluminium|aluminum|brass|copper|gold|silver|glass|marble|ceramic|plastic|waterproof|wireless|organic|vegan|handmade)\b/iu', $s, $m ) ) {
				foreach ( array_unique( array_map( 'mb_strtolower', $m[1] ) ) as $w ) {
					if ( ! preg_match( '/\b' . preg_quote( $w, '/' ) . '/u', $hay ) ) {
						/* translators: %s: property */
						$add( 'block', 'category_property', sprintf( __( '"%s" fits no item of the category', 'seo-suite' ), $w ), $s );
					}
				}
			}
		}
		return $out;
	}
}
