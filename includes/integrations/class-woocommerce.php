<?php
/**
 * WooCommerce: Product schema, product Open Graph data and noindex for transactional pages.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Integrations;

use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Woocommerce {

	public function register() {
		add_action( 'plugins_loaded', array( $this, 'maybe_hook' ), 20 );
	}

	public function maybe_hook() {
		if ( ! class_exists( 'WooCommerce' ) || ! Options::get( 'integrations', 'woocommerce', true ) ) {
			return;
		}
		add_filter( 'seo_suite_robots', array( $this, 'robots' ), 10, 2 );
		add_filter( 'seo_suite_sitemap_excluded_posts', array( $this, 'sitemap' ), 10, 2 );
		add_filter( 'seo_suite_schema_graph', array( $this, 'schema' ), 10, 2 );
		add_filter( 'seo_suite_social', array( $this, 'social' ), 10, 2 );
	}

	/** Cart, checkout and account pages: never in search results, never in the sitemap. */
	public static function private_pages() {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'intval', array( wc_get_page_id( 'cart' ), wc_get_page_id( 'checkout' ), wc_get_page_id( 'myaccount' ) ) ), static function ( $id ) { return $id > 0; } ) );
	}

	public function robots( $r, $ctx ) {
		if ( 'post' === $ctx['type'] && in_array( (int) $ctx['post']->ID, self::private_pages(), true ) ) {
			$r['index'] = false;
		}
		return $r;
	}

	public function sitemap( $ids, $post_type ) {
		return 'page' === $post_type ? array_merge( (array) $ids, self::private_pages() ) : $ids;
	}

	private function product( $ctx ) {
		if ( 'post' !== $ctx['type'] || 'product' !== $ctx['post']->post_type || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$p = wc_get_product( $ctx['post']->ID );
		return $p ? $p : null;
	}

	public function social( $result, $ctx ) {
		$p = $this->product( $ctx );
		if ( $p ) {
			$result['og']['og:type'] = 'product';
			if ( '' !== (string) $p->get_price() ) {
				$result['og']['product:price:amount']   = (string) $p->get_price();
				$result['og']['product:price:currency'] = get_woocommerce_currency();
			}
			$result['og']['product:availability'] = $p->is_in_stock() ? 'instock' : 'oos';
		}
		return $result;
	}

	public function schema( $graph, $ctx ) {
		$p = $this->product( $ctx );
		if ( ! $p ) {
			return $graph;
		}
		$url   = get_permalink( $ctx['post'] );
		$piece = array(
			'@type'       => 'Product',
			'@id'         => $url . '#product',
			'name'        => $p->get_name(),
			'url'         => $url,
			'description' => \SEO_Suite\Frontend\Context::has_password( $ctx['post'] ) ? '' : wp_strip_all_tags( $p->get_short_description() ? $p->get_short_description() : $p->get_description() ),
			'sku'         => $p->get_sku(),
			'image'       => wp_get_attachment_url( $p->get_image_id() ),
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
		);
		if ( '' !== (string) $p->get_price() ) {
			$seller          = \SEO_Suite\Schema\Graph::seller();
			$piece['offers'] = array(
				array(
					'@type'         => 'Offer',
					'price'         => wc_format_decimal( $p->get_price(), wc_get_price_decimals() ),
					'priceCurrency' => get_woocommerce_currency(),
					'availability'  => $p->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
					'url'           => $url,
				) + ( $seller ? array( 'seller' => $seller ) : array() ),
			);
		}
		if ( $p->get_review_count() > 0 ) {
			$piece['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => $p->get_average_rating(),
				'reviewCount' => $p->get_review_count(),
			);
		}
		$graph[] = $piece;
		return $graph;
	}
}
