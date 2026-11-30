<?php
/**
 * SEO fields on user profiles: author archive title, description, indexing and social profiles.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Editor;

use SEO_Suite\Capabilities;
use SEO_Suite\Meta;

defined( 'ABSPATH' ) || exit;

final class User_Fields {

	const NONCE = 'seo_suite_user';

	public function register() {
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
		add_action( 'personal_options_update', array( $this, 'save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
	}

	private function row( $label, $html, $help = '' ) {
		echo '<tr><th><label>' . esc_html( $label ) . '</label></th><td>' . $html . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public function render( $user ) {
		if ( ! $user instanceof \WP_User || ! user_can( $user, 'edit_posts' ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$m    = array();
		$keys = array( 'title', 'metadesc', 'noindex', 'u_facebook', 'u_twitter', 'u_instagram', 'u_linkedin' );
		foreach ( $keys as $k ) {
			$m[ $k ] = Meta::user( $user->ID, $k );
		}
		$text = static function ( $key, $value, $type = 'text' ) {
			return '<input type="' . esc_attr( $type ) . '" class="regular-text" name="seo_suite_user[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" />';
		};

		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<h2>' . esc_html__( 'SEO Suite', 'seo-suite' ) . '</h2><table class="form-table" role="presentation"><tbody>';

		$this->row( __( 'Author archive SEO title', 'seo-suite' ), $text( 'title', $m['title'] ), __( 'Leave empty to use the default author title template.', 'seo-suite' ) );
		$this->row( __( 'Author archive meta description', 'seo-suite' ), '<textarea class="large-text" rows="3" name="seo_suite_user[metadesc]">' . esc_textarea( $m['metadesc'] ) . '</textarea>' );

		if ( current_user_can( Capabilities::ADVANCED ) ) {
			$sel = '<select name="seo_suite_user[noindex]">';
			foreach ( array( '' => __( 'Default (from Search appearance settings)', 'seo-suite' ), '2' => __( 'Yes', 'seo-suite' ), '1' => __( 'No, hide this author from search results and the sitemap', 'seo-suite' ) ) as $v => $l ) {
				$sel .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $m['noindex'], (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$sel .= '</select>';
			$this->row( __( 'Show author archive in search results?', 'seo-suite' ), $sel );
		}

		$this->row( __( 'Facebook profile URL', 'seo-suite' ), $text( 'u_facebook', $m['u_facebook'], 'url' ), __( 'Used in the author\'s structured data.', 'seo-suite' ) );
		$this->row( __( 'X / Twitter username', 'seo-suite' ), $text( 'u_twitter', $m['u_twitter'] ) );
		$this->row( __( 'Instagram profile URL', 'seo-suite' ), $text( 'u_instagram', $m['u_instagram'], 'url' ) );
		$this->row( __( 'LinkedIn profile URL', 'seo-suite' ), $text( 'u_linkedin', $m['u_linkedin'], 'url' ) );
		echo '</tbody></table>';
	}

	public function save( $user_id ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$input = isset( $_POST['seo_suite_user'] ) && is_array( $_POST['seo_suite_user'] ) ? wp_unslash( $_POST['seo_suite_user'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$keys  = array( 'title', 'metadesc', 'u_facebook', 'u_twitter', 'u_instagram', 'u_linkedin' );
		if ( current_user_can( Capabilities::ADVANCED ) ) {
			$keys[] = 'noindex';
		}
		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				Meta::set_user( $user_id, $key, $input[ $key ] );
			}
		}
	}
}
