<?php
/**
 * Builds schema pieces (FAQPage, HowTo) from the plugin's blocks found in post content.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Schema;

use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	const FAQ    = 'seo-suite/faq-block';
	const HOW_TO = 'seo-suite/how-to-block';

	/** Depth-first walk over blocks and their inner blocks. */
	public static function find( array $blocks, $name ) {
		$found = array();
		foreach ( $blocks as $block ) {
			if ( isset( $block['blockName'] ) && $name === $block['blockName'] ) {
				$found[] = $block;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = array_merge( $found, self::find( $block['innerBlocks'], $name ) );
			}
		}
		return $found;
	}

	/** @return array[] Schema pieces for the given post. */
	public static function pieces( \WP_Post $post, $page_id ) {
		if ( '' !== (string) $post->post_password || ! has_blocks( $post ) ) {
			return array();
		}
		$blocks = parse_blocks( $post->post_content );
		$pieces = array();

		foreach ( self::find( $blocks, self::FAQ ) as $i => $block ) {
			$items = array();
			$list  = isset( $block['attrs']['questions'] ) && is_array( $block['attrs']['questions'] ) ? $block['attrs']['questions'] : array();
			foreach ( $list as $q ) {
				$question = isset( $q['question'] ) ? Text::plain( $q['question'] ) : '';
				$answer   = isset( $q['answer'] ) ? wp_kses_post( $q['answer'] ) : '';
				if ( '' === $question || '' === Text::plain( $answer ) ) {
					continue;
				}
				$items[] = array(
					'@type'          => 'Question',
					'name'           => $question,
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $answer,
					),
				);
			}
			if ( $items ) {
				$pieces[] = array(
					'@type'      => 'FAQPage',
					'@id'        => $page_id . '#faq-' . ( $i + 1 ),
					'mainEntity' => $items,
					'isPartOf'   => array( '@id' => $page_id . '#webpage' ),
				);
			}
		}

		foreach ( self::find( $blocks, self::HOW_TO ) as $i => $block ) {
			$a     = isset( $block['attrs'] ) ? $block['attrs'] : array();
			$steps = array();
			$list  = isset( $a['steps'] ) && is_array( $a['steps'] ) ? $a['steps'] : array();
			foreach ( $list as $n => $step ) {
				$name = isset( $step['name'] ) ? Text::plain( $step['name'] ) : '';
				$text = isset( $step['text'] ) ? Text::plain( $step['text'] ) : '';
				if ( '' === $name && '' === $text ) {
					continue;
				}
				$steps[] = array(
					'@type'    => 'HowToStep',
					'url'      => $page_id . '#step-' . ( $n + 1 ),
					'name'     => '' !== $name ? $name : $text,
					'itemListElement' => array(
						array(
							'@type' => 'HowToDirection',
							'text'  => '' !== $text ? $text : $name,
						),
					),
				);
			}
			if ( ! $steps ) {
				continue;
			}
			$piece = array(
				'@type'    => 'HowTo',
				'@id'      => $page_id . '#howto-' . ( $i + 1 ),
				'name'     => isset( $a['title'] ) && '' !== $a['title'] ? Text::plain( $a['title'] ) : '',
				'step'     => $steps,
				'isPartOf' => array( '@id' => $page_id . '#webpage' ),
			);
			if ( ! empty( $a['description'] ) ) {
				$piece['description'] = Text::plain( $a['description'] );
			}
			if ( ! empty( $a['hasDuration'] ) ) {
				$days    = isset( $a['days'] ) ? (int) $a['days'] : 0;
				$hours   = isset( $a['hours'] ) ? (int) $a['hours'] : 0;
				$minutes = isset( $a['minutes'] ) ? (int) $a['minutes'] : 0;
				$piece['totalTime'] = 'P' . ( $days ? $days . 'D' : '' ) . 'T' . ( $hours ? $hours . 'H' : '' ) . ( $minutes ? $minutes . 'M' : '' );
			}
			$pieces[] = $piece;
		}
		return $pieces;
	}
}
