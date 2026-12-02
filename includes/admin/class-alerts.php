<?php
/**
 * Site health alerts shown on the dashboard and alert center.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

use SEO_Suite\Database;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Alerts {

	/** Cheap count for the menu badge (no database table scans). */
	public static function badge_count() {
		$count = '0' === (string) get_option( 'blog_public' ) ? 1 : 0;
		$pause = \SEO_Suite\AI\Queue::paused();
		return $count + ( $pause && $pause['manual'] ? 1 : 0 );
	}

	/**
	 * @return array<int,array{level:string,title:string,message:string,action_label?:string,action_url?:string}>
	 */
	public static function get() {
		$alerts = array();

		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$alerts[] = array(
				'level'        => 'error',
				'title'        => __( 'Search engines are discouraged from indexing this site', 'seo-suite' ),
				'message'      => __( 'Your site asks search engines not to index it. Visitors from search will not find you until this is changed.', 'seo-suite' ),
				'action_label' => __( 'Open Reading settings', 'seo-suite' ),
				'action_url'   => admin_url( 'options-reading.php' ),
			);
		}

		$stop = \SEO_Suite\AI\Gate::stopped();
		if ( $stop ) {
			$alerts[] = array(
				'level'        => 'error',
				'title'        => __( 'The AI Agent is switched off', 'seo-suite' ),
				'message'      => '' !== $stop['why'] ? $stop['why'] : __( 'An administrator switched it off. No AI request is sent and no AI background work runs until it is switched on again.', 'seo-suite' ),
				'action_label' => __( 'Open AI Agent', 'seo-suite' ),
				'action_url'   => Menu::url( 'ai-agent' ),
			);
		}

		$pause = \SEO_Suite\AI\Queue::paused();
		if ( $pause && 'held' === $pause['reason'] ) {
			$alerts[] = array(
				'level'        => 'warning',
				'title'        => __( 'Background AI work is paused', 'seo-suite' ),
				'message'      => $pause['message'] . ' ' . __( 'It stays paused until someone resumes it.', 'seo-suite' ),
				'action_label' => __( 'Open AI Agent', 'seo-suite' ),
				'action_url'   => Menu::url( 'ai-agent' ),
			);
		} elseif ( $pause ) {
			$alerts[] = array(
				'level'        => $pause['manual'] ? 'error' : 'warning',
				'title'        => __( 'The AI Agent queue is paused', 'seo-suite' ),
				'message'      => $pause['message'] . ' ' . ( $pause['manual'] ? __( 'Pages stay in the queue until this is fixed.', 'seo-suite' ) : __( 'It will be tried again automatically.', 'seo-suite' ) ),
				'action_label' => __( 'Open AI Agent', 'seo-suite' ),
				'action_url'   => Menu::url( 'ai-agent' ),
			);
		}

		$open = Database::all_tables_exist() ? \SEO_Suite\Evidence\Alerts::open() : 0;
		if ( $open ) {
			$alerts[] = array(
				'level'        => 'warning',
				/* translators: %d: alerts */
				'title'        => sprintf( _n( '%d new SEO alert', '%d new SEO alerts', $open, 'seo-suite' ), $open ),
				'message'      => __( 'Something changed that is worth a look, for example the index status of a page.', 'seo-suite' ),
				'action_label' => __( 'Open alerts', 'seo-suite' ),
				'action_url'   => Menu::url( 'ai-agent', array( 'tab' => 'results' ) ),
			);
		}

		if ( ! Database::all_tables_exist() ) {
			$alerts[] = array(
				'level'        => 'error',
				'title'        => __( 'Some SEO Suite database tables are missing', 'seo-suite' ),
				'message'      => __( 'Features that store SEO data need these tables. Recreate them from the Tools page.', 'seo-suite' ),
				'action_label' => __( 'Go to Tools', 'seo-suite' ),
				'action_url'   => Menu::url( 'tools', array( 'tab' => 'database' ) ),
			);
		}

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$alerts[] = array(
				'level'        => 'warning',
				'title'        => __( 'Your permalinks are set to "Plain"', 'seo-suite' ),
				'message'      => __( 'Descriptive URLs are easier for people and search engines to understand.', 'seo-suite' ),
				'action_label' => __( 'Open Permalink settings', 'seo-suite' ),
				'action_url'   => admin_url( 'options-permalink.php' ),
			);
		}

		$basics = Options::section( 'site_basics' );
		$rep    = Options::section( 'site_representation' );
		if ( '' === $basics['site_name'] && '' === $rep['company_name'] ) {
			$alerts[] = array(
				'level'        => 'warning',
				'title'        => __( 'Tell search engines who you are', 'seo-suite' ),
				'message'      => __( 'Add a site name and your organization details so structured data can be completed.', 'seo-suite' ),
				'action_label' => __( 'Set up site representation', 'seo-suite' ),
				'action_url'   => Menu::url( 'settings', array( 'section' => 'site_representation' ) ),
			);
		}

		if ( Options::enabled( 'enable_schema' ) && 'company' === $rep['company_or_person'] && '' === $rep['company_logo'] ) {
			$alerts[] = array(
				'level'        => 'warning',
				'title'        => __( 'No organization logo set', 'seo-suite' ),
				'message'      => __( 'A logo lets search engines show your brand in knowledge panels.', 'seo-suite' ),
				'action_label' => __( 'Add a logo', 'seo-suite' ),
				'action_url'   => Menu::url( 'settings', array( 'section' => 'site_representation' ) ),
			);
		}

		if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
			$alerts[] = array(
				'level'   => 'warning',
				'title'   => __( 'Your PHP version is outdated', 'seo-suite' ),
				'message' => sprintf(
					/* translators: %s: PHP version. */
					__( 'You are running PHP %s. Newer versions are faster and receive security fixes.', 'seo-suite' ),
					PHP_VERSION
				),
			);
		}

		return $alerts;
	}

	public static function counts( array $alerts ) {
		$out = array(
			'error'   => 0,
			'warning' => 0,
		);
		foreach ( $alerts as $a ) {
			if ( isset( $out[ $a['level'] ] ) ) {
				++$out[ $a['level'] ];
			}
		}
		return $out;
	}
}
