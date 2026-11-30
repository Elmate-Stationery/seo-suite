<?php
/**
 * SEO fields on category/tag/custom taxonomy edit screens.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Editor;

use SEO_Suite\Capabilities;
use SEO_Suite\Meta;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Term_Fields {

	const NONCE = 'seo_suite_term';

	public function register() {
		foreach ( Options::taxonomies() as $tax ) {
			if ( ! Options::taxonomy( $tax )['display_metabox'] ) {
				continue;
			}
			add_action( $tax . '_edit_form_fields', array( $this, 'render' ), 20, 2 );
			add_action( 'edited_' . $tax, array( $this, 'save' ), 5 );
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets( $hook ) {
		if ( 'term.php' === $hook ) {
			wp_enqueue_media();
			wp_enqueue_style( 'seo-suite-metabox', SEO_SUITE_URL . 'assets/css/metabox.css', array(), SEO_SUITE_VERSION );
			wp_enqueue_script( 'seo-suite-term', SEO_SUITE_URL . 'assets/js/term.js', array(), SEO_SUITE_VERSION, true );
		}
	}

	private function row( $label, $html ) {
		echo '<tr class="form-field"><th scope="row"><label>' . esc_html( $label ) . '</label></th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public function render( $term, $taxonomy ) {
		$m = array();
		foreach ( array_keys( Meta::schema() ) as $k ) {
			$m[ $k ] = Meta::term( $term->term_id, $k );
		}
		$name = static function ( $k ) {
			return 'seo_suite[' . $k . ']';
		};
		$text = static function ( $k, $v, $ph = '' ) use ( $name ) {
			return '<input type="text" class="large-text" name="' . esc_attr( $name( $k ) ) . '" value="' . esc_attr( $v ) . '" placeholder="' . esc_attr( $ph ) . '" />';
		};

		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<tr class="form-field"><th colspan="2"><h2>' . esc_html__( 'SEO Suite', 'seo-suite' ) . '</h2></th></tr>';

		$tpl = Options::taxonomy( $taxonomy );
		$this->row( __( 'Focus keyphrase', 'seo-suite' ), $text( 'focuskw', $m['focuskw'] ) );
		$this->row( __( 'SEO title', 'seo-suite' ), $text( 'title', $m['title'], $tpl['title'] ) );
		$this->row( __( 'Meta description', 'seo-suite' ), '<textarea class="large-text" rows="3" name="' . esc_attr( $name( 'metadesc' ) ) . '">' . esc_textarea( $m['metadesc'] ) . '</textarea>' );
		$this->row( __( 'Breadcrumbs title', 'seo-suite' ), $text( 'breadcrumb_title', $m['breadcrumb_title'] ) );

		if ( current_user_can( Capabilities::ADVANCED ) ) {
			$sel = '<select name="' . esc_attr( $name( 'noindex' ) ) . '">';
			foreach ( array( '' => $tpl['noindex'] ? __( 'Default: No', 'seo-suite' ) : __( 'Default: Yes', 'seo-suite' ), '2' => __( 'Yes', 'seo-suite' ), '1' => __( 'No', 'seo-suite' ) ) as $v => $l ) {
				$sel .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $m['noindex'], (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$sel .= '</select>';
			$this->row( __( 'Show in search results?', 'seo-suite' ), $sel );
			$this->row( __( 'Canonical URL', 'seo-suite' ), $text( 'canonical', $m['canonical'] ) );
			$this->row(
				__( 'XML sitemap', 'seo-suite' ),
				'<input type="hidden" name="' . esc_attr( $name( 'sitemap_exclude' ) ) . '" value="" /><label><input type="checkbox" name="' . esc_attr( $name( 'sitemap_exclude' ) ) . '" value="1" ' . checked( '1', (string) $m['sitemap_exclude'], false ) . ' /> ' . esc_html__( 'Exclude from the XML sitemap', 'seo-suite' ) . '</label>'
			);
		}

		if ( Options::enabled( 'enable_opengraph' ) ) {
			$this->row( __( 'Social title', 'seo-suite' ), $text( 'og_title', $m['og_title'] ) );
			$this->row( __( 'Social description', 'seo-suite' ), $text( 'og_desc', $m['og_desc'] ) );
			$this->row(
				__( 'Social image', 'seo-suite' ),
				'<div data-seo-image><input type="hidden" name="' . esc_attr( $name( 'og_image' ) ) . '" value="' . esc_attr( $m['og_image'] ) . '" data-seo-image-url /><input type="hidden" name="' . esc_attr( $name( 'og_image_id' ) ) . '" value="' . esc_attr( $m['og_image_id'] ) . '" data-seo-image-id /><img src="' . esc_url( $m['og_image'] ) . '" alt="" data-seo-image-preview ' . ( $m['og_image'] ? '' : 'hidden' ) . ' style="max-width:200px;display:block;margin-bottom:8px" /><button type="button" class="button" data-seo-image-pick>' . esc_html__( 'Choose image', 'seo-suite' ) . '</button> <button type="button" class="button-link" data-seo-image-clear ' . ( $m['og_image'] ? '' : 'hidden' ) . '>' . esc_html__( 'Remove', 'seo-suite' ) . '</button></div>'
			);
		}
	}

	public function save( $term_id ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$input    = isset( $_POST['seo_suite'] ) && is_array( $_POST['seo_suite'] ) ? wp_unslash( $_POST['seo_suite'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$advanced = current_user_can( Capabilities::ADVANCED );
		foreach ( array( 'focuskw', 'title', 'metadesc', 'breadcrumb_title', 'noindex', 'sitemap_exclude', 'canonical', 'og_title', 'og_desc', 'og_image', 'og_image_id' ) as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			if ( in_array( $key, array( 'noindex', 'canonical', 'sitemap_exclude' ), true ) && ! $advanced ) {
				continue;
			}
			Meta::set_term( $term_id, $key, $input[ $key ] );
		}
	}
}
