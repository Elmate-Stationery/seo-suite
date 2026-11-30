<?php
/**
 * Gutenberg blocks (FAQ, How-to, Breadcrumbs, Siblings, Subpages) and the breadcrumbs shortcode.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Blocks;

use SEO_Suite\Frontend\Breadcrumbs;
use SEO_Suite\Options;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	public function register() {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_shortcode( 'seo_suite_breadcrumbs', array( $this, 'breadcrumbs_shortcode' ) );
		add_filter( 'block_categories_all', array( $this, 'category' ) );
	}

	public function category( $cats ) {
		$cats[] = array(
			'slug'  => 'seo-suite',
			'title' => __( 'SEO Suite', 'seo-suite' ),
		);
		return $cats;
	}

	public function breadcrumbs_shortcode() {
		return seo_suite_breadcrumbs( false );
	}

	public function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'seo-suite-blocks',
			SEO_SUITE_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			SEO_SUITE_VERSION,
			true
		);
		wp_set_script_translations( 'seo-suite-blocks', 'seo-suite' );
		wp_register_style( 'seo-suite-blocks', SEO_SUITE_URL . 'assets/css/blocks.css', array(), SEO_SUITE_VERSION );

		$common = array(
			'editor_script' => 'seo-suite-blocks',
			'style'         => 'seo-suite-blocks',
			'editor_style'  => 'seo-suite-blocks',
		);

		register_block_type(
			'seo-suite/faq-block',
			array_merge(
				$common,
				array(
					'attributes'      => array(
						'questions' => array( 'type' => 'array', 'default' => array() ),
					),
					'render_callback' => array( $this, 'render_faq' ),
				)
			)
		);
		register_block_type(
			'seo-suite/how-to-block',
			array_merge(
				$common,
				array(
					'attributes'      => array(
						'title'       => array( 'type' => 'string', 'default' => '' ),
						'description' => array( 'type' => 'string', 'default' => '' ),
						'hasDuration' => array( 'type' => 'boolean', 'default' => false ),
						'days'        => array( 'type' => 'number', 'default' => 0 ),
						'hours'       => array( 'type' => 'number', 'default' => 0 ),
						'minutes'     => array( 'type' => 'number', 'default' => 0 ),
						'steps'       => array( 'type' => 'array', 'default' => array() ),
					),
					'render_callback' => array( $this, 'render_how_to' ),
				)
			)
		);
		register_block_type( 'seo-suite/breadcrumbs', array_merge( $common, array( 'render_callback' => array( $this, 'render_breadcrumbs' ) ) ) );
		register_block_type( 'seo-suite/siblings', array_merge( $common, array( 'render_callback' => array( $this, 'render_siblings' ) ) ) );
		register_block_type( 'seo-suite/subpages', array_merge( $common, array( 'render_callback' => array( $this, 'render_subpages' ) ) ) );
	}

	/* Renderers ------------------------------------------------------------ */

	public function render_faq( $attrs ) {
		$items = isset( $attrs['questions'] ) && is_array( $attrs['questions'] ) ? $attrs['questions'] : array();
		$out   = '';
		foreach ( $items as $q ) {
			$question = isset( $q['question'] ) ? wp_kses_post( $q['question'] ) : '';
			$answer   = isset( $q['answer'] ) ? wp_kses_post( $q['answer'] ) : '';
			if ( '' === Text::plain( $question ) ) {
				continue;
			}
			$out .= '<div class="seo-faq__item"><strong class="seo-faq__question">' . $question . '</strong><div class="seo-faq__answer">' . $answer . '</div></div>';
		}
		return '' === $out ? '' : '<div class="wp-block-seo-suite-faq-block seo-faq">' . $out . '</div>';
	}

	public function render_how_to( $attrs ) {
		$steps = isset( $attrs['steps'] ) && is_array( $attrs['steps'] ) ? $attrs['steps'] : array();
		$list  = '';
		foreach ( $steps as $i => $s ) {
			$name = isset( $s['name'] ) ? wp_kses_post( $s['name'] ) : '';
			$text = isset( $s['text'] ) ? wp_kses_post( $s['text'] ) : '';
			if ( '' === Text::plain( $name . $text ) ) {
				continue;
			}
			$list .= '<li class="seo-howto__step" id="step-' . ( $i + 1 ) . '">' . ( '' !== $name ? '<strong class="seo-howto__step-name">' . $name . '</strong>' : '' ) . ( '' !== $text ? '<div class="seo-howto__step-text">' . $text . '</div>' : '' ) . '</li>';
		}
		if ( '' === $list ) {
			return '';
		}
		$out = '<div class="wp-block-seo-suite-how-to-block seo-howto">';
		if ( ! empty( $attrs['title'] ) ) {
			$out .= '<h2 class="seo-howto__title">' . esc_html( $attrs['title'] ) . '</h2>';
		}
		if ( ! empty( $attrs['hasDuration'] ) ) {
			$parts = array();
			foreach ( array( 'days' => 'd', 'hours' => 'h', 'minutes' => 'min' ) as $k => $unit ) {
				if ( ! empty( $attrs[ $k ] ) ) {
					$parts[] = (int) $attrs[ $k ] . ' ' . $unit;
				}
			}
			if ( $parts ) {
				$out .= '<p class="seo-howto__time">' . esc_html__( 'Time needed:', 'seo-suite' ) . ' ' . esc_html( implode( ' ', $parts ) ) . '</p>';
			}
		}
		if ( ! empty( $attrs['description'] ) ) {
			$out .= '<p class="seo-howto__description">' . wp_kses_post( $attrs['description'] ) . '</p>';
		}
		return $out . '<ol class="seo-howto__steps">' . $list . '</ol></div>';
	}

	public function render_breadcrumbs() {
		return Options::get( 'breadcrumbs', 'enable', true ) ? Breadcrumbs::render() : '';
	}

	private function page_list( array $pages, $class ) {
		if ( ! $pages ) {
			return '';
		}
		$out = '<ul class="' . esc_attr( $class ) . '">';
		foreach ( $pages as $p ) {
			$out .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></li>';
		}
		return $out . '</ul>';
	}

	public function render_siblings() {
		$post = get_post();
		if ( ! $post || ! is_post_type_hierarchical( $post->post_type ) || ! $post->post_parent ) {
			return '';
		}
		$pages = get_pages(
			array(
				'post_type'   => $post->post_type,
				'parent'      => $post->post_parent,
				'exclude'     => array( $post->ID ),
				'sort_column' => 'menu_order,post_title',
			)
		);
		return $this->page_list( $pages, 'wp-block-seo-suite-siblings seo-siblings' );
	}

	public function render_subpages() {
		$post = get_post();
		if ( ! $post || ! is_post_type_hierarchical( $post->post_type ) ) {
			return '';
		}
		$pages = get_pages(
			array(
				'post_type'   => $post->post_type,
				'parent'      => $post->ID,
				'sort_column' => 'menu_order,post_title',
			)
		);
		return $this->page_list( $pages, 'wp-block-seo-suite-subpages seo-subpages' );
	}
}
