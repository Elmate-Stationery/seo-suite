<?php
/**
 * Roles and capabilities.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Capabilities {

	const MANAGE    = 'seo_manage_options';
	const BULK      = 'seo_bulk_edit';
	const REDIRECTS = 'seo_manage_redirects';
	const ADVANCED  = 'seo_edit_advanced_meta';

	public static function all() {
		return array( self::MANAGE, self::BULK, self::REDIRECTS, self::ADVANCED );
	}

	public static function register() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all() as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		$content_caps = array(
			'read'                   => true,
			'upload_files'           => true,
			'edit_posts'             => true,
			'edit_pages'             => true,
			'edit_others_posts'      => true,
			'edit_others_pages'      => true,
			'edit_published_posts'   => true,
			'edit_published_pages'   => true,
			'publish_posts'          => true,
			'publish_pages'          => true,
			'manage_categories'      => true,
		);

		$manager = $content_caps;
		foreach ( self::all() as $cap ) {
			$manager[ $cap ] = true;
		}

		$editor = $content_caps;
		$editor[ self::BULK ]     = true;
		$editor[ self::ADVANCED ] = true;

		$roles = array(
			'seo_manager' => array( __( 'SEO Manager', 'seo-suite' ), $manager ),
			'seo_editor'  => array( __( 'SEO Editor', 'seo-suite' ), $editor ),
		);
		foreach ( $roles as $slug => $def ) {
			$role = get_role( $slug );
			if ( $role ) {
				// Keep existing users; just bring capabilities up to date.
				foreach ( $def[1] as $cap => $grant ) {
					$role->add_cap( $cap, $grant );
				}
			} else {
				add_role( $slug, $def[0], $def[1] );
			}
		}
	}

	public static function unregister() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all() as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
		remove_role( 'seo_manager' );
		remove_role( 'seo_editor' );
	}
}
