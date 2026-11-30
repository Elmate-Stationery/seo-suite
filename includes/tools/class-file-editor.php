<?php
/**
 * Edit robots.txt and .htaccess from the Tools page.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Tools;

defined( 'ABSPATH' ) || exit;

final class File_Editor {

	public static function allowed() {
		return ! ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) && ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
	}

	private static function path( $which ) {
		return trailingslashit( ABSPATH ) . ( 'robots' === $which ? 'robots.txt' : '.htaccess' );
	}

	public static function is_apache() {
		global $is_apache;
		return ! empty( $is_apache );
	}

	public static function read( $which ) {
		$path   = self::path( $which );
		$exists = file_exists( $path );
		$out    = array(
			'file'     => 'robots' === $which ? 'robots.txt' : '.htaccess',
			'exists'   => $exists,
			'writable' => $exists ? is_writable( $path ) : is_writable( dirname( $path ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			'allowed'  => self::allowed() && ( 'robots' === $which || self::is_apache() ),
			'virtual'  => false,
			'content'  => '',
		);
		if ( $exists ) {
			$out['content'] = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		} elseif ( 'robots' === $which ) {
			$default        = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
			$out['content'] = (string) apply_filters( 'robots_txt', $default, get_option( 'blog_public' ) );
			$out['virtual'] = true;
		}
		return $out;
	}

	/** @return true|\WP_Error */
	public static function write( $which, $content ) {
		if ( ! self::allowed() ) {
			return new \WP_Error( 'seo_suite_file_locked', __( 'File editing is disabled on this site.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		if ( 'htaccess' === $which && ! self::is_apache() ) {
			return new \WP_Error( 'seo_suite_not_apache', __( 'This server does not use Apache, so .htaccess is not editable here.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$content = str_replace( "\r\n", "\n", (string) $content );
		$path    = self::path( $which );

		if ( 'htaccess' === $which ) {
			if ( false === strpos( $content, '# BEGIN WordPress' ) ) {
				return new \WP_Error( 'seo_suite_htaccess_unsafe', __( 'Refusing to save: the WordPress rewrite block is missing, which would break your site.', 'seo-suite' ), array( 'status' => 400 ) );
			}
			if ( file_exists( $path ) ) {
				copy( $path, $path . '.seo-suite-backup' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		$ok = file_put_contents( $path, $content, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $ok ) {
			return new \WP_Error( 'seo_suite_write_failed', __( 'The file could not be written. Check file permissions.', 'seo-suite' ), array( 'status' => 500 ) );
		}
		return true;
	}

	/** Delete the physical robots.txt so WordPress serves its virtual one again. */
	public static function reset_robots() {
		$path = self::path( 'robots' );
		if ( file_exists( $path ) && self::allowed() ) {
			return wp_delete_file( $path ) || true;
		}
		return true;
	}
}
