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

	/** Keys that change visitor-facing page text (never auto-applied in "SEO fields" mode). */
	public static function is_content_key( $key ) {
		return 0 === strpos( $key, 'post:' );
	}

	/** Allowed write targets. */
	private static function valid_key( $key ) {
		return (bool) preg_match( '/^(meta:(title|metadesc|focuskw|og_title|og_desc)|alt:\d+|post:(post_title|post_excerpt|post_content)|faq:append)$/', $key );
	}

	/** Current stored value for a change key. */
	public static function current( $key, $post_id ) {
		list( $type, $name ) = array_pad( explode( ':', $key, 2 ), 2, '' );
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

	private static function write( $key, $post_id, $value ) {
		list( $type, $name ) = array_pad( explode( ':', $key, 2 ), 2, '' );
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
				$result = wp_update_post( wp_slash( array( 'ID' => (int) $post_id, 'post_content' => $content ) ), true );
				break;
			case 'post':
				if ( 'post_title' === $name ) {
					$value = sanitize_text_field( $value );
				} elseif ( 'post_excerpt' === $name ) {
					$value = sanitize_textarea_field( $value );
				} else {
					$value = wp_kses_post( $value );
				}
				$result = wp_update_post( wp_slash( array( 'ID' => (int) $post_id, $name => $value ) ), true );
				if ( function_exists( 'wc_delete_product_transients' ) && 'product' === get_post_type( $post_id ) ) {
					wc_delete_product_transients( $post_id );
				}
				break;
		}
		self::$busy = false;
		return is_wp_error( $result ) ? $result : true;
	}

	private static function refresh( $post_id ) {
		Builder::build_post( $post_id );
		do_action( 'seo_suite_content_changed', $post_id );
	}

	/** Row status from its items. */
	private static function final_status( array $items, $fallback = 'pending' ) {
		$applied = 0;
		$pending = 0;
		foreach ( $items as $i ) {
			if ( 'applied' === $i['status'] ) {
				$applied++;
			} elseif ( 'pending' === $i['status'] ) {
				$pending++;
			}
		}
		if ( $pending ) {
			return $applied ? 'pending' : $fallback;
		}
		return $applied ? 'applied' : 'rejected';
	}

	/**
	 * Apply pending items.
	 *
	 * @param int        $id      Proposal ID.
	 * @param string[]|null $keys Only these keys (null = all).
	 * @param array      $edits   key => replacement text typed by the reviewer.
	 * @param bool       $force   Overwrite even if the value changed since the proposal was made.
	 * @param bool       $trusted Skip the capability check (background automation).
	 * @return array|\WP_Error
	 */
	public static function apply( $id, $keys = null, array $edits = array(), $force = false, $trusted = false ) {
		$row = Store::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Proposal not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$post_id = $row['object_id'];
		if ( ! $trusted && ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'seo_suite_ai_nopost', __( 'The content no longer exists.', 'seo-suite' ), array( 'status' => 404 ) );
		}

		$items   = $row['payload']['items'] ?? array();
		$applied = 0;
		$errors  = array();
		foreach ( $items as $n => $item ) {
			if ( 'pending' !== $item['status'] || ( null !== $keys && ! in_array( $item['key'], (array) $keys, true ) ) ) {
				continue;
			}
			if ( ! self::valid_key( $item['key'] ) ) {
				$items[ $n ]['status'] = 'rejected';
				continue;
			}
			$new = isset( $edits[ $item['key'] ] ) ? (string) $edits[ $item['key'] ] : $item['new'];
			if ( isset( $edits[ $item['key'] ] ) ) {
				$items[ $n ]['new'] = $new;
			}
			if ( ! $force && self::current( $item['key'], $post_id ) !== $item['old'] ) {
				$items[ $n ]['status'] = 'stale';
				continue;
			}
			$done = self::write( $item['key'], $post_id, $new );
			if ( is_wp_error( $done ) ) {
				$items[ $n ]['status'] = 'failed';
				$errors[]              = $done->get_error_message();
				continue;
			}
			$items[ $n ]['status'] = 'applied';
			$applied++;
		}

		if ( $applied ) {
			self::refresh( $post_id );
		}
		$status = self::final_status( $items );
		Store::update(
			$id,
			array(
				'payload'    => array_merge( $row['payload'], array( 'items' => $items ) ),
				'status'     => $status,
				'applied_at' => $applied ? gmdate( 'Y-m-d H:i:s' ) : null,
				'note'       => $errors ? implode( ' ', array_slice( $errors, 0, 2 ) ) : $row['note'],
			)
		);
		return array(
			'applied' => $applied,
			'status'  => $status,
			'items'   => $items,
		);
	}

	public static function reject( $id, $keys = null ) {
		$row = Store::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Proposal not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $row['object_id'] ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		$items = $row['payload']['items'] ?? array();
		foreach ( $items as $n => $item ) {
			if ( 'pending' === $item['status'] && ( null === $keys || in_array( $item['key'], (array) $keys, true ) ) ) {
				$items[ $n ]['status'] = 'rejected';
			}
		}
		$status = self::final_status( $items );
		Store::update( $id, array( 'payload' => array_merge( $row['payload'], array( 'items' => $items ) ), 'status' => $status ) );
		return array( 'status' => $status, 'items' => $items );
	}

	/** Put the old values back for everything that was applied. */
	public static function revert( $id, $force = false ) {
		$row = Store::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'seo_suite_ai_missing', __( 'Proposal not found.', 'seo-suite' ), array( 'status' => 404 ) );
		}
		$post_id = $row['object_id'];
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'seo_suite_forbidden', __( 'You cannot edit this content.', 'seo-suite' ), array( 'status' => 403 ) );
		}
		$items    = $row['payload']['items'] ?? array();
		$reverted = 0;
		foreach ( $items as $n => $item ) {
			if ( 'applied' !== $item['status'] || ! self::valid_key( $item['key'] ) ) {
				continue;
			}
			if ( ! $force && 'faq:append' !== $item['key'] && self::current( $item['key'], $post_id ) !== $item['new'] ) {
				$items[ $n ]['status'] = 'stale';
				continue;
			}
			$done = self::write( $item['key'], $post_id, $item['old'] );
			if ( ! is_wp_error( $done ) ) {
				$items[ $n ]['status'] = 'reverted';
				$reverted++;
			}
		}
		if ( $reverted ) {
			self::refresh( $post_id );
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
