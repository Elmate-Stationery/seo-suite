<?php
/**
 * Small WordPress stand-ins, only for tests/run.php.
 *
 * @package SEO_Suite
 */

// phpcs:ignoreFile

namespace {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ . '/' );
define( 'SEO_SUITE_VERSION', 'test' );
	define( 'SEO_SUITE_DIR', dirname( __DIR__ ) . '/' );
	define( 'ARRAY_A', 'ARRAY_A' );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );
	define( 'WEEK_IN_SECONDS', 604800 );
	define( 'YEAR_IN_SECONDS', 31536000 );

	class WP_Error {
		private $code, $message, $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data() { return $this->data; }
	}

	/** Test state. */
	final class T {
		public static $options = array();
		public static $transients = array();
		public static $posts = array();
		public static $meta = array();
		public static $filters = array();
		public static $http = array();     // Queued responses: array( code, body[, headers] ) or WP_Error.
		public static $requests = array(); // What was sent.
		public static $user_can = true;
		public static $kses = false;       // Kses save filters active?
		public static $pass = 0;
		public static $fail = 0;
		public static $name = '';

		public static function reset() {
			self::$options = self::$transients = self::$posts = self::$meta = self::$filters = self::$http = self::$requests = array();
			self::$user_can = true;
			self::$kses = false;
			$GLOBALS['slept'] = array();
			$GLOBALS['post_cache'] = $GLOBALS['meta_cache'] = array();
			$GLOBALS['during'] = null;
			self::$filters['seo_suite_ai_min_words'][] = static function () { return 0; };
			self::$filters['seo_suite_ai_cooldown'][]  = static function () { return 0; };
			\SEO_Suite\AI\Gate::forget();
			\SEO_Suite\AI\Budget::$mode = 'manual';
			\SEO_Suite\AI\Budget::$task = '';
			\SEO_Suite\AI\Budget::$for  = null;
			$GLOBALS['wpdb'] = new Fake_WPDB();
			self::settings( array() );
		}
		/** Without money limits unless a test sets them, so a test is about one thing. */
		public static function settings( array $s ) {
			self::$options['seo_suite_ai'] = $s + array( 'daily_limit' => 100, 'daily_budget' => '', 'monthly_budget' => '', 'task_budget' => '' );
			$p = new \ReflectionProperty( 'SEO_Suite\AI\Settings', 'cache' );
			PHP_VERSION_ID < 80100 && $p->setAccessible( true );
			$p->setValue( null, null );
		}
		public static function post( $id, $content = 'Plain page text.', $type = 'post' ) {
			self::$posts[ $id ] = array( 'ID' => $id, 'post_title' => 'Title ' . $id, 'post_content' => $content, 'post_excerpt' => 'Excerpt', 'post_type' => $type, 'post_status' => 'publish', 'post_password' => '' );
		}
		public static function attachment( $id, $alt = '', $url = '' ) {
			self::$posts[ $id ] = array( 'ID' => $id, 'post_title' => 'img' . $id, 'post_content' => '', 'post_excerpt' => '', 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_password' => '', 'url' => $url );
			if ( '' !== $alt ) {
				self::$meta[ $id ]['_wp_attachment_image_alt'] = $alt;
			}
		}
		public static function same( $expected, $actual, $label ) {
			if ( $expected === $actual ) {
				self::$pass++;
				return;
			}
			self::$fail++;
			echo 'FAIL  ' . self::$name . ': ' . $label . "\n      expected " . var_export( $expected, true ) . "\n      got      " . var_export( $actual, true ) . "\n";
		}
		public static function ok( $value, $label ) {
			self::same( true, (bool) $value, $label );
		}
	}

	/** Understands only the statements Store sends for proposals and the log. */
	final class Fake_WPDB {
		public $prefix = 'wp_';
		public $posts = 'wp_posts';
		public $options = 'wp_options';
		public $broken = false; // Nothing can be written to the log.
		private $ids = array();
		public $insert_id = 0;
		public $rows = array( 'wp_seo_ai_proposals' => array(), 'wp_seo_ai_log' => array() );
		public function prepare( $sql, ...$args ) {
			$args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
			return vsprintf( str_replace( '%s', "'%s'", $sql ), $args );
		}
		public function insert( $table, $row ) {
			if ( ! isset( $this->rows[ $table ] ) ) {
				return 1;
			}
			if ( $this->broken && 'wp_seo_ai_log' === $table ) {
				return false;
			}
			$id = $this->insert_id = ( isset( $this->ids[ $table ] ) ? $this->ids[ $table ] : count( $this->rows[ $table ] ) ) + 1;
			$this->ids[ $table ]         = $id;
			$this->rows[ $table ][ $id ] = array_merge( array( 'id' => $id, 'provider' => '', 'model' => '', 'tokens_in' => 0, 'tokens_out' => 0, 'user_id' => 0, 'note' => '', 'applied_at' => null ), $row );
			return 1;
		}
		public function update( $table, $fields, $where ) {
			$n = 0;
			foreach ( isset( $this->rows[ $table ] ) ? $this->rows[ $table ] : array() as $id => $r ) {
				foreach ( $where as $k => $v ) {
					if ( ! isset( $r[ $k ] ) || (string) $r[ $k ] !== (string) $v ) {
						continue 2;
					}
				}
				$this->rows[ $table ][ $id ] = array_merge( $r, $fields );
				$n++;
			}
			return $n;
		}
		public function delete( $table, $where ) {
			unset( $this->rows[ $table ][ $where['id'] ] );
			return 1;
		}
		private function log() { return $this->rows['wp_seo_ai_log']; }
		private function p() { return $this->rows['wp_seo_ai_proposals']; }
		private static function open( $r, $cut ) {
			return 'queued' === $r['status'] || ( 'running' === $r['status'] && $r['updated_at'] < $cut );
		}
		public function query( $sql ) {
			if ( preg_match( "/^INSERT IGNORE INTO `wp_options` \(option_name, option_value, autoload\) VALUES \('([^']+)', '([^']*)', 'no'\)$/", $sql, $m ) ) {
				if ( isset( T::$options[ $m[1] ] ) ) {
					return 0;
				}
				T::$options[ $m[1] ] = $m[2];
				return 1;
			}
			if ( preg_match( "/^UPDATE `wp_options` SET option_value = '([^']*)' WHERE option_name = '([^']+)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
				if ( ! isset( T::$options[ $m[2] ] ) || T::$options[ $m[2] ] !== $m[3] ) {
					return 0;
				}
				T::$options[ $m[2] ] = $m[1];
				return 1;
			}
			if ( preg_match( "/^DELETE FROM `wp_options` WHERE option_name = '([^']+)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
				if ( isset( T::$options[ $m[1] ] ) && T::$options[ $m[1] ] === $m[2] ) {
					unset( T::$options[ $m[1] ] );
					return 1;
				}
				return 0;
			}
			if ( preg_match( "/^UPDATE `wp_seo_ai_proposals` SET status = 'cancelled', next_at = NULL, note = '([^']*)'/", $sql, $m ) ) {
				$n = 0;
				foreach ( $this->p() as $id => $r ) {
					if ( 'queued' === $r['status'] || ( 'failed' === $r['status'] && ! empty( $r['next_at'] ) ) ) {
						$this->update( 'wp_seo_ai_proposals', array( 'status' => 'cancelled', 'next_at' => null, 'note' => $m[1] ), array( 'id' => $id ) );
						$n++;
					}
				}
				return $n;
			}
			if ( preg_match( "/^UPDATE `wp_seo_ai_proposals` SET status = 'running', updated_at = '([^']+)' WHERE id = (\d+) AND \(status = 'queued' OR \(status = 'running' AND updated_at < '([^']+)'\)\)$/", $sql, $m ) ) {
				$r = isset( $this->p()[ $m[2] ] ) ? $this->p()[ $m[2] ] : null;
				if ( ! $r || ! self::open( $r, $m[3] ) ) {
					return 0;
				}
				return $this->update( 'wp_seo_ai_proposals', array( 'status' => 'running', 'updated_at' => $m[1] ), array( 'id' => (int) $m[2] ) );
			}
			throw new \Exception( 'Unknown query: ' . $sql );
		}
		public function get_col( $sql ) { return array(); }
		public function get_row( $sql, $mode = null ) {
			if ( preg_match( "/^SELECT COALESCE\(SUM\(cost\),0\) c, .* FROM `wp_seo_ai_log` WHERE created_at >= '([^']+)'(?: AND task = '([^']+)')?$/", $sql, $m ) ) {
				$out = array( 'c' => 0, 'u' => 0, 'n' => 0, 'o' => 0, 'x' => 0 );
				foreach ( $this->log() as $r ) {
					if ( $r['created_at'] < $m[1] || ( isset( $m[2] ) && $r['task'] !== $m[2] ) ) {
						continue;
					}
					$out['c'] += (float) $r['cost'];
					$out['u'] += null === $r['cost'] && $r['tokens_in'] + $r['tokens_out'] > 0 ? 1 : 0;
					$out['n']++;
					$out['o'] += 'open' === $r['state'] ? (float) $r['cost'] : 0;
					$out['x'] += 'unsure' === $r['state'] ? (float) $r['cost'] : 0;
				}
				return $out;
			}
			if ( preg_match( "/object_id = (\d+) AND \( \( status IN \(([^)]*)\) AND updated_at >= '([^']+)' \) OR \( status = 'failed' AND updated_at >= '([^']+)' \) OR \( status = 'reverted' AND updated_at >= '([^']+)' \) \)/", $sql, $m ) ) {
				foreach ( array_reverse( $this->p() ) as $r ) {
					if ( (int) $r['object_id'] !== (int) $m[1] ) {
						continue;
					}
					$cut = false !== strpos( $m[2], "'" . $r['status'] . "'" ) ? $m[3] : ( 'failed' === $r['status'] ? $m[4] : ( 'reverted' === $r['status'] ? $m[5] : '' ) );
					if ( '' !== $cut && $r['updated_at'] >= $cut ) {
						return $r;
					}
				}
				return null;
			}
			if ( false !== strpos( $sql, 'wp_seo_briefs' ) ) {
				return null;
			}
			if ( preg_match( '/FROM `wp_seo_ai_proposals` WHERE id = (\d+)/', $sql, $m ) ) {
				return isset( $this->p()[ $m[1] ] ) ? $this->p()[ $m[1] ] : null;
			}
			if ( false === strpos( $sql, 'wp_seo_ai_' ) ) {
				return null;
			}
			throw new \Exception( 'Unknown query: ' . $sql );
		}
		public function get_results( $sql, $mode = null ) {
			if ( 0 === strpos( $sql, 'SELECT tokens_in i, tokens_out o FROM' ) ) {
				return array();
			}
			if ( preg_match( "/WHERE status = 'queued' AND .* ORDER BY id ASC LIMIT (\d+)$/", $sql, $m ) ) {
				return array_slice( array_values( array_filter( $this->p(), static function ( $r ) { return 'queued' === $r['status'] && in_array( $r['run_mode'], array( 'scan', 'bulk' ), true ); } ) ), 0, (int) $m[1] );
			}
			if ( preg_match( "/object_id = (\d+) AND status IN \('queued','running','pending'\) ORDER BY id ASC/", $sql, $m ) ) {
				return array_values( array_filter( $this->p(), static function ( $r ) use ( $m ) { return (int) $r['object_id'] === (int) $m[1] && in_array( $r['status'], array( 'queued', 'running', 'pending' ), true ); } ) );
			}
			if ( preg_match( "/updated_at < '([^']+)'\)\)(?: AND NOT \( .*? \))? ORDER BY \(run_mode IN \(([^)]*)\)\) DESC, id ASC LIMIT (\d+)/", $sql, $m ) ) {
				$out  = array();
				$rows = $this->p();
				usort( $rows, static function ( $a, $b ) use ( $m ) {
					$u = static function ( $r ) use ( $m ) { return false !== strpos( $m[2], "'" . $r['run_mode'] . "'" ) ? 1 : 0; };
					return array( $u( $b ), $a['id'] ) <=> array( $u( $a ), $b['id'] );
				} );
				$m[2] = $m[3];
				foreach ( $rows as $r ) {
					if ( self::open( $r, $m[1] ) && count( $out ) < $m[2] ) {
						$out[] = $r;
					}
				}
				return $out;
			}
			if ( false !== strpos( $sql, 'GROUP BY status' ) ) {
				$out = array();
				foreach ( array_count_values( array_column( $this->p(), 'status' ) ) as $s => $n ) {
					$out[] = array( 'status' => $s, 'n' => $n );
				}
				return $out;
			}
			if ( false === strpos( $sql, 'wp_seo_ai_' ) ) {
				return array();
			}
			throw new \Exception( 'Unknown query: ' . $sql );
		}
		public function get_var( $sql ) {
			if ( preg_match( "/^SELECT option_value FROM `wp_options` WHERE option_name = '([^']+)' LIMIT 1$/", $sql, $m ) ) {
				$v = isset( T::$options[ $m[1] ] ) ? T::$options[ $m[1] ] : null;
				return is_array( $v ) ? serialize( $v ) : $v;
			}
			if ( false === strpos( $sql, 'wp_seo_ai_' ) ) {
				return null;
			}
			if ( preg_match( "/SELECT id FROM .*object_id = (\d+) AND status IN \('queued','running','pending'\) LIMIT 1/", $sql, $m ) ) {
				foreach ( $this->p() as $r ) {
					if ( (int) $r['object_id'] === (int) $m[1] && in_array( $r['status'], array( 'queued', 'running', 'pending' ), true ) ) {
						return $r['id'];
					}
				}
				return null;
			}
			if ( preg_match( "/FROM `wp_seo_ai_log` WHERE (?:kind = '([^']+)'|kind NOT IN \('test','keyword'\)) AND created_at >= '([^']+)'(?: AND mode = '([^']+)')?$/", $sql, $m ) ) {
				return count( array_filter( $this->log(), static function ( $r ) use ( $m ) {
					return $r['created_at'] >= $m[2] && ( '' !== $m[1] ? $r['kind'] === $m[1] : ! in_array( $r['kind'], array( 'test', 'keyword' ), true ) ) && ( empty( $m[3] ) || $r['mode'] === $m[3] );
				} ) );
			}
			if ( preg_match( "/FROM `wp_seo_ai_log` WHERE task = '([^']+)' AND state = 'open'$/", $sql, $m ) ) {
				return count( array_filter( $this->log(), static function ( $r ) use ( $m ) { return $r['task'] === $m[1] && 'open' === $r['state']; } ) );
			}
			if ( preg_match( "/object_id = (\d+) AND run_mode IN \('scan','publish'\) AND tokens_in > 0/", $sql, $m ) ) {
				return count( array_filter( $this->p(), static function ( $r ) use ( $m ) { return (int) $r['object_id'] === (int) $m[1] && in_array( $r['run_mode'], array( 'scan', 'publish' ), true ) && $r['tokens_in'] > 0; } ) );
			}
			throw new \Exception( 'Unknown query: ' . $sql );
		}
	}

	function __( $s, $d = '' ) { return $s; }
	function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function add_action() {}
	function add_filter( $tag, $cb ) { T::$filters[ $tag ][] = $cb; }
	function apply_filters( $tag, $value ) {
		foreach ( isset( T::$filters[ $tag ] ) ? T::$filters[ $tag ] : array() as $cb ) {
			$value = $cb( $value );
		}
		return $value;
	}
	function do_action() {}
	function has_filter( $tag, $cb ) { return T::$kses ? 10 : false; }
	function kses_remove_filters() { T::$kses = false; }
	function kses_init_filters() { T::$kses = true; }
	function get_option( $k, $d = false ) { return array_key_exists( $k, T::$options ) ? T::$options[ $k ] : $d; }
	function update_option( $k, $v, $a = null ) { T::$options[ $k ] = $v; return true; }
	function delete_option( $k ) { unset( T::$options[ $k ] ); return true; }
	function get_transient( $k ) { return isset( T::$transients[ $k ] ) ? T::$transients[ $k ] : false; }
	function set_transient( $k, $v, $t = 0 ) { T::$transients[ $k ] = $v; return true; }
	function delete_transient( $k ) { unset( T::$transients[ $k ] ); return true; }
	function wp_rand() { return mt_rand(); }
	function maybe_unserialize( $v ) { return is_string( $v ) && preg_match( '/^[aOs]:\d+:/', $v ) ? unserialize( $v ) : $v; }
	function wp_salt( $s = '' ) { return 'test-salt'; }
	function wp_json_encode( $v ) { return json_encode( $v ); }
	function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
	function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
	function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $s ) ); }
	function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
	function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
	function wp_kses( $s, $tags ) { return strip_tags( (string) $s, '<' . implode( '><', array_keys( $tags ) ) . '>' ); }
	function esc_url_raw( $u, $p = null ) { return (string) $u; }
	function wp_kses_post( $s ) { return preg_replace( '#<(script|iframe)\b.*?</\1>#is', '', (string) $s ); }
	function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
	function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
	function absint( $v ) { return abs( (int) $v ); }
	function get_current_user_id() { return 1; }
	function current_user_can( $cap = '' ) { return is_array( T::$user_can ) ? in_array( $cap, T::$user_can, true ) : T::$user_can; }
	function get_bloginfo() { return 'Site'; }
	function strip_shortcodes( $s ) { return $s; }
	function excerpt_remove_blocks( $s ) { return $s; }
	function get_object_taxonomies() { return array(); }
	// Like WordPress: reads are cached until something deletes the cache, so stale reads show up in tests.
	function wp_cache_delete( $id, $group = '' ) {
		unset( $GLOBALS[ 'posts' === $group ? 'post_cache' : 'meta_cache' ][ $id ] );
	}
	function get_post( $p ) {
		if ( is_object( $p ) ) {
			return $p;
		}
		$id = (int) $p;
		if ( ! isset( T::$posts[ $id ] ) ) {
			return null;
		}
		if ( ! isset( $GLOBALS['post_cache'][ $id ] ) ) {
			$GLOBALS['post_cache'][ $id ] = T::$posts[ $id ];
		}
		return (object) $GLOBALS['post_cache'][ $id ];
	}
	function get_post_type( $id ) { return T::$posts[ $id ]['post_type']; }
	function get_the_title( $p ) { return get_post( $p )->post_title; }
	function get_post_thumbnail_id() { return 0; }
	function wp_attachment_is_image( $id ) { return isset( T::$posts[ $id ] ) && 'attachment' === T::$posts[ $id ]['post_type']; }
	function get_attached_file( $id ) { return 'img' . $id . '.jpg'; }
	function wp_get_attachment_image_url( $id ) { return T::$posts[ $id ]['url']; }
	function get_post_meta( $id, $k, $single = true ) {
		if ( ! isset( $GLOBALS['meta_cache'][ $id ] ) ) {
			$GLOBALS['meta_cache'][ $id ] = isset( T::$meta[ $id ] ) ? T::$meta[ $id ] : array();
		}
		return isset( $GLOBALS['meta_cache'][ $id ][ $k ] ) ? $GLOBALS['meta_cache'][ $id ][ $k ] : '';
	}
	function update_post_meta( $id, $k, $v ) { T::$meta[ $id ][ $k ] = wp_unslash( $v ); unset( $GLOBALS['meta_cache'][ $id ] ); return true; }
	function delete_post_meta( $id, $k ) { unset( T::$meta[ $id ][ $k ], $GLOBALS['meta_cache'][ $id ] ); return true; }
	function wp_update_post( $data, $err = false ) {
		$data = wp_unslash( $data );
		if ( T::$kses && isset( $data['post_content'] ) ) {
			$data['post_content'] = wp_kses_post( $data['post_content'] );
		}
		T::$posts[ $data['ID'] ] = array_merge( (array) get_post( $data['ID'] ), $data ); // Core merges the cached row.
		unset( $GLOBALS['post_cache'][ $data['ID'] ] );
		return $data['ID'];
	}
	function wp_remote_post( $url, $args ) {
		T::$requests[] = array( 'url' => $url, 'body' => json_decode( $args['body'], true ), 'timeout' => $args['timeout'], 'redirection' => $args['redirection'] ?? 5 );
		if ( ! T::$http ) {
			throw new \Exception( 'Unexpected HTTP request' );
		}
		if ( $GLOBALS['during'] ) {
			call_user_func( $GLOBALS['during'] ); // Someone edits the page while the AI answers.
		}
		return array_shift( T::$http );
	}
	function wp_remote_get( $url, $args ) {
		if ( ! T::$http ) {
			throw new \Exception( 'Unexpected HTTP request' );
		}
		return array_shift( T::$http );
	}
	function wp_remote_retrieve_response_code( $r ) { return $r[0]; }
	function wp_remote_retrieve_response_message( $r ) { return 'HTTP ' . $r[0]; }
	function wp_remote_retrieve_body( $r ) { return is_string( $r[1] ) ? $r[1] : json_encode( $r[1] ); }
	function wp_remote_retrieve_header( $r, $h ) { return isset( $r[2][ $h ] ) ? $r[2][ $h ] : ''; }
}

