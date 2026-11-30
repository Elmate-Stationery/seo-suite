<?php
/**
 * Renders settings forms from the schema. Saving happens through the REST API (admin.js).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

use SEO_Suite\Options;
use SEO_Suite\Settings_Schema;

defined( 'ABSPATH' ) || exit;

final class Form {

	/** Render a full form for one section. */
	public static function render( $section ) {
		$sections = Settings_Schema::sections();
		if ( ! isset( $sections[ $section ] ) ) {
			return;
		}
		$values = Options::section( $section );

		echo '<form class="seo-form" data-seo-form data-section="' . esc_attr( $section ) . '" novalidate>';
		foreach ( $sections[ $section ]['fields'] as $field ) {
			$value = isset( $values[ $field['key'] ] ) ? $values[ $field['key'] ] : '';
			self::field( $field, $value );
		}
		self::footer();
		echo '</form>';
	}

	/** Render the per post type / taxonomy form. */
	public static function render_map( $section ) {
		$is_ct   = 'content_types' === $section;
		$objects = array();
		if ( $is_ct ) {
			foreach ( Options::post_types() as $slug ) {
				$objects[ $slug ] = get_post_type_object( $slug )->labels->name;
			}
		} else {
			foreach ( Options::taxonomies() as $slug ) {
				$objects[ $slug ] = get_taxonomy( $slug )->labels->name;
			}
		}

		echo '<form class="seo-form seo-form--map" data-seo-form data-section="' . esc_attr( $section ) . '" novalidate>';
		foreach ( $objects as $slug => $label ) {
			$values = $is_ct ? Options::post_type( $slug ) : Options::taxonomy( $slug );
			echo '<details class="seo-group"' . ( 1 === count( $objects ) ? ' open' : '' ) . '>';
			echo '<summary class="seo-group__title">' . esc_html( $label ) . ' <code>' . esc_html( $slug ) . '</code></summary>';
			echo '<div class="seo-group__body">';
			foreach ( Settings_Schema::map_fields( $section, $slug ) as $field ) {
				$field['key'] = $slug . '[' . $field['key'] . ']';
				$plain        = substr( $field['key'], strlen( $slug ) + 1, -1 );
				self::field( $field, isset( $values[ $plain ] ) ? $values[ $plain ] : '' );
			}
			echo '</div></details>';
		}
		self::footer();
		echo '</form>';
	}

	public static function footer() {
		echo '<div class="seo-form__footer">';
		echo '<button type="submit" class="seo-button seo-button--primary">' . esc_html__( 'Save changes', 'seo-suite' ) . '</button>';
		echo '<span class="seo-form__status" role="status" aria-live="polite"></span>';
		echo '</div>';
	}

	/** Render one schema field by section/key (used by the setup wizard). */
	public static function field_for( $section, $key ) {
		$field = Settings_Schema::field( $section, $key );
		if ( ! $field ) {
			return;
		}
		echo '<div data-wsection="' . esc_attr( $section ) . '">';
		self::field( $field, Options::get( $section, $key, '' ) );
		echo '</div>';
	}

	/** Render a single field row. */
	public static function field( array $field, $value ) {
		$key   = $field['key'];
		$id    = 'seo-field-' . trim( preg_replace( '/[^a-z0-9_-]+/i', '-', $key ), '-' );
		$type  = $field['type'];
		$help  = ! empty( $field['help'] ) ? '<p class="seo-field__help" id="' . esc_attr( $id ) . '-help">' . esc_html( $field['help'] ) . '</p>' : '';
		$descr = $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';

		if ( 'toggle' === $type ) {
			echo '<div class="seo-field seo-field--toggle">';
			echo '<label class="seo-toggle" for="' . esc_attr( $id ) . '">';
			echo '<input type="checkbox" role="switch" class="seo-toggle__input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" value="1"' . checked( (bool) $value, true, false ) . $descr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span class="seo-toggle__track" aria-hidden="true"></span>';
			echo '<span class="seo-toggle__label">' . esc_html( $field['label'] ) . '</span>';
			echo '</label>';
			echo $help; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</div>';
			return;
		}

		echo '<div class="seo-field">';
		echo '<label class="seo-field__label" for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';

		switch ( $type ) {
			case 'select':
				echo '<select class="seo-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '"' . $descr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
				foreach ( $field['options'] as $opt_value => $opt_label ) {
					echo '<option value="' . esc_attr( $opt_value ) . '"' . selected( (string) $value, (string) $opt_value, false ) . '>' . esc_html( $opt_label ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</select>';
				break;

			case 'textarea':
			case 'template_area':
				echo '<textarea class="seo-input" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '"' . $descr . '>' . esc_textarea( (string) $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'number':
				$min = isset( $field['min'] ) ? ' min="' . (int) $field['min'] . '"' : '';
				$max = isset( $field['max'] ) ? ' max="' . (int) $field['max'] . '"' : '';
				echo '<input type="number" class="seo-input seo-input--short" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '"' . $min . $max . $descr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'url':
			case 'email':
				echo '<input type="' . esc_attr( 'url' === $type ? 'url' : 'email' ) . '" class="seo-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '"' . $descr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'template':
			case 'text':
			default:
				echo '<input type="text" class="seo-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '"' . $descr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		echo $help; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
	}
}
