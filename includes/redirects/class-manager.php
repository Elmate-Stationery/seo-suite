<?php
/**
 * Applies redirects, creates them when URLs change and logs 404 errors.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Redirects;

use SEO_Suite\Capabilities;
use SEO_Suite\Database;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Manager {

	/** @var array<int,string> Old term links captured before an update. */
	private $old_term_links = array();

	public function register() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 0 );
		add_action( 'template_redirect', array( $this, 'log_404' ), 9999 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		add_action( 'edit_term', array( $this, 'before_term_update' ), 10, 3 );
		add_action( 'edited_term', array( $this, 'after_term_update' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'undo_notice' ) );
		add_action( 'admin_post_seo_suite_undo_redirect', array( $this, 'undo' ) );
	}

	/* Matching ------------------------------------------------------------- */

	private function request_parts() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$base = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( $base && 0 === strpos( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		return array( '' === $path ? '/' : $path, (string) wp_parse_url( $uri, PHP_URL_QUERY ) );
	}

	public function maybe_redirect() {
		if ( is_admin() || is_preview() || is_customize_preview() ) {
			return;
		}
		list( $path, $query ) = $this->request_parts();
		$norm = Store::normalize( $path );

		$candidates = array( $norm );
		if ( '' !== $query ) {
			$candidates[] = $norm . '?' . $query;
		}
		$row = Store::find_plain( $candidates );

		if ( ! $row ) {
			$full = $path . ( '' !== $query ? '?' . $query : '' );
			foreach ( Store::active_regex() as $r ) {
				$pattern = '@' . str_replace( '@', '\@', $r['origin'] ) . '@i';
				if ( @preg_match( $pattern, $full, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					$r['target'] = in_array( (int) $r['type'], array( 410, 451 ), true ) ? '' : preg_replace( $pattern, $r['target'], $full, 1 );
					$row         = $r;
					break;
				}
			}
		}
		if ( ! $row ) {
			return;
		}

		$type = (int) $row['type'];
		Store::hit( (int) $row['id'] );

		if ( in_array( $type, array( 410, 451 ), true ) ) {
			status_header( $type );
			nocache_headers();
			header( 'X-Robots-Tag: noindex' );
			wp_die(
				esc_html( 410 === $type ? __( 'This content has been permanently removed.', 'seo-suite' ) : __( 'This content is unavailable for legal reasons.', 'seo-suite' ) ),
				esc_html( (string) $type ),
				array( 'response' => $type )
			);
		}

		$target = $row['target'];
		if ( 0 === strpos( $target, '/' ) && 0 !== strpos( $target, '//' ) ) {
			$target = home_url( $target );
		}
		if ( Store::normalize( (string) wp_parse_url( $target, PHP_URL_PATH ) ) === $norm && ! wp_parse_url( $target, PHP_URL_QUERY ) && wp_parse_url( $target, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return; // Would loop.
		}
		wp_redirect( $target, $type, 'SEO Suite' ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	/* 404 log -------------------------------------------------------------- */

	public function log_404() {
		if ( ! is_404() || ! Options::get( 'redirects', 'log_404', true ) || is_admin() ) {
			return;
		}
		global $wpdb;
		list( $path, $query ) = $this->request_parts();
		$url = mb_substr( $path . ( '' !== $query ? '?' . $query : '' ), 0, 191 );
		if ( preg_match( '#^/(wp-content|wp-includes|wp-admin)/#', $url ) ) {
			return;
		}
		$t       = Database::table( '404_logs' );
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( mb_substr( wp_unslash( $_SERVER['HTTP_REFERER'] ), 0, 500 ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$now     = current_time( 'mysql', true );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE url = %s LIMIT 1", $url ) );
		if ( $id ) {
			$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET hits = hits + 1, last_seen_at = %s, referrer = IF(%s <> '', %s, referrer) WHERE id = %d", $now, $referer, $referer, $id ) );
		} else {
			$wpdb->insert( $t, array( 'url' => $url, 'referrer' => $referer, 'hits' => 1, 'first_seen_at' => $now, 'last_seen_at' => $now ) );
		}
		// phpcs:enable
	}

	/* Automatic redirects -------------------------------------------------- */

	private function create_auto( $old_url, $new_url ) {
		$old = Store::to_path( $old_url );
		$new = Store::to_path( $new_url );
		if ( Store::normalize( $old ) === Store::normalize( $new ) ) {
			return;
		}
		global $wpdb;
		$old_norm = Store::normalize( (string) wp_parse_url( $old, PHP_URL_PATH ) );
		$new_norm = Store::normalize( (string) wp_parse_url( $new, PHP_URL_PATH ) );

		// Remove a redirect that would now loop and re-point chains.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->delete( Store::table(), array( 'origin' => $new_norm, 'format' => 'plain' ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . Store::table() . '` SET target = %s WHERE format = %s AND target = %s', $new, 'plain', $old ) );
		// phpcs:enable

		$created = Store::create( array( 'origin' => $old_norm, 'target' => $new, 'type' => 301, 'format' => 'plain' ) );
		if ( $created && ! is_wp_error( $created ) && is_user_logged_in() ) {
			set_transient(
				'seo_suite_undo_' . get_current_user_id(),
				array( 'id' => (int) $created['id'], 'old' => $old_norm, 'new' => $new ),
				5 * MINUTE_IN_SECONDS
			);
		}
	}

	public function on_post_updated( $post_id, $after, $before ) {
		if ( ! Options::get( 'redirects', 'auto_slug_redirect', true ) || 'publish' !== $before->post_status || 'publish' !== $after->post_status ) {
			return;
		}
		if ( ! in_array( $after->post_type, Options::post_types(), true ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( $before->post_name === $after->post_name && $before->post_parent === $after->post_parent ) {
			return;
		}
		$old = get_permalink( $before );
		$new = get_permalink( $after );
		if ( $old && $new ) {
			$this->create_auto( $old, $new );
		}
	}

	public function before_term_update( $term_id, $tt_id, $taxonomy ) {
		$link = get_term_link( (int) $term_id, $taxonomy );
		if ( ! is_wp_error( $link ) ) {
			$this->old_term_links[ $term_id ] = $link;
		}
	}

	public function after_term_update( $term_id, $tt_id, $taxonomy ) {
		if ( ! Options::get( 'redirects', 'auto_slug_redirect', true ) || empty( $this->old_term_links[ $term_id ] ) || ! in_array( $taxonomy, Options::taxonomies(), true ) ) {
			return;
		}
		$new = get_term_link( (int) $term_id, $taxonomy );
		if ( ! is_wp_error( $new ) ) {
			$this->create_auto( $this->old_term_links[ $term_id ], $new );
		}
	}

	/* Undo ----------------------------------------------------------------- */

	public function undo_notice() {
		if ( ! current_user_can( Capabilities::REDIRECTS ) ) {
			return;
		}
		$data = get_transient( 'seo_suite_undo_' . get_current_user_id() );
		if ( ! $data ) {
			return;
		}
		delete_transient( 'seo_suite_undo_' . get_current_user_id() );
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=seo_suite_undo_redirect&id=' . (int) $data['id'] ), 'seo_suite_undo_' . (int) $data['id'] );
		echo '<div class="notice notice-info is-dismissible"><p>' . sprintf(
			/* translators: 1: old URL, 2: new URL, 3: undo link. */
			esc_html__( 'SEO Suite created a redirect from %1$s to %2$s. %3$s', 'seo-suite' ),
			'<code>' . esc_html( $data['old'] ) . '</code>',
			'<code>' . esc_html( $data['new'] ) . '</code>',
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Undo', 'seo-suite' ) . '</a>'
		) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public function undo() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'seo_suite_undo_' . $id );
		if ( ! current_user_can( Capabilities::REDIRECTS ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'seo-suite' ) );
		}
		Store::delete( $id );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
