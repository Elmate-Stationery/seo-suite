<?php
/**
 * Database layer: every table is prefixed with "seo_" (after the WP prefix).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Database {

	/** Bump when the schema changes. */
	const VERSION = '10';

	/** Base tables; the rest come from Database_Tables. Final name is {$wpdb->prefix}seo_{slug}. */
	const TABLES = array(
		'indexables',
		'indexable_hierarchy',
		'primary_terms',
		'links',
		'prominent_words',
		'redirects',
		'404_logs',
		'expiring_store',
		'ai_proposals',
		'ai_log',
		'indexnow',
	);

	public static function table( $slug ) {
		global $wpdb;
		return $wpdb->prefix . 'seo_' . $slug;
	}

	public static function tables() {
		$out = array();
		foreach ( array_unique( array_merge( self::TABLES, array_keys( Database_Tables::all() ) ) ) as $slug ) {
			$out[ $slug ] = self::table( $slug );
		}
		return $out;
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$c = $wpdb->get_charset_collate();
		$t = self::tables();

		$sql   = array();
		$sql[] = "CREATE TABLE {$t['indexables']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  permalink mediumtext,
  permalink_hash varchar(40) DEFAULT NULL,
  object_id bigint(20) unsigned DEFAULT NULL,
  object_type varchar(32) NOT NULL,
  object_sub_type varchar(32) DEFAULT NULL,
  author_id bigint(20) unsigned DEFAULT NULL,
  post_parent bigint(20) unsigned DEFAULT NULL,
  title varchar(400) DEFAULT NULL,
  description text,
  breadcrumb_title varchar(400) DEFAULT NULL,
  post_status varchar(20) DEFAULT NULL,
  is_public tinyint(1) DEFAULT NULL,
  is_protected tinyint(1) NOT NULL DEFAULT 0,
  has_public_posts tinyint(1) DEFAULT NULL,
  number_of_pages int(11) unsigned DEFAULT NULL,
  canonical mediumtext,
  primary_focus_keyword varchar(191) DEFAULT NULL,
  primary_focus_keyword_score int(3) DEFAULT NULL,
  readability_score int(3) DEFAULT NULL,
  inclusive_language_score int(3) DEFAULT NULL,
  seo_title_score int(3) DEFAULT NULL,
  meta_description_score int(3) DEFAULT NULL,
  is_cornerstone tinyint(1) NOT NULL DEFAULT 0,
  is_robots_noindex tinyint(1) DEFAULT NULL,
  is_robots_nofollow tinyint(1) DEFAULT NULL,
  is_robots_noarchive tinyint(1) DEFAULT NULL,
  is_robots_noimageindex tinyint(1) DEFAULT NULL,
  is_robots_nosnippet tinyint(1) DEFAULT NULL,
  twitter_title varchar(400) DEFAULT NULL,
  twitter_image mediumtext,
  twitter_description mediumtext,
  twitter_image_id varchar(191) DEFAULT NULL,
  twitter_image_source varchar(32) DEFAULT NULL,
  open_graph_title varchar(400) DEFAULT NULL,
  open_graph_description mediumtext,
  open_graph_image mediumtext,
  open_graph_image_id varchar(191) DEFAULT NULL,
  open_graph_image_source varchar(32) DEFAULT NULL,
  open_graph_image_meta text,
  link_count int(10) DEFAULT NULL,
  incoming_link_count int(10) DEFAULT NULL,
  prominent_words_version int(11) unsigned DEFAULT NULL,
  schema_page_type varchar(64) DEFAULT NULL,
  schema_article_type varchar(64) DEFAULT NULL,
  language varchar(32) DEFAULT NULL,
  region varchar(32) DEFAULT NULL,
  estimated_reading_time_minutes int(11) DEFAULT NULL,
  blog_id bigint(20) NOT NULL DEFAULT 1,
  version int(11) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY permalink_hash_and_object_type (permalink_hash,object_type),
  KEY object_id_and_type (object_id,object_type),
  KEY object_type_and_sub_type (object_type,object_sub_type),
  KEY published_post_index (object_type,object_sub_type,post_status,object_id),
  KEY subpages (post_parent,object_type,post_status,object_id)
) $c;";

		$sql[] = "CREATE TABLE {$t['indexable_hierarchy']} (
  indexable_id bigint(20) unsigned NOT NULL,
  ancestor_id bigint(20) unsigned NOT NULL,
  depth int(11) unsigned DEFAULT NULL,
  blog_id bigint(20) NOT NULL DEFAULT 1,
  PRIMARY KEY  (indexable_id,ancestor_id),
  KEY indexable_id (indexable_id),
  KEY ancestor_id (ancestor_id),
  KEY depth (depth)
) $c;";

		$sql[] = "CREATE TABLE {$t['primary_terms']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  term_id bigint(20) unsigned NOT NULL,
  taxonomy varchar(32) NOT NULL,
  blog_id bigint(20) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY post_taxonomy (post_id,taxonomy),
  KEY post_term (post_id,term_id)
) $c;";

		$sql[] = "CREATE TABLE {$t['links']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  url varchar(255) NOT NULL,
  source_type varchar(5) NOT NULL DEFAULT 'post',
  post_id bigint(20) unsigned NOT NULL,
  target_post_id bigint(20) unsigned NOT NULL,
  target_term_id bigint(20) unsigned NOT NULL DEFAULT 0,
  type varchar(8) NOT NULL,
  anchor varchar(255) NOT NULL DEFAULT '',
  place varchar(10) NOT NULL DEFAULT '',
  nofollow tinyint(1) NOT NULL DEFAULT 0,
  state varchar(12) NOT NULL DEFAULT '',
  state_to varchar(255) NOT NULL DEFAULT '',
  checked_at datetime DEFAULT NULL,
  indexable_id int(11) unsigned DEFAULT NULL,
  target_indexable_id int(11) unsigned DEFAULT NULL,
  height int(11) unsigned DEFAULT NULL,
  width int(11) unsigned DEFAULT NULL,
  size int(11) unsigned DEFAULT NULL,
  language varchar(32) DEFAULT NULL,
  region varchar(32) DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY link_direction (post_id,type),
  KEY target_post (target_post_id),
  KEY target_term (target_term_id),
  KEY url (url(100)),
  KEY state (state),
  KEY checked_at (checked_at),
  KEY indexable_link_direction (indexable_id,type)
) $c;";

		$sql[] = "CREATE TABLE {$t['prominent_words']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  indexable_id bigint(20) unsigned NOT NULL,
  stem varchar(191) NOT NULL,
  weight float DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY indexable_stem (indexable_id,stem)
) $c;";

		$sql[] = "CREATE TABLE {$t['redirects']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  origin varchar(191) NOT NULL,
  target text,
  type smallint(3) unsigned NOT NULL DEFAULT 301,
  format varchar(8) NOT NULL DEFAULT 'plain',
  is_active tinyint(1) NOT NULL DEFAULT 1,
  hits bigint(20) unsigned NOT NULL DEFAULT 0,
  last_hit_at datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY origin_format (origin,format),
  KEY is_active (is_active)
) $c;";

		$sql[] = "CREATE TABLE {$t['404_logs']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  url varchar(191) NOT NULL,
  referrer text,
  hits bigint(20) unsigned NOT NULL DEFAULT 1,
  first_seen_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY url (url),
  KEY last_seen_at (last_seen_at)
) $c;";

		$sql[] = "CREATE TABLE {$t['expiring_store']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  store_key varchar(191) NOT NULL,
  value longtext,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY store_key (store_key),
  KEY expires_at (expires_at)
) $c;";

		$sql[] = "CREATE TABLE {$t['ai_proposals']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object_type varchar(16) NOT NULL DEFAULT 'post',
  object_id bigint(20) unsigned NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'queued',
  run_mode varchar(16) NOT NULL DEFAULT 'manual',
  payload longtext,
  note text,
  provider varchar(16) DEFAULT NULL,
  model varchar(80) DEFAULT NULL,
  tokens_in int(10) unsigned NOT NULL DEFAULT 0,
  tokens_out int(10) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  applied_at datetime DEFAULT NULL,
  next_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY object_lookup (object_type,object_id),
  KEY status_created (status,created_at)
) $c;";

		$sql[] = "CREATE TABLE {$t['ai_log']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(16) NOT NULL,
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  provider varchar(16) DEFAULT NULL,
  model varchar(80) DEFAULT NULL,
  tokens_in int(10) unsigned NOT NULL DEFAULT 0,
  tokens_out int(10) unsigned NOT NULL DEFAULT 0,
  ok tinyint(1) NOT NULL DEFAULT 1,
  error text,
  cost double DEFAULT NULL,
  mode varchar(16) NOT NULL DEFAULT '',
  task varchar(40) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  searches smallint(5) unsigned NOT NULL DEFAULT 0,
  state varchar(10) NOT NULL DEFAULT 'done',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY kind_created (kind,created_at),
  KEY task (task)
) $c;";

		$sql[] = "CREATE TABLE {$t['indexnow']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  url text NOT NULL,
  url_hash char(32) NOT NULL,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  reason varchar(20) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'queued',
  code smallint(5) unsigned NOT NULL DEFAULT 0,
  note varchar(190) NOT NULL DEFAULT '',
  tries tinyint(3) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  next_at datetime NOT NULL,
  sent_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY url_hash (url_hash),
  KEY status_next (status,next_at)
) $c;";

		foreach ( Database_Tables::all() as $slug => $columns ) {
			$sql[] = "CREATE TABLE {$t[$slug]} (\n  " . trim( $columns ) . "\n) $c;";
		}

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( 'seo_suite_db_version', self::VERSION, false );
	}

	/**
	 * Table health report for dashboard, tools and support pages.
	 *
	 * @return array<string,array{name:string,exists:bool,rows:int}>
	 */
	public static function status() {
		global $wpdb;
		$out = array();
		foreach ( self::tables() as $slug => $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name;
			$rows   = 0;
			if ( $exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$name}`" );
			}
			$out[ $slug ] = array(
				'name'   => $name,
				'exists' => $exists,
				'rows'   => $rows,
			);
		}
		return $out;
	}

	public static function all_tables_exist() {
		foreach ( self::status() as $row ) {
			if ( ! $row['exists'] ) {
				return false;
			}
		}
		return true;
	}

	public static function drop_tables() {
		global $wpdb;
		foreach ( self::tables() as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS `{$name}`" );
		}
		delete_option( 'seo_suite_db_version' );
	}
}
