<?php
/**
 * Adds ACF and Elementor text to the editor analysis.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Integrations;

use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Extra_Content {

	public function register() {
		add_filter( 'seo_suite_extra_content', array( $this, 'append' ), 10, 2 );
	}

	public function append( $content, $post ) {
		if ( Options::get( 'integrations', 'acf', true ) && function_exists( 'get_fields' ) ) {
			$fields = get_fields( $post->ID );
			if ( is_array( $fields ) ) {
				$content .= "\n" . $this->collect( $fields );
			}
		}
		if ( Options::get( 'integrations', 'elementor', true ) && defined( 'ELEMENTOR_VERSION' ) ) {
			$data = get_post_meta( $post->ID, '_elementor_data', true );
			$data = is_string( $data ) ? json_decode( $data, true ) : $data;
			if ( is_array( $data ) ) {
				$content .= "\n" . $this->elementor_text( $data );
			}
		}
		return $content;
	}

	/** Strings from nested ACF values. */
	private function collect( array $values ) {
		$out = '';
		foreach ( $values as $v ) {
			if ( is_string( $v ) && ! preg_match( '#^(https?://|/)#', $v ) && strlen( $v ) > 2 ) {
				$out .= "<p>{$v}</p>\n";
			} elseif ( is_array( $v ) ) {
				$out .= $this->collect( $v );
			}
		}
		return $out;
	}

	/** Text-like settings from the Elementor element tree. */
	private function elementor_text( array $elements ) {
		$out  = '';
		$keys = array( 'editor' => 'div', 'title' => 'h2', 'description' => 'p', 'text' => 'p', 'content' => 'div', 'description_text' => 'p', 'title_text' => 'h3' );
		foreach ( $elements as $el ) {
			if ( ! empty( $el['settings'] ) && is_array( $el['settings'] ) ) {
				foreach ( $keys as $k => $tag ) {
					if ( ! empty( $el['settings'][ $k ] ) && is_string( $el['settings'][ $k ] ) ) {
						$out .= '<' . $tag . '>' . $el['settings'][ $k ] . '</' . $tag . ">\n";
					}
				}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$out .= $this->elementor_text( $el['elements'] );
			}
		}
		return $out;
	}
}
