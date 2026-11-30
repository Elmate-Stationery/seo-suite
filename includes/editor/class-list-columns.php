<?php
/**
 * SEO columns, sorting and filters on post list screens.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Editor;

use SEO_Suite\Database;
use SEO_Suite\Meta;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

final class List_Columns {

	/** @var array<int,object>|null */
	private $link_cache = null;

	public function register() {
		foreach ( Options::post_types() as $pt ) {
			add_filter( "manage_{$pt}_posts_columns", array( $this, 'columns' ) );
			add_action( "manage_{$pt}_posts_custom_column", array( $this, 'cell' ), 10, 2 );
			add_filter( "manage_edit-{$pt}_sortable_columns", array( $this, 'sortable' ) );
		}
		add_action( 'restrict_manage_posts', array( $this, 'filters' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_query' ) );
		add_filter( 'posts_clauses', array( $this, 'orphaned_clauses' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets( $hook ) {
		if ( 'edit.php' === $hook ) {
			wp_enqueue_style( 'seo-suite-metabox', SEO_SUITE_URL . 'assets/css/metabox.css', array(), SEO_SUITE_VERSION );
		}
	}

	public static function rating( $score ) {
		if ( '' === $score || null === $score ) {
			return 'none';
		}
		$score = (int) $score;
		return $score > 70 ? 'good' : ( $score > 40 ? 'ok' : 'bad' );
	}

	public static function dot( $score ) {
		$labels = array(
			'good' => __( 'Good', 'seo-suite' ),
			'ok'   => __( 'OK', 'seo-suite' ),
			'bad'  => __( 'Needs improvement', 'seo-suite' ),
			'none' => __( 'Not analyzed', 'seo-suite' ),
		);
		$r = self::rating( $score );
		return '<span class="seo-dot seo-dot--' . esc_attr( $r ) . '" title="' . esc_attr( $labels[ $r ] ) . '"></span><span class="screen-reader-text">' . esc_html( $labels[ $r ] ) . '</span>';
	}

	public function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				if ( Options::enabled( 'enable_seo_analysis' ) ) {
					$new['seo-score'] = '<span title="' . esc_attr__( 'SEO score', 'seo-suite' ) . '">' . esc_html__( 'SEO', 'seo-suite' ) . '</span>';
				}
				if ( Options::enabled( 'enable_readability_analysis' ) ) {
					$new['seo-readability'] = '<span title="' . esc_attr__( 'Readability score', 'seo-suite' ) . '">' . esc_html__( 'Readability', 'seo-suite' ) . '</span>';
				}
				if ( Options::enabled( 'enable_inclusive_language' ) ) {
					$new['seo-inclusive'] = esc_html__( 'Inclusive', 'seo-suite' );
				}
				$new['seo-title']    = esc_html__( 'SEO title', 'seo-suite' );
				$new['seo-metadesc'] = esc_html__( 'Meta desc.', 'seo-suite' );
				$new['seo-focuskw']  = esc_html__( 'Keyphrase', 'seo-suite' );
				if ( Options::enabled( 'enable_text_link_counter' ) ) {
					$new['seo-links'] = '<span title="' . esc_attr__( 'Internal links out / in', 'seo-suite' ) . '">' . esc_html__( 'Links', 'seo-suite' ) . '</span>';
				}
			}
		}
		return $new;
	}

	public function sortable( $cols ) {
		$cols['seo-score']       = 'seo-score';
		$cols['seo-readability'] = 'seo-readability';
		return $cols;
	}

	private function links_for_page() {
		if ( null !== $this->link_cache ) {
			return $this->link_cache;
		}
		global $wp_query, $wpdb;
		$this->link_cache = array();
		$ids = $wp_query && ! empty( $wp_query->posts ) ? wp_list_pluck( $wp_query->posts, 'ID' ) : array();
		if ( $ids ) {
			$t            = Database::table( 'indexables' );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, link_count, incoming_link_count FROM `{$t}` WHERE object_type = 'post' AND object_id IN ({$placeholders})", $ids ), OBJECT_K );
			$this->link_cache = $rows ? $rows : array();
		}
		return $this->link_cache;
	}

	public function cell( $column, $post_id ) {
		switch ( $column ) {
			case 'seo-score':
				echo self::dot( Meta::post( $post_id, 'seo_score', '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				break;
			case 'seo-readability':
				echo self::dot( Meta::post( $post_id, 'readability_score', '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				break;
			case 'seo-inclusive':
				echo self::dot( Meta::post( $post_id, 'inclusive_score', '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				break;
			case 'seo-title':
				echo esc_html( Meta::post( $post_id, 'title' ) );
				break;
			case 'seo-metadesc':
				echo esc_html( Meta::post( $post_id, 'metadesc' ) );
				break;
			case 'seo-focuskw':
				echo esc_html( Meta::post( $post_id, 'focuskw' ) );
				break;
			case 'seo-links':
				$rows = $this->links_for_page();
				if ( isset( $rows[ $post_id ] ) ) {
					echo esc_html( (int) $rows[ $post_id ]->link_count . ' / ' . (int) $rows[ $post_id ]->incoming_link_count );
				} else {
					echo '&ndash;';
				}
				break;
		}
	}

	public function filters( $post_type ) {
		if ( ! in_array( $post_type, Options::post_types(), true ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$seo   = isset( $_GET['seo_score_filter'] ) ? sanitize_key( wp_unslash( $_GET['seo_score_filter'] ) ) : '';
		$read  = isset( $_GET['seo_read_filter'] ) ? sanitize_key( wp_unslash( $_GET['seo_read_filter'] ) ) : '';
		$extra = isset( $_GET['seo_extra_filter'] ) ? sanitize_key( wp_unslash( $_GET['seo_extra_filter'] ) ) : '';
		// phpcs:enable
		$ratings = array(
			''     => '',
			'good' => __( 'Good', 'seo-suite' ),
			'ok'   => __( 'OK', 'seo-suite' ),
			'bad'  => __( 'Needs improvement', 'seo-suite' ),
			'none' => __( 'Not analyzed', 'seo-suite' ),
		);
		if ( Options::enabled( 'enable_seo_analysis' ) ) {
			$ratings[''] = __( 'All SEO scores', 'seo-suite' );
			$this->select( 'seo_score_filter', $ratings, $seo );
		}
		if ( Options::enabled( 'enable_readability_analysis' ) ) {
			$ratings[''] = __( 'All readability scores', 'seo-suite' );
			$this->select( 'seo_read_filter', $ratings, $read );
		}
		$extras = array( '' => __( 'All SEO content', 'seo-suite' ) );
		if ( Options::enabled( 'enable_cornerstone_content' ) ) {
			$extras['cornerstone'] = __( 'Cornerstone content', 'seo-suite' );
		}
		if ( Options::enabled( 'enable_text_link_counter' ) ) {
			$extras['orphaned'] = __( 'Orphaned content', 'seo-suite' );
		}
		if ( count( $extras ) > 1 ) {
			$this->select( 'seo_extra_filter', $extras, $extra );
		}
	}

	private function select( $name, array $options, $current ) {
		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $current, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select>';
	}

	private function score_clause( $key, $rating ) {
		$meta_key = Meta::PREFIX . $key;
		switch ( $rating ) {
			case 'good':
				return array( 'key' => $meta_key, 'value' => 71, 'type' => 'NUMERIC', 'compare' => '>=' );
			case 'ok':
				return array( 'key' => $meta_key, 'value' => array( 41, 70 ), 'type' => 'NUMERIC', 'compare' => 'BETWEEN' );
			case 'bad':
				return array( 'key' => $meta_key, 'value' => array( 1, 40 ), 'type' => 'NUMERIC', 'compare' => 'BETWEEN' );
			case 'none':
				return array( 'key' => $meta_key, 'compare' => 'NOT EXISTS' );
		}
		return null;
	}

	public function apply_query( $query ) {
		global $pagenow;
		if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$seo     = isset( $_GET['seo_score_filter'] ) ? sanitize_key( wp_unslash( $_GET['seo_score_filter'] ) ) : '';
		$read    = isset( $_GET['seo_read_filter'] ) ? sanitize_key( wp_unslash( $_GET['seo_read_filter'] ) ) : '';
		$extra   = isset( $_GET['seo_extra_filter'] ) ? sanitize_key( wp_unslash( $_GET['seo_extra_filter'] ) ) : '';
		$orderby = $query->get( 'orderby' );
		// phpcs:enable

		$meta = (array) $query->get( 'meta_query' );
		if ( $seo && $this->score_clause( 'seo_score', $seo ) ) {
			$meta[] = $this->score_clause( 'seo_score', $seo );
		}
		if ( $read && $this->score_clause( 'readability_score', $read ) ) {
			$meta[] = $this->score_clause( 'readability_score', $read );
		}
		if ( 'cornerstone' === $extra ) {
			$meta[] = array( 'key' => Meta::PREFIX . 'cornerstone', 'value' => '1' );
		}
		if ( $meta ) {
			$query->set( 'meta_query', $meta );
		}

		if ( 'seo-score' === $orderby || 'seo-readability' === $orderby ) {
			$key = 'seo-score' === $orderby ? 'seo_score' : 'readability_score';
			$query->set( 'meta_key', Meta::PREFIX . $key );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	/** Orphaned content: published posts nobody links to. */
	public function orphaned_clauses( $clauses, $query ) {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() ) {
			return $clauses;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $_GET['seo_extra_filter'] ) || 'orphaned' !== sanitize_key( wp_unslash( $_GET['seo_extra_filter'] ) ) ) {
			return $clauses;
		}
		global $wpdb;
		$t = Database::table( 'indexables' );
		$clauses['join']  .= " INNER JOIN `{$t}` seo_ix ON seo_ix.object_id = {$wpdb->posts}.ID AND seo_ix.object_type = 'post'";
		$clauses['where'] .= ' AND seo_ix.incoming_link_count = 0 AND seo_ix.is_public = 1 AND ' . $wpdb->posts . '.ID NOT IN (' . implode( ',', array_map( 'intval', \SEO_Suite\Indexables\Link_Check::not_orphans() ) ) . ')';
		return $clauses;
	}
}
