<?php
/**
 * Writes approved changes to the site and can undo them.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Indexables\Builder;
use SEO_Suite\Meta;

defined( 'ABSPATH' ) || exit;

final class Applier {

	/** True while the agent itself is saving, so hooks can ignore it. */
	public static $busy = false;

	/** Keys that change visitor-facing page text, FAQ included (never auto-applied in "SEO fields" mode). */
	public static function is_content_key( $key ) {
		return 0 === strpos( $key, 'post:' ) || 0 === strpos( $key, 'faq:' );
	}

	/** What automatic mode may write without a person: SEO title, description, keyphrase and image texts. Nothing else. */
	public static function is_auto_key( $key ) {
		return (bool) preg_match( '/^(meta:(title|metadesc|focuskw)|alt:\d+)$/', (string) $key );
	}

	/** Allowed write targets. */
	private static function valid_key( $key, $type = 'post', $id = 0 ) {
		if ( 'image' === $type ) { // The four texts of one Media Library image, and nothing else.
			return (bool) preg_match( '/^post:(post_title|post_excerpt|post_content)$/', $key ) || 'alt:' . (int) $id === $key;
		}
		if ( 'term' === $type ) {
			return (bool) preg_match( '/^meta:(title|metadesc|focuskw|og_title|og_desc)$/', $key );
		}
		return (bool) preg_match( '/^(meta:(title|metadesc|focuskw|og_title|og_desc)|alt:\d+|post:(post_title|post_excerpt|post_content)|faq:append)$/', $key );
	}

	/**
	 * Forget cached copies, so the next read shows what is in the database now.
	 * A page can be edited while the AI is still answering.
	 */
	private static function fresh( $post_id, $key = '', $type = 'post' ) {
		if ( 'term' === $type ) {
			wp_cache_delete( (int) $post_id, 'terms' );
			wp_cache_delete( (int) $post_id, 'term_meta' );
			return;
		}
		wp_cache_delete( (int) $post_id, 'posts' );
		wp_cache_delete( (int) $post_id, 'post_meta' );
		if ( 0 === strpos( $key, 'alt:' ) ) {
			wp_cache_delete( (int) substr( $key, 4 ), 'post_meta' );
		}
	}

	/** Current stored value for a change key. */
	public static function current( $key, $post_id, $object = 'post' ) {
		list( $type, $name ) = array_pad( explode( ':', $key, 2 ), 2, '' );
		if ( 'term' === $object ) {
			return 'meta' === $type ? (string) Meta::term( $post_id, $name ) : '';
		}
		switch ( $type ) {
			case 'meta':
				return (string) Meta::post( $post_id, $name );
			case 'alt':
				return trim( (string) get_post_meta( (int) $name, '_wp_attachment_image_alt', true ) );
			case 'post':
				$post = get_post( $post_id );
				return $post ? (string) $post->$name : '';
			case 'faq':
				$post = get_post( $post_id );
				return $post && false !== strpos( (string) $post->post_content, 'wp:seo-suite/faq-block' ) ? 'exists' : '';
		}
		return '';
	}

	private static function write( $key, $post_id, $value, $object = 'post' ) {
		list( $type, $name ) = array_pad( explode( ':', $key, 2 ), 2, '' );
		if ( 'term' === $object ) {
			self::$busy = true;
			Meta::set_term( $post_id, $name, $value );
			self::$busy = false;
			return true;
		}
		self::$busy = true;
		$result     = true;
		switch ( $type ) {
			case 'meta':
				Meta::set_post( $post_id, $name, $value );
				break;
			case 'alt':
				$att = (int) $name;
				if ( '' === $value ) {
					delete_post_meta( $att, '_wp_attachment_image_alt' );
				} else {
					update_post_meta( $att, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $value ) ) );
				}
				break;
			case 'faq':
				self::fresh( $post_id );
				$post    = get_post( $post_id );
				$content = $post ? (string) $post->post_content : '';
				// Remove a block this agent added earlier, then (when applying) append the new one.
				$content = (string) preg_replace( '/\n*<!-- wp:seo-suite\/faq-block \{"aiGenerated":true.*? \/-->/s', '', $content );
				if ( '' !== $value ) {
					$qs = array();
					foreach ( (array) json_decode( $value, true ) as $row ) {
						if ( is_array( $row ) && ! empty( $row['question'] ) && ! empty( $row['answer'] ) ) {
							$qs[] = array( 'question' => sanitize_text_field( $row['question'] ), 'answer' => sanitize_text_field( $row['answer'] ) );
						}
					}
					if ( $qs ) {
						$json    = str_replace( array( '--', '<', '>', '&' ), array( '\\u002d\\u002d', '\\u003c', '\\u003e', '\\u0026' ), wp_json_encode( array( 'aiGenerated' => true, 'questions' => $qs ) ) );
						$content = rtrim( $content ) . "\n\n<!-- wp:seo-suite/faq-block " . $json . ' /-->';
					}
				}
				$result = self::save_content( $post_id, $content );
				break;
			case 'post':
				if ( 'post_title' === $name ) {
					$value = sanitize_text_field( $value );
				} elseif ( 'post_excerpt' === $name ) {
					$value = sanitize_textarea_field( $value );
				} else {
					$value = wp_kses_post( $value );
				}
				self::fresh( $post_id ); // wp_update_post() writes the whole row back, so it must start from the current one.
				$result = wp_update_post( wp_slash( array( 'ID' => (int) $post_id, $name => $value ) ), true );
				if ( function_exists( 'wc_delete_product_transients' ) && 'product' === get_post_type( $post_id ) ) {
					wc_delete_product_transients( $post_id );
				}
				break;
		}
		self::$busy = false;
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Save page content that only gained text this class has already escaped.
	 * WordPress filters HTML on save when nobody privileged is logged in (WP-Cron),
	 * which would strip embeds and scripts elsewhere on the page, so it is paused here.
	 */
	private static function save_content( $post_id, $content ) {
		$filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $filtered ) {
			kses_remove_filters();
		}
		$result = wp_update_post( wp_slash( array( 'ID' => (int) $post_id, 'post_content' => $content ) ), true );
		if ( $filtered ) {
			kses_init_filters();
		}
		return $result;
	}

	/**
	 * Save page content prepared by another part of the plugin (already limited to safe tags).
	 *
	 * @return true|\WP_Error
	 */
	public static function put_content( $post_id, $content ) {
		self::fresh( $post_id );
		self::$busy = true;
		$result     = self::save_content( $post_id, $content );
		self::$busy = false;
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( function_exists( 'wc_delete_product_transients' ) && 'product' === get_post_type( $post_id ) ) {
			wc_delete_product_transients( $post_id );
		}
		self::refresh( $post_id );
		return true;
	}

	private static function unquote( $value ) {
		$q = substr( $value, 0, 1 );
		return ( '"' === $q || "'" === $q ) ? substr( $value, 1, -1 ) : $value;
	}

	/**
	 * Change the alt text of the images of one attachment inside post HTML.
	 * Only images whose alt is one of $from are touched, so a hand-written alt stays.
	 *
	 * @param string   $html  Post content.
	 * @param int      $att   Attachment ID.
	 * @param string[] $from  Alt texts that may be replaced ('' also means no alt attribute).
	 * @param string   $to    New alt text.
	 * @param int      $count Number of images changed.
	 * @return string
	 */
	public static function replace_alt( $html, $att, array $from, $to, &$count = 0 ) {
		$count = 0;
		$from  = array_map( 'trim', array_map( 'strval', $from ) );
		$to    = (string) $to;
		$out   = preg_replace_callback(
			'/<img\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>/i',
			static function ( $m ) use ( $att, $from, $to, &$count ) {
				$tag   = $m[0];
				$class = '';
				$alt   = null;
				preg_match_all( '/\s([a-z_:@][^\s=>\/"\']*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>"\']+))?/i', $tag, $attrs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
				foreach ( $attrs as $a ) {
					$name = strtolower( $a[1][0] );
					if ( 'class' === $name ) {
						$class = self::unquote( $a[2][0] ?? '' );
					} elseif ( 'alt' === $name && null === $alt ) {
						$alt = $a;
					}
				}
				$classes = preg_split( '/\s+/', trim( $class ) );
				// A cover block also keeps its alt in the block comment, so it can't be changed here.
				if ( ! in_array( 'wp-image-' . (int) $att, $classes, true ) || in_array( 'wp-block-cover__image-background', $classes, true ) ) {
					return $tag;
				}
				$now = $alt ? trim( html_entity_decode( self::unquote( $alt[2][0] ?? '' ), ENT_QUOTES, 'UTF-8' ) ) : '';
				if ( ! in_array( $now, $from, true ) || $now === $to ) {
					return $tag;
				}
				$count++;
				$attr = ' alt="' . esc_attr( $to ) . '"';
				if ( $alt ) {
					return substr_replace( $tag, $attr, $alt[0][1], strlen( $alt[0][0] ) );
				}
				return substr( $tag, 0, 4 ) . $attr . substr( $tag, 4 );
			},
			(string) $html
		);
		return null === $out ? (string) $html : $out;
	}

	/**
	 * Copy alt changes into the page, saving it once.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $changes Attachment ID => array( from[], to ).
	 * @return array Attachment ID => number of images changed.
	 */
	private static function sync_alts( $post_id, array $changes ) {
		self::fresh( $post_id );
		$post = get_post( $post_id );
		if ( ! $changes || ! $post ) {
			return array();
		}
		$content = (string) $post->post_content;
		$counts  = array();
		foreach ( $changes as $att => $change ) {
			$n       = 0;
			$content = self::replace_alt( $content, $att, $change[0], $change[1], $n );
			if ( $n ) {
				$counts[ $att ] = $n;
			}
		}
		if ( ! $counts ) {
			return array();
		}
		self::$busy = true;
		$result     = self::save_content( $post_id, $content );
		self::$busy = false;
		return is_wp_error( $result ) ? array() : $counts;
	}

	private static function refresh( $post_id, $type = 'post' ) {
		if ( 'term' === $type ) {
			Builder::build_term( $post_id );
			return;
		}
		Builder::build_post( $post_id );
		do_action( 'seo_suite_content_changed', $post_id );
	}

	private static function type( array $row ) {
		return Queue::type( $row );
	}

	private static function can( $type, $id ) {
		return 'term' === $type ? current_user_can( 'edit_term', (int) $id ) : current_user_can( 'edit_post', (int) $id );
	}

	private static function fp( $type, $id ) {
		if ( 'image' === $type ) {
			return Image_Agent::fingerprint( $id );
		}
		return 'term' === $type ? \SEO_Suite\Content\Terms::fingerprint( $id ) : Fingerprint::of( $id );
	}

	/** Row status from its items. */
	private static function final_status( array $items ) {
		$applied = 0;
		$pending = 0;
		foreach ( $items as $i ) {
			if ( 'applied' === $i['status'] ) {
				$applied++;
			} elseif ( in_array( $i['status'], array( 'pending', 'stale' ), true ) ) {
				$pending++;
			}
		}
		if ( $pending ) {
			return 'pending';
		}
		return $applied ? 'applied' : 'rejected';
	}

	/**
	 * Apply pending items. With $force and no keys, only the items that were held back as stale.
	 *
	 * @param int        $id      Proposal ID.
	 * @param string[]|null $keys Only these keys (null = all).
	 * @param array      $edits   key => replacement text typed by the reviewer.
	 * @param bool       $force   Overwrite even if the value changed since the proposal was made.
	 * @param bool       $trusted Skip the capability check (background automation).
	 * @param string     $reason  Why a protected or recently changed page is changed anyway.
	 * @return array|\WP_Error
	 */
	public static function apply( $id, $keys = null, array $edits = array(), $force = false, $trusted = false, $reason = '' ) {
		$row = Store::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Proposal not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$post_id = $row['object_id'];
		$type    = self::type( $row );
		if ( $trusted && 'image' === $type ) { // Image texts are only ever saved by a person who accepted them.
			return new \WP_Error( 'seo_suite_forbidden', __( 'Image texts are only saved after a person accepts them.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		if ( ! $trusted && ! self::can( $type, $post_id ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		if ( 'term' === $type ? ! get_term( $post_id ) instanceof \WP_Term : ! get_post( $post_id ) ) {
			return new \WP_Error( 'seo_suite_ai_nopost', __( 'The content no longer exists.', 'seo-suite' ), array( 'status' => 404 ) );
		}

		self::fresh( $post_id, '', $type );
		$items   = $row['payload']['items'] ?? array();
		$applied = 0;
		$errors  = array();
		// The page was rewritten since the AI read it: hold everything back until someone confirms.
		$rewritten = ! $force && isset( $row['payload']['fp'] ) && 'major' === Fingerprint::compare( $row['payload']['fp'], self::fp( $type, $post_id ) );
		$alts    = array();
		$done_now = array();
		$overrode = false;
		$reason   = $trusted ? '' : trim( (string) $reason );
		$before  = self::current( 'post:post_content', $post_id, $type );
		if ( $force ) {
			$open = null === $keys ? array( 'stale' ) : array( 'pending', 'stale' );
		} else {
			$open = array( 'pending' );
		}
		foreach ( $items as $n => $item ) {
			if ( ! in_array( $item['status'], $open, true ) || ( null !== $keys && ! in_array( $item['key'], (array) $keys, true ) ) ) {
				continue;
			}
			if ( ! self::valid_key( $item['key'], $type, $post_id ) ) {
				$items[ $n ]['status'] = 'rejected';
				continue;
			}
			$new = isset( $edits[ $item['key'] ] ) ? (string) $edits[ $item['key'] ] : $item['new'];
			if ( isset( $edits[ $item['key'] ] ) ) {
				if ( $new !== $item['new'] && ! isset( $item['ai'] ) ) {
					$items[ $n ]['ai'] = $item['new']; // What the AI had written, to learn from edits.
				}
				$items[ $n ]['new'] = $new;
			}
			self::fresh( $post_id, $item['key'], $type );
			$current = self::current( $item['key'], $post_id, $type );
			if ( $rewritten ) {
				$items[ $n ]['status'] = 'stale';
				$items[ $n ]['why']    = 'rewritten';
				continue;
			}
			// Background automation never replaces text a person (or an import) wrote.
			if ( $trusted && ! in_array( Ownership::state( $item['key'], $post_id, $current, $type ), array( 'empty', 'ai' ), true ) ) {
				if ( $current !== $item['old'] ) {
					$items[ $n ]['status'] = 'stale';
				}
				continue;
			}
			if ( $current !== $item['old'] ) {
				if ( ! $force ) {
					$items[ $n ]['status'] = 'stale';
					continue;
				}
				// Revert must bring back what is being overwritten now.
				$items[ $n ]['old'] = $current;
			}
			// Protected pages and pages whose last change is still being measured wait, or need a reason.
			// Image texts do not move rankings of a page, so they are not held for a measurement.
			$hold = 'image' === $type ? null : apply_filters( 'seo_suite_ai_hold', null, $type, $post_id, $item['key'], '' === trim( $current ), $id );
			if ( $hold && '' === $reason ) {
				$items[ $n ]['held'] = $hold;
				continue;
			}
			$overrode = $overrode || $hold;
			unset( $items[ $n ]['held'] );
			$done = self::write( $item['key'], $post_id, $new, $type );
			if ( is_wp_error( $done ) ) {
				$items[ $n ]['status'] = 'failed';
				$errors[]              = $done->get_error_message();
				continue;
			}
			$stored                = self::current( $item['key'], $post_id, $type );
			$items[ $n ]['status'] = 'applied';
			$items[ $n ]['hash']   = md5( $stored );
			$items[ $n ]['own']    = Ownership::state( $item['key'], $post_id, $current, $type );
			unset( $items[ $n ]['why'] );
			Ownership::mark( $item['key'], $post_id, $stored, $new !== $item['new'] ? 'human' : 'ai', $type );
			if ( 'image' !== $type && 0 === strpos( $item['key'], 'alt:' ) ) {
				$alts[ (int) substr( $item['key'], 4 ) ] = array( array( '', $current ), $stored );
			}
			$done_now[] = array_merge( $items[ $n ], array( 'old' => $current ) );
			$applied++;
		}

		$synced = self::sync_alts( $post_id, $alts );
		foreach ( $items as $n => $item ) {
			if ( 0 === strpos( $item['key'], 'alt:' ) && isset( $synced[ (int) substr( $item['key'], 4 ) ] ) ) {
				$items[ $n ]['in_content'] = $synced[ (int) substr( $item['key'], 4 ) ];
			}
			// Our own later changes to the page (FAQ, alt text) must not look like a human edit.
			if ( 'post:post_content' === $item['key'] && 'applied' === $item['status'] && isset( $item['hash'] ) ) {
				$this_run = 'applied' !== ( $row['payload']['items'][ $n ]['status'] ?? '' );
				if ( $this_run || md5( $before ) === $item['hash'] ) {
					$items[ $n ]['hash'] = md5( self::current( 'post:post_content', $post_id, $type ) );
				}
			}
		}

		$payload = array_merge( $row['payload'], array( 'items' => $items ) );
		if ( $applied ) {
			if ( 'image' !== $type ) {
				self::refresh( $post_id, $type );
			}
			self::fresh( $post_id, '', $type );
			$payload['fp'] = self::fp( $type, $post_id ); // Our own change is not an outside edit.
			$checks        = 'image' === $type ? array() : apply_filters( 'seo_suite_ai_checks', array(), $type, $post_id, $done_now );
			if ( $checks ) {
				$payload['checks'] = $checks;
			}
			do_action( 'seo_suite_ai_applied', $type, $post_id, $done_now, array( 'proposal' => $id, 'override' => $overrode ? $reason : '', 'reason' => isset( $row['payload']['rationale'] ) ? $row['payload']['rationale'] : '', 'auto' => $trusted ) + ( 'image' === $type ? array( 'strategy' => 'minor' ) : array() ) );
		}
		$status = self::final_status( $items );
		if ( 'pending' === $status && 'outdated' === $row['status'] ) {
			$status = 'outdated';
		}
		Store::update(
			$id,
			array(
				'payload'    => $payload,
				'status'     => $status,
				'applied_at' => $applied ? gmdate( 'Y-m-d H:i:s' ) : ( $row['applied_at'] ?? null ),
				'note'       => $errors ? implode( ' ', array_slice( $errors, 0, 2 ) ) : $row['note'],
			)
		);
		return array(
			'applied' => $applied,
			'status'  => $status,
			'items'   => $items,
			'checks'  => isset( $payload['checks'] ) ? $payload['checks'] : array(),
		);
	}

	public static function reject( $id, $keys = null, $reason = '' ) {
		$row = Store::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Proposal not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		if ( ! self::can( self::type( $row ), $row['object_id'] ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		$items = $row['payload']['items'] ?? array();
		$gone  = array();
		foreach ( $items as $n => $item ) {
			if ( in_array( $item['status'], array( 'pending', 'stale' ), true ) && ( null === $keys || in_array( $item['key'], (array) $keys, true ) ) ) {
				$items[ $n ]['status'] = 'rejected';
				$gone[]                = $items[ $n ];
			}
		}
		$status = self::final_status( $items );
		Store::update( $id, array( 'payload' => array_merge( $row['payload'], array( 'items' => $items ) ), 'status' => $status ) );
		if ( $gone ) {
			do_action( 'seo_suite_ai_rejected', self::type( $row ), $row['object_id'], $gone, mb_substr( trim( (string) $reason ), 0, 500 ) );
		}
		return array( 'status' => $status, 'items' => $items );
	}

	/** Put the old values back for everything that was applied. */
	public static function revert( $id, $force = false ) {
		$row = Store::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Proposal not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$post_id = $row['object_id'];
		$type    = self::type( $row );
		if ( ! self::can( $type, $post_id ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		$items    = $row['payload']['items'] ?? array();
		$reverted = 0;
		$alts     = array();
		foreach ( $items as $n => $item ) {
			if ( 'applied' !== $item['status'] || ! self::valid_key( $item['key'], $type, $post_id ) ) {
				continue;
			}
			self::fresh( $post_id, $item['key'], $type );
			$current = self::current( $item['key'], $post_id, $type );
			$ours    = isset( $item['hash'] ) ? md5( $current ) === $item['hash'] : $current === $item['new'];
			if ( ! $force && 'faq:append' !== $item['key'] && ! $ours ) {
				$items[ $n ]['status'] = 'kept';
				continue;
			}
			$done = self::write( $item['key'], $post_id, $item['old'], $type );
			if ( ! is_wp_error( $done ) ) {
				$items[ $n ]['status'] = 'reverted';
				// The old text belongs to whoever had written it.
				$owner = isset( $item['own'] ) && in_array( $item['own'], array( 'ai', 'imported' ), true ) ? $item['own'] : 'human';
				Ownership::mark( $item['key'], $post_id, self::current( $item['key'], $post_id, $type ), $owner, $type );
				if ( ! empty( $item['in_content'] ) ) {
					$alts[ (int) substr( $item['key'], 4 ) ] = array( array( $current ), $item['old'] );
				}
				$reverted++;
			}
		}
		self::sync_alts( $post_id, $alts );
		if ( $reverted ) {
			if ( 'image' !== $type ) {
				self::refresh( $post_id, $type );
			}
			do_action( 'seo_suite_ai_reverted', $type, $post_id, $id );
		}
		$left   = 0;
		foreach ( $items as $i ) {
			if ( 'applied' === $i['status'] ) {
				$left++;
			}
		}
		$status = $left ? 'applied' : 'reverted';
		Store::update( $id, array( 'payload' => array_merge( $row['payload'], array( 'items' => $items ) ), 'status' => $status ) );
		return array( 'reverted' => $reverted, 'status' => $status, 'items' => $items );
	}
}
