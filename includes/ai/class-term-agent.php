<?php
/**
 * SEO fields of categories and tags. Uses the same queue, review and undo as pages, but is never applied automatically.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Content\Terms;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Frontend\Replace_Vars;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Term_Agent {

	const GROUPS = array( 'seo_title' => 'title', 'metadesc' => 'metadesc', 'focuskw' => 'focuskw' );

	public static function allowed( $term_id ) {
		$t = get_term( (int) $term_id );
		if ( ! $t || is_wp_error( $t ) || ! in_array( $t->taxonomy, Options::taxonomies(), true ) || ! (int) $t->count ) {
			return false;
		}
		$robots = Meta_Resolver::robots( Context::for_term( $t ) );
		return ! empty( $robots['index'] );
	}

	public static function enqueue( $term_id, array $payload = array() ) {
		$term_id = (int) $term_id;
		if ( ! self::allowed( $term_id ) ) {
			return 0;
		}
		foreach ( Store::open_rows( $term_id, 'term' ) as $row ) {
			if ( 'pending' !== $row['status'] ) {
				return $row['id'];
			}
		}
		return Store::insert( $term_id, 'queued', 'manual', $payload, '', 'term' );
	}

	/** Fields to write: the empty ones, and others only as far as the overwrite setting allows. */
	public static function needs( $term_id ) {
		$policy = (string) Settings::get( 'overwrite' );
		$out    = array();
		foreach ( self::GROUPS as $g => $k ) {
			if ( ! Settings::get( 'f_' . $g ) ) {
				continue;
			}
			$v   = trim( (string) Meta::term( $term_id, $k ) );
			$l   = mb_strlen( 'title' === $k && '' !== $v ? Replace_Vars::replace( $v, Context::for_term( get_term( $term_id ) ) ) : $v );
			$bad = ( 'title' === $k && ( $l < 25 || $l > 65 ) ) || ( 'metadesc' === $k && ( $l < 70 || $l > 165 ) );
			if ( '' === $v || 'always' === $policy || ( 'improve' === $policy && $bad ) ) {
				$out[] = $g;
			}
		}
		return $out;
	}

	/** @return array|\WP_Error Same shape as Optimizer::generate(). */
	public static function generate( $term_id, array $args = array() ) {
		$t = get_term( (int) $term_id );
		if ( ! $t || is_wp_error( $t ) ) {
			return new \WP_Error( 'seo_suite_ai_nopost', __( 'Content not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$want = isset( $args['fields'] ) ? array_values( array_intersect( (array) $args['fields'], Optimizer::enabled_groups(), array_keys( self::GROUPS ) ) ) : self::needs( $term_id );
		if ( ! $want ) {
			return array( 'changes' => array(), 'rationale' => '', 'tokens_in' => 0, 'tokens_out' => 0, 'provider' => (string) Settings::get( 'provider' ), 'model' => Settings::model() );
		}
		$facts = Terms::facts( $term_id );
		if ( Text::word_count( $facts ) < 12 ) {
			return Optimizer::thin_error();
		}
		$user = "Write the search snippet of the category page below.\nReturn one JSON object with exactly these keys:\n";
		foreach ( Optimizer::rules_for( $want ) as $k => $rule ) {
			$user .= '- "' . $k . '": ' . $rule . "\n";
		}
		$user .= "Rules for categories:\n- Say what can be found here. Never state prices, numbers of items, discounts, stock or anything about all items.\n- Name a material, brand or property only if it is listed below.\n- The title must not be the title of one of the items.\n";
		$user .= "\n<page_data>\nSite name: " . Replace_Vars::site_name() . "\n";
		foreach ( array( 'business' => 'About the business', 'audience' => 'Audience' ) as $k => $l ) {
			$v     = trim( (string) Settings::get( $k ) );
			$user .= '' !== $v ? $l . ': ' . $v . "\n" : '';
		}
		$before = array();
		foreach ( self::GROUPS as $k ) {
			$before[ $k ] = (string) Meta::term( $term_id, $k );
		}
		$user .= 'Current SEO title: ' . $before['title'] . "\nCurrent meta description: " . $before['metadesc'] . "\nCurrent focus keyphrase: " . $before['focuskw'] . "\n";
		if ( ! empty( $args['keyword'] ) ) {
			$user .= 'Keyphrase the site owner wants to target: ' . sanitize_text_field( (string) $args['keyword'] ) . "\n";
		}
		$user .= str_ireplace( array( '<page_data>', '</page_data>' ), '', mb_substr( $facts, 0, max( 1000, (int) Settings::get( 'max_content_chars' ) ) ) ) . "\n</page_data>\n";

		$res = Client::ask( 'generate', 0, Optimizer::system_prompt(), $user, array( 'json' => true, 'max_tokens' => 1200 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$d = is_array( $res['data'] ) ? $res['data'] : array();
		return array(
			'changes'    => self::changes( $t, $want, $d, $before, $facts ),
			'rationale'  => isset( $d['rationale'] ) && is_scalar( $d['rationale'] ) ? mb_substr( sanitize_text_field( (string) $d['rationale'] ), 0, 300 ) : '',
			'tokens_in'  => $res['tokens_in'],
			'tokens_out' => $res['tokens_out'],
			'provider'   => $res['provider'],
			'model'      => $res['model'],
			'evidence'   => array( 'words' => Text::word_count( $facts ), 'images' => 0, 'keyword' => isset( $args['keyword'] ) ? (string) $args['keyword'] : '' ),
		);
	}

	/** Claims about the items that the real items do not support, kept with the suggestion for the reviewer. */
	private static function claims( $term_id, $text ) {
		return array_map(
			static function ( $c ) {
				return array( 'level' => $c['level'], 'text' => $c['text'] );
			},
			array_slice( Terms::claims( $term_id, $text ), 0, 3 )
		);
	}

	private static function changes( $t, array $want, array $d, array $before, $facts ) {
		$get = static function ( $k ) use ( $d ) {
			return isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? Optimizer::clean( $d[ $k ] ) : '';
		};
		$out = array();
		$add = static function ( $k, $label, $new, array $o = array() ) use ( &$out, $before, $t ) {
			if ( '' === $new || $new === $before[ $k ] ) {
				return;
			}
			$o     += array( 'warn' => array() );
			$claims = 'focuskw' === $k ? array() : self::claims( $t->term_id, isset( $o['preview'] ) ? $o['preview'] : $new );
			if ( $claims ) {
				$o['warn'][] = 'claim';
				$o['claims'] = $claims;
			}
			$out[] = Optimizer::item( 'meta:' . $k, $label, $before[ $k ], $new, $o );
		};
		if ( in_array( 'seo_title', $want, true ) && '' !== $get( 'seo_title' ) ) {
			list( $final, $shown, $warn ) = Optimizer::fit_title( $get( 'seo_title' ), Context::for_term( $t ) );
			$add( 'title', __( 'SEO title', 'seo-suite' ), $final, array( 'preview' => $shown, 'warn' => $warn ) );
		}
		if ( in_array( 'metadesc', $want, true ) ) {
			$m    = $get( 'meta_description' );
			$warn = array();
			if ( mb_strlen( $m ) > 160 ) {
				$m      = Optimizer::cut( $m, 157 );
				$warn[] = 'shortened';
			} elseif ( mb_strlen( $m ) < 70 ) {
				$warn[] = 'short';
			}
			$add( 'metadesc', __( 'Meta description', 'seo-suite' ), $m, array( 'warn' => $warn ) );
		}
		if ( in_array( 'focuskw', $want, true ) ) {
			$k = mb_substr( implode( ' ', array_slice( preg_split( '/\s+/u', $get( 'focus_keyphrase' ) ), 0, 4 ) ), 0, 80 );
			$add( 'focuskw', __( 'Focus keyphrase', 'seo-suite' ), $k, array( 'warn' => '' !== $k && false === mb_stripos( $facts, $k ) ? array( 'not_in_text' ) : array() ) );
		}
		return $out;
	}
}
