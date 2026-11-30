<?php
/**
 * Competitor products: identity, price, sale and stock history, and the match with our own products.
 * A value that is missing on the page stays unknown; it is never read as a change.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Competitors;

defined( 'ABSPATH' ) || exit;

final class Products {

	const CONFIRM = 600; // Seconds between two looks that must agree.
	const PROMO   = 14;  // Days.

	private static function num( $v ) {
		return null !== $v && '' !== $v && is_numeric( $v ) && (float) $v > 0 ? round( (float) $v, 4 ) : null;
	}

	private static function row( $where, $value, $comp = 0 ) {
		global $wpdb;
		$t = Store::t( 'comp_products' );
		// phpcs:ignore WordPress.DB
		return $wpdb->get_row( $comp ? $wpdb->prepare( "SELECT * FROM `{$t}` WHERE comp_id = %d AND {$where} LIMIT 1", $comp, $value ) : $wpdb->prepare( "SELECT * FROM `{$t}` WHERE {$where} LIMIT 1", $value ), ARRAY_A );
	}

	public static function get( $id ) {
		return self::row( 'id = %d', (int) $id );
	}

	private static function set( $id, array $data ) {
		global $wpdb;
		$wpdb->update( Store::t( 'comp_products' ), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	private static function history( $id, $price, $regular, $currency, $stock, $note ) {
		global $wpdb;
		$wpdb->insert( Store::t( 'comp_prices' ), array( 'product_id' => (int) $id, 'price' => $price, 'regular' => $regular, 'currency' => (string) $currency, 'stock' => (string) $stock, 'note' => $note, 'at' => Store::now() ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * One look at a product.
	 *
	 * @return string new|same|pending|changed
	 */
	public static function observe( array $comp, array $u, array $p ) {
		global $wpdb;
		$p   += array_fill_keys( array( 'name', 'brand', 'sku', 'gtin', 'category', 'price', 'price_max', 'regular', 'currency', 'stock', 'valid_to' ), '' );
		$name = mb_substr( trim( (string) $p['name'] ), 0, 250 );
		$price = self::num( $p['price'] );
		$reg   = self::num( $p['regular'] );
		$reg   = null !== $reg && null !== $price && $reg > $price ? $reg : null;
		$base  = array(
			'name'      => $name,
			'brand'     => mb_substr( (string) $p['brand'], 0, 100 ),
			'sku'       => mb_substr( (string) $p['sku'], 0, 100 ),
			'gtin'      => mb_substr( preg_replace( '/\D/', '', (string) $p['gtin'] ), 0, 32 ),
			'category'  => mb_substr( (string) $p['category'], 0, 190 ),
			'price_max' => self::num( $p['price_max'] ),
			'valid_to'  => preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $p['valid_to'] ) ? $p['valid_to'] : '',
		);
		$feed = isset( $p['source'] ) && 'feed' === $p['source'];
		$row  = self::row( 'url_id = %d', (int) $u['id'] );
		if ( $row && ! $feed && self::fed( $row['id'] ) ) {
			// The store list is the one source for this product: a page can show another amount (tax, variant).
			$fill = array_filter( array( 'brand' => $base['brand'], 'gtin' => $base['gtin'], 'sku' => $row['sku'] ? '' : $base['sku'] ) );
			if ( $fill ) {
				self::set( $row['id'], $fill );
			}
			return 'same';
		}
		if ( $row && $feed && ! self::fed( $row['id'] ) ) {
			self::set( $row['id'], array( 'price' => $price, 'regular' => $reg, 'pending' => '', 'pending_at' => null, 'stock' => '' !== (string) $p['stock'] ? (string) $p['stock'] : $row['stock'] ) );
			self::history( $row['id'], $price, $reg, '' !== (string) $p['currency'] ? $p['currency'] : $row['currency'], $p['stock'], 'feed' );
			return 'same';
		}
		if ( ! $row ) {
			$row = self::moved( $comp, $base );
			if ( $row ) {
				self::set( $row['id'], array( 'url_id' => (int) $u['id'], 'state' => 'live' ) );
			}
		}
		if ( ! $row ) {
			$own = self::find_own( $base );
			$wpdb->insert( // phpcs:ignore WordPress.DB
				Store::t( 'comp_products' ),
				$base + array(
					'comp_id'    => $comp['id'],
					'url_id'     => (int) $u['id'],
					'price'      => $price,
					'regular'    => $reg,
					'currency'   => mb_substr( (string) $p['currency'], 0, 8 ),
					'stock'      => (string) $p['stock'],
					'own_id'     => $own[0],
					'own_by'     => $own[1],
					'state'      => 'live',
					'first_seen' => Store::now(),
					'updated_at' => Store::now(),
				)
			);
			self::history( $wpdb->insert_id, $price, $reg, $p['currency'], $p['stock'], $feed ? 'feed' : 'first' );
			return 'new';
		}

		$keep = array_filter(
			$base,
			static function ( $v ) {
				return null !== $v && '' !== $v;
			}
		);
		if ( ! (int) $row['own_id'] && 'manual' !== $row['own_by'] ) {
			$own = self::find_own( array_merge( $row, $keep ) );
			if ( $own[0] ) {
				$keep['own_id'] = $own[0];
				$keep['own_by'] = $own[1];
			}
		}
		$keep += array( 'state' => 'live', 'updated_at' => Store::now() );
		$cur   = '' !== (string) $p['currency'] ? mb_substr( (string) $p['currency'], 0, 8 ) : $row['currency'];
		$was   = self::num( $row['price'] );
		$price = null === $price ? $was : $price;
		$stock = '' !== (string) $p['stock'] ? (string) $p['stock'] : $row['stock'];
		if ( '' !== $row['currency'] && $cur !== $row['currency'] ) {
			// Another currency for another visitor: amounts cannot be compared.
			self::set( $row['id'], $keep + array( 'is_dynamic' => 1, 'pending' => '', 'pending_at' => null ) );
			return 'same';
		}
		if ( null === $was && null !== $price ) {
			self::set( $row['id'], $keep + array( 'price' => $price, 'regular' => $reg, 'currency' => $cur, 'stock' => $stock, 'pending' => '', 'pending_at' => null ) );
			self::history( $row['id'], $price, $reg, $cur, $stock, 'first' );
			return 'same';
		}
		$sig = implode( '|', array( (string) $price, $stock ) );
		if ( implode( '|', array( (string) $was, $row['stock'] ) ) === $sig ) {
			self::set( $row['id'], $keep + array( 'regular' => $reg, 'currency' => $cur, 'pending' => '', 'pending_at' => null ) );
			return 'same';
		}
		if ( '' === $row['stock'] && $price === $was ) {
			self::set( $row['id'], $keep + array( 'stock' => $stock, 'pending' => '', 'pending_at' => null ) );
			return 'same';
		}
		if ( '' === $row['pending'] || $row['pending_at'] < Store::now( -3 * DAY_IN_SECONDS ) ) {
			self::set( $row['id'], $keep + array( 'pending' => mb_substr( $sig, 0, 120 ), 'pending_at' => Store::now() ) );
			return 'pending';
		}
		if ( $row['pending'] !== $sig ) {
			$pp = explode( '|', $row['pending'] );
			if ( $pp[0] !== (string) $price && $price !== $was ) {
				// Three looks, three prices.
				self::set( $row['id'], $keep + array( 'is_dynamic' => 1 ) );
			}
			self::set( $row['id'], array( 'pending' => mb_substr( $sig, 0, 120 ), 'pending_at' => Store::now() ) );
			return 'pending';
		}
		if ( $row['pending_at'] > Store::now( -self::CONFIRM ) ) {
			return 'pending';
		}
		self::confirm( $comp, $u, array_merge( $row, $keep ), $keep, $was, $price, $reg, $cur, $stock );
		return 'changed';
	}

	private static function confirm( array $comp, array $u, array $row, array $keep, $was, $price, $reg, $cur, $stock ) {
		global $wpdb;
		$set  = $keep + array( 'price' => $price, 'regular' => $reg, 'currency' => $cur, 'stock' => $stock, 'pending' => '', 'pending_at' => null );
		$note = '';
		$u    = array( 'id' => (int) $row['url_id'] ) + $u;
		if ( $price !== $was && null !== $was && null !== $price ) {
			$pct  = round( 100 * ( $price - $was ) / $was, 1 );
			$note = $price < $was ? 'down' : 'up';
			$base = self::num( $row['base_price'] );
			$back = null !== $base && abs( $price - $base ) <= 0.005 * $base && $row['base_at'] >= Store::now( -self::PROMO * DAY_IN_SECONDS );
			$n    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . Store::t( 'comp_prices' ) . "` WHERE product_id = %d AND at > %s AND note IN ('up','down','promo_end')", $row['id'], Store::now( -14 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
			if ( $n >= 4 ) {
				$set['is_dynamic'] = 1;
			}
			if ( $back ) {
				$note              = 'promo_end';
				$set['base_price'] = null;
				$set['base_at']    = null;
			} elseif ( $price < $was && null === $base ) {
				$set['base_price'] = $was;
				$set['base_at']    = Store::now();
			}
			if ( ! (int) $row['is_dynamic'] && empty( $set['is_dynamic'] ) ) {
				$fmt = static function ( $v ) use ( $cur ) {
					return trim( number_format( $v, 2, '.', '' ) . ' ' . $cur );
				};
				Differ::record(
					$comp,
					$u,
					$back ? 'promo_end' : 'price',
					$back ? 1 : 2,
					$back
						/* translators: %s: product */
						? sprintf( __( 'Temporary promotion ended: %s', 'seo-suite' ), $row['name'] )
						/* translators: 1: percent, 2: product */
						: sprintf( __( 'Price %1$s%%: %2$s', 'seo-suite' ), ( $pct > 0 ? '+' : '' ) . $pct, $row['name'] ),
					$fmt( $was ),
					$fmt( $price ),
					array( 'percent' => $pct, 'own' => (int) $row['own_id'], 'regular' => $reg )
				);
			}
		}
		if ( $stock !== $row['stock'] && '' !== $row['stock'] ) {
			/* translators: %s: product */
			Differ::record( $comp, $u, 'stock', 2, sprintf( 'out' === $stock ? __( 'Out of stock: %s', 'seo-suite' ) : __( 'Stock changed: %s', 'seo-suite' ), $row['name'] ), $row['stock'], $stock, array( 'own' => (int) $row['own_id'] ) );
			$note = '' === $note ? 'stock' : $note;
		}
		self::set( $row['id'], $set );
		self::history( $row['id'], $price, $reg, $cur, $stock, $note );
	}

	private static function fed( $id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM `' . Store::t( 'comp_prices' ) . "` WHERE product_id = %d AND note = 'feed' LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB
	}

	/** The same product under a new address: same GTIN, or same SKU and name, and the old address is no longer live. */
	private static function moved( array $comp, array $p ) {
		foreach ( array( 'gtin', 'sku' ) as $k ) {
			if ( strlen( $p[ $k ] ) < 3 ) {
				continue;
			}
			$r = self::row( "{$k} = %s", $p[ $k ], $comp['id'] );
			if ( $r && ( 'gtin' === $k || self::plain( $r['name'] ) === self::plain( $p['name'] ) ) ) {
				$old = Store::url( $r['url_id'] );
				if ( ! $old || in_array( $old['state'], array( 'gone', 'moved', 'dup', 'unlisted' ), true ) ) {
					return $r;
				}
			}
		}
		return null;
	}

	public static function removed( array $comp, array $u ) {
		$r = self::row( 'url_id = %d', (int) $u['id'] );
		if ( $r ) {
			self::set( $r['id'], array( 'state' => 'gone', 'updated_at' => Store::now() ) );
			self::history( $r['id'], $r['price'], $r['regular'], $r['currency'], $r['stock'], 'removed' );
		}
	}

	/** A price that stayed low for two weeks is the normal price now. */
	public static function daily( array $comp ) {
		global $wpdb;
		$t = Store::t( 'comp_products' );
		$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET base_price = NULL, base_at = NULL WHERE comp_id = %d AND base_at < %s", $comp['id'], Store::now( -self::PROMO * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/* Our products ------------------------------------------------------------- */

	public static function plain( $s ) {
		return trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower( wp_strip_all_tags( (string) $s ) ) ) );
	}

	/** @return array{0:int,1:string} Exact matches only: GTIN, SKU, then the same name. */
	private static function find_own( array $p ) {
		global $wpdb;
		if ( ! post_type_exists( 'product' ) ) {
			return array( 0, '' );
		}
		foreach ( array( 'gtin' => '_global_unique_id', 'sku' => '_sku' ) as $k => $meta ) {
			if ( strlen( (string) $p[ $k ] ) >= 3 ) {
				// phpcs:ignore WordPress.DB
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_status = 'publish' LIMIT 1", $meta, $p[ $k ] ) );
				if ( $id ) {
					$parent = (int) wp_get_post_parent_id( $id );
					return array( $parent ? $parent : $id, $k );
				}
			}
		}
		if ( mb_strlen( (string) $p['name'] ) >= 8 ) {
			// phpcs:ignore WordPress.DB
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_title = %s LIMIT 1", $p['name'] ) );
			if ( $id ) {
				return array( $id, 'name' );
			}
		}
		return array( 0, '' );
	}

	public static function link_own( $id, $own ) {
		if ( ! self::get( $id ) || ( $own && 'product' !== get_post_type( $own ) ) ) {
			return false;
		}
		self::set( $id, array( 'own_id' => (int) $own, 'own_by' => 'manual' ) );
		return true;
	}

	public static function reset_dynamic( $id ) {
		self::set( $id, array( 'is_dynamic' => 0, 'pending' => '', 'pending_at' => null ) );
	}

	/* Screen ------------------------------------------------------------------- */

	public static function search( $comp_id, array $f, $page = 1, $per = 25 ) {
		global $wpdb;
		$t     = Store::t( 'comp_products' );
		$x     = Store::t( 'comp_urls' );
		$where = array( 'p.comp_id = %d' );
		$args  = array( (int) $comp_id );
		$map   = array( 'sale' => 'p.regular > p.price OR p.base_price > p.price', 'dynamic' => 'p.is_dynamic = 1', 'matched' => 'p.own_id > 0', 'gone' => "p.state = 'gone'", 'out' => "p.stock = 'out'" );
		if ( ! empty( $f['show'] ) && isset( $map[ $f['show'] ] ) ) {
			$where[] = '(' . $map[ $f['show'] ] . ')';
		}
		if ( ! empty( $f['s'] ) ) {
			$where[] = 'p.name LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $f['s'] ) . '%';
		}
		$w = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB
		$tot  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` p WHERE {$w}", $args ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.*, x.url FROM `{$t}` p LEFT JOIN `{$x}` x ON x.id = p.url_id WHERE {$w} ORDER BY p.updated_at DESC, p.id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( max( 1, $page ) - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		return array( 'items' => array_map( array( __CLASS__, 'present' ), $rows ), 'total' => $tot, 'per' => $per );
	}

	public static function present( array $r ) {
		$own = null;
		if ( (int) $r['own_id'] && get_post( (int) $r['own_id'] ) ) {
			$wc  = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $r['own_id'] ) : null;
			$own = array(
				'id'       => (int) $r['own_id'],
				'title'    => get_the_title( (int) $r['own_id'] ),
				'edit'     => get_edit_post_link( (int) $r['own_id'], 'raw' ),
				'by'       => $r['own_by'],
				'price'    => $wc ? self::num( $wc->get_price() ) : null,
				'currency' => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			);
		}
		return array(
			'id'       => (int) $r['id'],
			'name'     => $r['name'],
			'url'      => isset( $r['url'] ) ? $r['url'] : '',
			'brand'    => $r['brand'],
			'sku'      => $r['sku'],
			'gtin'     => $r['gtin'],
			'category' => $r['category'],
			'price'    => self::num( $r['price'] ),
			'max'      => self::num( $r['price_max'] ),
			'regular'  => self::num( $r['regular'] ),
			'before'   => self::num( $r['base_price'] ),
			'currency' => $r['currency'],
			'stock'    => $r['stock'],
			'dynamic'  => (bool) (int) $r['is_dynamic'],
			'state'    => $r['state'],
			'own'      => $own,
			'updated'  => $r['updated_at'],
		);
	}

	public static function prices( $id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT price, regular, currency, stock, note, at FROM `' . Store::t( 'comp_prices' ) . '` WHERE product_id = %d ORDER BY id DESC LIMIT 200', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}
}
