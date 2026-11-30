<?php
/**
 * WordPress dashboard widget: SEO score overview.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

use SEO_Suite\Capabilities;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class Dashboard_Widget {

	public function register() {
		add_action( 'wp_dashboard_setup', array( $this, 'add' ) );
	}

	public function add() {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			return;
		}
		wp_enqueue_style( 'seo-suite-metabox', SEO_SUITE_URL . 'assets/css/metabox.css', array(), SEO_SUITE_VERSION );
		wp_add_dashboard_widget( 'seo-suite-overview', esc_html__( 'SEO Suite overview', 'seo-suite' ), array( $this, 'render' ) );
	}

	/** @return array<string,int> */
	private function counts() {
		global $wpdb;
		$types = Options::post_types();
		if ( ! $types ) {
			return array();
		}
		$ph   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql  = "SELECT CASE WHEN pm.meta_value IS NULL OR pm.meta_value = '' THEN 'none' WHEN pm.meta_value + 0 > 70 THEN 'good' WHEN pm.meta_value + 0 > 40 THEN 'ok' ELSE 'bad' END AS rating, COUNT(*) AS c
			FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_seo_seo_score'
			WHERE p.post_status = 'publish' AND p.post_type IN ({$ph}) GROUP BY rating";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $types ), OBJECT_K );
		$out  = array( 'good' => 0, 'ok' => 0, 'bad' => 0, 'none' => 0 );
		foreach ( (array) $rows as $rating => $row ) {
			$out[ $rating ] = (int) $row->c;
		}
		return $out;
	}

	public function render() {
		$c      = $this->counts();
		$alerts = Alerts::get();
		$labels = array(
			'good' => __( 'Good', 'seo-suite' ),
			'ok'   => __( 'OK', 'seo-suite' ),
			'bad'  => __( 'Needs improvement', 'seo-suite' ),
			'none' => __( 'Not analyzed', 'seo-suite' ),
		);
		echo '<ul style="margin:0 0 12px">';
		foreach ( $labels as $k => $label ) {
			echo '<li><span class="seo-dot seo-dot--' . esc_attr( $k ) . '"></span>' . esc_html( $label ) . ': <strong>' . esc_html( number_format_i18n( isset( $c[ $k ] ) ? $c[ $k ] : 0 ) ) . '</strong></li>';
		}
		echo '</ul>';
		if ( \SEO_Suite\AI\Gsc::configured() && \SEO_Suite\Database::all_tables_exist() ) {
			$o = \SEO_Suite\Evidence\Index_Status::overview( '', 1, 1 );
			$l = \SEO_Suite\Evidence\Index_Status::labels();
			echo '<p><strong>' . esc_html__( 'Google index (checked pages):', 'seo-suite' ) . '</strong> ';
			$parts = array();
			foreach ( $o['counts'] as $k => $n ) {
				$parts[] = ( isset( $l[ $k ] ) ? $l[ $k ] : __( 'Not checked yet', 'seo-suite' ) ) . ': ' . number_format_i18n( $n );
			}
			echo esc_html( $parts ? implode( ', ', $parts ) : __( 'No data yet', 'seo-suite' ) ) . '</p>';
		}
		if ( $alerts ) {
			echo '<p><strong>' . esc_html( sprintf( /* translators: %d: count. */ _n( '%d item needs your attention', '%d items need your attention', count( $alerts ), 'seo-suite' ), count( $alerts ) ) ) . '</strong> &ndash; <a href="' . esc_url( Menu::url( 'general', array( 'tab' => 'alerts' ) ) ) . '">' . esc_html__( 'Open alert center', 'seo-suite' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html__( 'No problems found.', 'seo-suite' ) . '</p>';
		}
		echo '<p><a class="button" href="' . esc_url( Menu::url( 'general' ) ) . '">' . esc_html__( 'Open SEO Suite', 'seo-suite' ) . '</a></p>';
	}
}
