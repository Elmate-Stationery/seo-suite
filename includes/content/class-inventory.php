<?php
/**
 * How much text every page has, and what can be done about it.
 *
 * Counting never uses AI. A short page is only listed as short; length alone is never a reason to rewrite it.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Content;

use SEO_Suite\AI\Fingerprint;
use SEO_Suite\AI\Queue;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Store;
use SEO_Suite\AI\Term_Agent;
use SEO_Suite\Capabilities;
use SEO_Suite\Database;
use SEO_Suite\Evidence\Audit;
use SEO_Suite\Evidence\Changes;
use SEO_Suite\Evidence\Decisions;
use SEO_Suite\Evidence\Stability;
use SEO_Suite\Evidence\Stats;
use SEO_Suite\Evidence\Urls;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Redirects\Store as Redirects;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Inventory {

	const CLASSES = array( 'empty', 'short', 'improve', 'unknown', 'excluded', 'ok' );
	const CURSOR  = 'seo_suite_inventory';

	private static $dirty = array();

	public function register() {
		add_action( 'save_post', array( $this, 'on_post' ), 130 );
		add_action( 'saved_term', array( $this, 'on_term' ), 130, 3 );
		add_action( 'deleted_post', array( $this, 'gone_post' ) );
		add_action( 'delete_term', array( $this, 'gone_term' ) );
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 8 );
		add_action( 'seo_suite_evidence_hourly', array( __CLASS__, 'step' ) );
		add_action( 'seo_suite_evidence_daily', array( __CLASS__, 'restart' ) );
	}

	public function on_post( $id ) {
		self::$dirty[ 'post:' . (int) $id ] = true;
	}

	public function on_term( $id, $tt, $tax ) {
		if ( in_array( $tax, Options::taxonomies(), true ) ) {
			self::$dirty[ 'term:' . (int) $id ] = true;
		}
	}

	private static function forget( $type, $id ) {
		global $wpdb;
		$wpdb->delete( Database::table( 'item_state' ), array( 'object_type' => $type, 'object_id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public function gone_post( $id ) {
		unset( self::$dirty[ 'post:' . (int) $id ] );
		self::forget( 'post', $id );
	}

	public function gone_term( $id ) {
		unset( self::$dirty[ 'term:' . (int) $id ] );
		self::forget( 'term', $id );
	}

	public static function flush() {
		$d           = array_keys( self::$dirty );
		self::$dirty = array();
		foreach ( $d as $k ) {
			list( $t, $id ) = explode( ':', $k );
			self::update( $t, (int) $id );
		}
	}

	/* Judging ----------------------------------------------------------------- */

	/** Words a page of this kind is expected to have, only used to call it short. */
	public static function limit( $kind ) {
		$map = array( 'post' => 'words_post', 'page' => 'words_page', 'product' => 'words_product' );
		return max( 0, (int) Settings::get( isset( $map[ $kind ] ) ? $map[ $kind ] : 'words_post' ) );
	}

	/** Name of the builder that holds the text of a page, '' when it is plain content. */
	public static function builder( $post ) {
		$post = get_post( $post );
		$c    = (string) $post->post_content;
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) || get_post_meta( $post->ID, '_elementor_data', true ) ) {
			return 'Elementor';
		}
		foreach ( array( '_bricks_page_content_2' => 'Bricks', 'ct_builder_shortcodes' => 'Oxygen', '_oxygen_data' => 'Oxygen', '_breakdance_data' => 'Breakdance' ) as $k => $n ) {
			if ( get_post_meta( $post->ID, $k, true ) ) {
				return $n;
			}
		}
		if ( '1' === (string) get_post_meta( $post->ID, '_fl_builder_enabled', true ) ) {
			return 'Beaver Builder';
		}
		if ( 'on' === get_post_meta( $post->ID, '_et_pb_use_builder', true ) || false !== strpos( $c, '[et_pb_' ) ) {
			return 'Divi';
		}
		if ( false !== strpos( $c, '[vc_row' ) ) {
			return 'WPBakery';
		}
		if ( preg_match( '/<!-- wp:(uagb|kadence|generateblocks|stackable|spectra|divi|coblocks)\//', $c ) ) {
			return 'block plugin';
		}
		return (string) apply_filters( 'seo_suite_content_builder', '', $post );
	}

	/** Shortcodes or blocks whose text is only known when the page is shown. */
	public static function dynamic( $post ) {
		$c = (string) get_post( $post )->post_content;
		if ( preg_match( '/\[[a-z][a-z0-9_-]*(\s[^\]]*)?\/?\]/i', $c, $m ) && preg_match( '/' . get_shortcode_regex() . '/', $c ) ) {
			return 'shortcode';
		}
		// A shortcode of a switched-off plugin still has values in it.
		if ( preg_match( '/\[[a-z][a-z0-9_-]*\s+[a-z0-9_-]+=[^\]]*\]/i', $c ) ) {
			return 'shortcode';
		}
		if ( false === strpos( $c, '<!-- wp:' ) ) {
			return '';
		}
		$reg = \WP_Block_Type_Registry::get_instance();
		foreach ( self::blocks( parse_blocks( $c ) ) as $name ) {
			$t = $reg->get_registered( $name );
			if ( ! $t || ( $t->is_dynamic() && 0 !== strpos( $name, 'seo-suite/' ) && ! in_array( $name, array( 'core/heading', 'core/paragraph', 'core/image', 'core/gallery', 'core/cover', 'core/button', 'core/buttons', 'core/list', 'core/list-item', 'core/file', 'core/media-text', 'core/details', 'core/site-title', 'core/post-title', 'core/more', 'core/group', 'core/columns', 'core/column', 'core/footnotes' ), true ) ) ) {
				return 'block ' . $name;
			}
		}
		return '';
	}

	private static function blocks( array $blocks ) {
		$out = array();
		foreach ( $blocks as $b ) {
			if ( ! empty( $b['blockName'] ) ) {
				$out[] = $b['blockName'];
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$out = array_merge( $out, self::blocks( $b['innerBlocks'] ) );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Pages that exist for a function, not to be read. */
	public static function functional( $post ) {
		$post = get_post( $post );
		$id   = (int) $post->ID;
		if ( (int) get_option( 'page_for_posts' ) === $id ) {
			return __( 'Page that lists the posts', 'seo-suite' );
		}
		foreach ( array( 'cart', 'checkout', 'myaccount', 'shop', 'terms' ) as $k ) {
			if ( $id && (int) get_option( 'woocommerce_' . $k . '_page_id' ) === $id ) {
				/* translators: %s: page role */
				return sprintf( __( 'Shop system page (%s)', 'seo-suite' ), $k );
			}
		}
		return (string) apply_filters( 'seo_suite_functional_page', '', $post );
	}

	/** Pages a machine must not write: legal and contact pages. */
	public static function sensitive( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'page' !== $post->post_type ) {
			return '';
		}
		if ( (int) get_option( 'wp_page_for_privacy_policy' ) === (int) $post->ID || (int) get_option( 'woocommerce_terms_page_id' ) === (int) $post->ID ) {
			return 'legal';
		}
		$t = ' ' . mb_strtolower( $post->post_title . ' ' . str_replace( '-', ' ', $post->post_name ) ) . ' ';
		if ( preg_match( '/(privacy|cookie|terms|conditions|legal|disclaimer|refund|return policy|imprint|impressum|gdpr|datenschutz|agb|mentions légales|warranty|গোপনীয়তা|শর্তাবলী)/u', $t ) ) {
			return 'legal';
		}
		return preg_match( '/ (contact|contact us|kontakt|contacto|যোগাযোগ) /u', $t ) ? 'contact' : '';
	}

	/** Why a page is left out, '' when it belongs in the list. */
	public static function excluded( $type, $id ) {
		$s = Stability::state( $type, $id );
		if ( $s && (int) $s['excluded'] ) {
			return __( 'Left out by a person', 'seo-suite' );
		}
		if ( 'post' === $type ) {
			$post = get_post( $id );
			if ( '' !== (string) $post->post_password ) {
				return __( 'Password protected', 'seo-suite' );
			}
			$f = self::functional( $post );
			if ( '' !== $f ) {
				return $f;
			}
			$ctx = Context::for_post( $post );
		} else {
			$term = get_term( $id );
			$ctx  = Context::for_term( $term );
		}
		$robots = Meta_Resolver::robots( $ctx );
		if ( empty( $robots['index'] ) ) {
			return __( 'Hidden from search engines (noindex)', 'seo-suite' );
		}
		$url = Urls::of( $type, $id );
		$can = (string) ( 'post' === $type ? Meta::post( $id, 'canonical' ) : Meta::term( $id, 'canonical' ) );
		if ( '' !== $can && ! Urls::same( $can, $url ) ) {
			return __( 'Its canonical address is another page', 'seo-suite' );
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '' !== trim( $path, '/' ) && Redirects::find_plain( array( Redirects::normalize( Redirects::to_path( $url ) ) ) ) ) {
			return __( 'Redirected', 'seo-suite' );
		}
		return '';
	}

	/** SEO fields without a value: t title, d description, k keyphrase. */
	private static function missing( $type, $id ) {
		$out = '';
		foreach ( array( 't' => 'title', 'd' => 'metadesc', 'k' => 'focuskw' ) as $c => $k ) {
			$v    = 'post' === $type ? Meta::post( $id, $k ) : Meta::term( $id, $k );
			$out .= '' === trim( (string) $v ) ? $c : '';
		}
		return $out;
	}

	/**
	 * Judge one page.
	 *
	 * @return array{words:int,class:string,info:array}|null Null when it is not a public page.
	 */
	public static function judge( $type, $id ) {
		if ( 'post' === $type ) {
			$post = get_post( $id );
			if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, Options::post_types(), true ) ) {
				return null;
			}
			$text  = Fingerprint::text( $post ) . ( 'product' === $post->post_type ? ' ' . Text::plain( $post->post_excerpt ) : '' );
			$limit = self::limit( $post->post_type );
		} else {
			$term = get_term( $id );
			if ( ! $term || is_wp_error( $term ) || ! in_array( $term->taxonomy, Options::taxonomies(), true ) || ! (int) $term->count ) {
				return null;
			}
			$text  = Text::plain( $term->description );
			$limit = max( 0, (int) Settings::get( 'words_term' ) );
		}
		$words = Text::count_words( $text );
		$info  = array( 'missing' => self::missing( $type, $id ), 'limit' => $limit );
		$why   = self::excluded( $type, $id );
		if ( '' !== $why ) {
			return array( 'words' => $words, 'class' => 'excluded', 'info' => $info + array( 'why' => $why ) );
		}
		if ( 'post' === $type ) {
			$info['builder'] = self::builder( $post );
			$info['dynamic'] = '' === $info['builder'] ? self::dynamic( $post ) : '';
			$info['no_ai']   = self::sensitive( $post );
			$info            = array_filter( $info, static function ( $v ) {
				return '' !== $v;
			} );
		}
		$ev = self::evidence( $type, $id );
		if ( $words >= $limit ) {
			return array( 'words' => $words, 'class' => $ev ? 'improve' : 'ok', 'info' => $info + ( $ev ? array( 'evidence' => $ev ) : array() ) );
		}
		if ( $ev ) {
			$info['evidence'] = $ev;
		}
		if ( ! empty( $info['builder'] ) || ! empty( $info['dynamic'] ) ) {
			return array( 'words' => $words, 'class' => 'unknown', 'info' => $info );
		}
		return array( 'words' => $words, 'class' => 0 === $words ? 'empty' : 'short', 'info' => $info );
	}

	/** Search Console figures that say a page could do better. Null without data. */
	private static function evidence( $type, $id ) {
		static $all = null;
		if ( null === $all ) {
			list( $s, $e ) = Stats::window( 90 );
			$all           = Stats::covers( $s, $e ) ? Stats::objects( $s, $e ) : array();
			$all           = is_wp_error( $all ) ? array() : $all;
		}
		$k = $type . ':' . $id;
		if ( ! isset( $all[ $k ] ) || $all[ $k ]['impressions'] < 200 || $all[ $k ]['position'] > 30 ) {
			return null;
		}
		$o   = $all[ $k ];
		$ctr = $o['impressions'] ? $o['clicks'] / $o['impressions'] : 0;
		$exp = (float) Stats::expected_ctr( $o['position'] );
		$why = '';
		if ( $o['position'] > 5 ) {
			$why = 'position';
		} elseif ( $exp > 0 && $ctr < 0.5 * $exp ) {
			$why = 'ctr';
		}
		return '' === $why ? null : array( 'why' => $why, 'impressions' => (int) $o['impressions'], 'clicks' => (int) $o['clicks'], 'position' => round( $o['position'], 1 ), 'days' => 90 );
	}

	public static function update( $type, $id ) {
		$j = self::judge( $type, $id );
		if ( ! $j ) {
			$s = Stability::state( $type, $id );
			if ( $s && '' !== $s['content_class'] ) {
				Stability::save( $type, $id, array( 'content_class' => '', 'words' => null, 'content_info' => null ) );
			}
			return '';
		}
		Stability::save( $type, $id, array( 'words' => $j['words'], 'content_class' => $j['class'], 'content_info' => wp_json_encode( $j['info'] ) ) );
		return $j['class'];
	}

	/* Going through the site ---------------------------------------------------- */

	public static function restart() {
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return;
		}
		update_option( self::CURSOR, array( 'post' => 0, 'term' => 0, 'done' => 0, 'started' => time() ), false );
		self::step();
	}

	/** One slice. @return array{done:bool} */
	public static function step( $limit = 300 ) {
		global $wpdb;
		if ( \SEO_Suite\AI\Gate::stopped() ) {
			return array( 'done' => false, 'off' => true );
		}
		$c = get_option( self::CURSOR );
		if ( ! is_array( $c ) ) {
			$c = array( 'post' => 0, 'term' => 0, 'done' => 0, 'started' => time() );
		}
		if ( ! empty( $c['done'] ) ) {
			return array( 'done' => true );
		}
		$t0    = microtime( true );
		$types = Options::post_types();
		$in    = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";
		// phpcs:ignore WordPress.DB
		$ids = $types ? $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$in}) ORDER BY ID LIMIT %d", $c['post'], $limit ) ) : array();
		foreach ( $ids as $id ) {
			self::update( 'post', (int) $id );
			$c['post'] = (int) $id;
			if ( microtime( true ) - $t0 > 15 ) {
				break;
			}
		}
		if ( ! $ids ) {
			$tax = Options::taxonomies();
			$in  = "'" . implode( "','", array_map( 'esc_sql', $tax ) ) . "'";
			// phpcs:ignore WordPress.DB
			$ids = $tax ? $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_id > %d AND taxonomy IN ({$in}) ORDER BY term_id LIMIT %d", $c['term'], $limit ) ) : array();
			foreach ( $ids as $id ) {
				self::update( 'term', (int) $id );
				$c['term'] = (int) $id;
			}
			if ( ! $ids ) {
				$c['done'] = time();
			}
		}
		update_option( self::CURSOR, $c, false );
		return array( 'done' => ! empty( $c['done'] ) );
	}

	/* Reading ------------------------------------------------------------------- */

	private static function from() {
		global $wpdb;
		$t = Database::table( 'item_state' );
		return "FROM `{$t}` s LEFT JOIN {$wpdb->posts} p ON s.object_type = 'post' AND p.ID = s.object_id LEFT JOIN {$wpdb->term_taxonomy} tt ON s.object_type = 'term' AND tt.term_id = s.object_id LEFT JOIN {$wpdb->terms} te ON te.term_id = tt.term_id WHERE s.content_class <> '' AND ( p.ID IS NOT NULL OR te.term_id IS NOT NULL )";
	}

	/** @param array $f class, kind (post type or taxonomy), missing (t|d|k|any), s, sort. */
	public static function search( array $f, $page = 1, $per = 50 ) {
		global $wpdb;
		$f += array( 'class' => '', 'kind' => '', 'missing' => '', 's' => '', 'sort' => '' );
		$w  = '';
		if ( '' !== $f['kind'] ) {
			$w .= $wpdb->prepare( ' AND ( p.post_type = %s OR tt.taxonomy = %s )', $f['kind'], $f['kind'] );
		}
		if ( '' !== $f['s'] ) {
			$l  = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$w .= $wpdb->prepare( ' AND ( p.post_title LIKE %s OR te.name LIKE %s )', $l, $l );
		}
		if ( 'any' === $f['missing'] ) {
			$w .= " AND s.content_info NOT LIKE '%\"missing\":\"\"%'";
		} elseif ( in_array( $f['missing'], array( 't', 'd', 'k' ), true ) ) {
			$w .= $wpdb->prepare( ' AND s.content_info REGEXP %s', '"missing":"[a-z]*' . $f['missing'] );
		}
		$from   = self::from();
		$counts = array_fill_keys( self::CLASSES, 0 );
		// phpcs:disable WordPress.DB
		foreach ( (array) $wpdb->get_results( "SELECT s.content_class c, COUNT(*) n {$from}{$w} GROUP BY s.content_class", ARRAY_A ) as $r ) {
			$counts[ $r['c'] ] = (int) $r['n'];
		}
		$missing = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}{$w} AND s.content_class <> 'excluded' AND s.content_info NOT LIKE '%\"missing\":\"\"%'" );
		if ( 'missing' === $f['class'] ) {
			$w .= " AND s.content_class <> 'excluded' AND s.content_info NOT LIKE '%\"missing\":\"\"%'";
		} elseif ( in_array( $f['class'], self::CLASSES, true ) ) {
			$w .= $wpdb->prepare( ' AND s.content_class = %s', $f['class'] );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}{$w}" );
		$order = 'title' === $f['sort'] ? 'COALESCE(p.post_title, te.name)' : 's.words';
		$rows  = (array) $wpdb->get_results( "SELECT s.*, COALESCE(p.post_type, tt.taxonomy) kind {$from}{$w} ORDER BY {$order} ASC, s.id ASC LIMIT " . (int) $per . ' OFFSET ' . ( max( 1, (int) $page ) - 1 ) * (int) $per, ARRAY_A );
		$kinds = (array) $wpdb->get_col( "SELECT DISTINCT COALESCE(p.post_type, tt.taxonomy) {$from}" );
		// phpcs:enable
		$c = get_option( self::CURSOR );
		return array(
			'items'   => array_map( array( __CLASS__, 'present' ), $rows ),
			'total'   => $total,
			'per'     => $per,
			'counts'  => $counts,
			'missing' => $missing,
			'kinds'   => $kinds,
			'done'    => is_array( $c ) && ! empty( $c['done'] ),
		);
	}

	public static function present( array $r ) {
		$type = $r['object_type'];
		$id   = (int) $r['object_id'];
		$info = (array) json_decode( (string) $r['content_info'], true );
		return Urls::describe( $type, $id ) + array(
			'type'     => $type,
			'id'       => $id,
			'words'    => (int) $r['words'],
			'class'    => $r['content_class'],
			'info'     => $info,
			'modes'    => Generator::modes( $type, $id ),
			'excluded' => (int) $r['excluded'],
			'can'      => Urls::can_edit( $type, $id ),
			'protect'  => (int) $r['protection'],
			'guard'    => isset( $r['protect_why'] ) ? (string) $r['protect_why'] : '',
			'job'      => Jobs::open_id( $type, $id ),
			'review'   => Store::open_id( $id, $type ),
			'claims'   => 'term' === $type ? Term_Watch::claims( $id ) : array(),
			'next'     => Decisions::of( $r ),
		);
	}

	/* What can be done without writing text ------------------------------------- */

	/**
	 * Leave out, hide, merge or delete one page. Each is an explicit decision of a person.
	 *
	 * @return true|\WP_Error
	 */
	public static function act( $type, $id, $action, array $a = array() ) {
		$no = static function ( $m, $s = 403 ) {
			return new \WP_Error( 'seo_suite_content', $m, array( 'status' => $s ) );
		};
		if ( ! Urls::can_edit( $type, $id ) ) {
			return $no( __( 'You may not edit this page.', 'seo-suite' ) );
		}
		if ( 'exclude' === $action || 'include' === $action ) {
			Stability::save( $type, $id, array( 'excluded' => 'exclude' === $action ? 1 : 0 ) );
			self::update( $type, $id );
			Audit::log( 'content_' . $action, '', $type, $id );
			return true;
		}
		if ( 'protect' === $action || 'unprotect' === $action ) {
			if ( ! current_user_can( Capabilities::MANAGE ) ) {
				return $no( __( 'You may not change the protection of pages.', 'seo-suite' ) );
			}
			$p = Stability::protection( $type, $id );
			if ( 'unprotect' === $action && 3 !== $p['level'] ) {
				/* translators: %s: reason */
				return $no( 2 === $p['level'] ? sprintf( __( 'This page is protected because of its results: %s. This ends by itself when the results change.', 'seo-suite' ), $p['why'] ) : __( 'This page was not protected by a person.', 'seo-suite' ), 400 );
			}
			Stability::set_by_hand( $type, $id, 'protect' === $action, isset( $a['reason'] ) ? $a['reason'] : '' );
			return true;
		}
		if ( 'seo' === $action ) {
			$ok = 'term' === $type ? Term_Agent::enqueue( $id ) : Queue::enqueue( $id, 'manual', array( 'fields' => array_values( array_intersect( array( 'seo_title', 'metadesc', 'focuskw' ), \SEO_Suite\AI\Optimizer::enabled_groups(), \SEO_Suite\AI\Optimizer::needs( $id ) ) ) ) );
			return $ok ? true : $no( __( 'The AI may not be used for this page (type, status or noindex).', 'seo-suite' ), 400 );
		}
		if ( in_array( $action, array( 'noindex', 'merge', 'trash' ), true ) ) {
			$p = Stability::protection( $type, $id );
			if ( $p['level'] >= 2 && empty( $a['reason'] ) ) {
				/* translators: %s: reason */
				return $no( sprintf( __( 'This page is protected: %s. Changing it needs a reason.', 'seo-suite' ), $p['why'] ), 409 );
			}
		}
		$reason = isset( $a['reason'] ) ? sanitize_text_field( $a['reason'] ) : '';
		if ( 'noindex' === $action ) {
			if ( ! current_user_can( Capabilities::ADVANCED ) ) {
				return $no( __( 'You may not change the index setting.', 'seo-suite' ) );
			}
			Changes::record( $type, $id, array( 'strategy' => 'minor', 'source' => 'ai', 'essential' => true, 'summary' => __( 'Hidden from search engines', 'seo-suite' ), 'reason' => $reason, 'snapshot' => array( 'noindex' => array( 'old' => 'post' === $type ? Meta::post( $id, 'noindex' ) : Meta::term( $id, 'noindex' ), 'new' => '1' ) ) ) );
			if ( 'post' === $type ) {
				Meta::set_post( $id, 'noindex', '1' );
			} else {
				Meta::set_term( $id, 'noindex', '1' );
			}
			self::update( $type, $id );
			return true;
		}
		if ( 'post' !== $type ) {
			return $no( __( 'Not possible for categories.', 'seo-suite' ), 400 );
		}
		if ( (int) get_option( 'page_on_front' ) === (int) $id || '' !== self::functional( $id ) ) {
			return $no( __( 'This page has a function on your site and can\'t be removed here.', 'seo-suite' ), 400 );
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return $no( __( 'You may not delete this page.', 'seo-suite' ) );
		}
		if ( 'trash' === $action ) {
			Audit::log( 'content_trash', array( 'title' => get_the_title( $id ), 'reason' => $reason ), 'post', $id );
			return wp_trash_post( $id ) ? true : $no( __( 'The page could not be moved to the trash.', 'seo-suite' ), 500 );
		}
		if ( 'merge' === $action ) {
			$to  = isset( $a['target'] ) ? absint( $a['target'] ) : 0;
			$tgt = get_post( $to );
			if ( ! $tgt || $to === (int) $id || 'publish' !== $tgt->post_status ) {
				return $no( __( 'Choose the published page visitors should be sent to.', 'seo-suite' ), 400 );
			}
			if ( ! current_user_can( Capabilities::REDIRECTS ) ) {
				return $no( __( 'You may not create redirects.', 'seo-suite' ) );
			}
			$from = get_permalink( $id );
			$res  = Redirects::create( array( 'origin' => $from, 'target' => get_permalink( $tgt ), 'type' => 301, 'format' => 'plain' ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			Changes::record( 'post', $to, array( 'strategy' => 'minor', 'source' => 'ai', 'summary' => sprintf( /* translators: %s: title */ __( 'Merged with "%s"', 'seo-suite' ), get_the_title( $id ) ), 'reason' => $reason ) );
			Audit::log( 'content_merge', array( 'from' => $from, 'to' => get_permalink( $tgt ), 'redirect' => $res['id'] ), 'post', $id );
			wp_update_post( array( 'ID' => (int) $id, 'post_status' => 'draft' ) );
			return true;
		}
		return $no( __( 'Unknown action.', 'seo-suite' ), 400 );
	}
}