namespace SEO_Suite {
	final class Options {
		public static function post_types() { return array( 'post', 'page', 'product' ); }
		public static function section( $s ) { return get_option( 'test_' . $s, array() ); }
	}
}
namespace SEO_Suite\Indexables {
	final class Builder {
		public static function build_post( $id ) {}
	}
}
namespace SEO_Suite\Frontend {
	final class Context {
		public static function for_post( $p ) { return $p; }
	}
	final class Replace_Vars {
		public static function replace( $s, $c = null ) { return str_replace( array( '%%sep%%', '%%sitename%%' ), array( '-', 'Site' ), $s ); }
		public static function sep() { return '-'; }
		public static function site_name() { return 'Site'; }
	}
}
namespace SEO_Suite\AI {
	/** Retries wait between attempts; tests record the wait instead. */
	function sleep( $seconds ) { $GLOBALS['slept'][] = $seconds; }
}
namespace {
	function wp_html_split( $s ) { return preg_split( '/(<!--.*?-->|<[^>]*>)/s', $s, -1, PREG_SPLIT_DELIM_CAPTURE ); }
	if ( ! function_exists( 'trailingslashit' ) ) {
		function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
	}
	if ( ! function_exists( 'home_url' ) ) {
		function home_url( $p = '' ) { return 'https://example.test' . $p; }
	}
	if ( ! function_exists( 'admin_url' ) ) {
		function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
	}
	if ( ! function_exists( 'add_query_arg' ) ) {
		function add_query_arg( $args, $url ) { return $url . ( strpos( $url, '?' ) ? '&' : '?' ) . http_build_query( $args ); }
	}
	if ( ! function_exists( 'esc_url' ) ) {
		function esc_url( $u ) { return $u; }
	}
}
