<?php
/**
 * Image lookup helper returning url, size and mime.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Frontend;

defined( 'ABSPATH' ) || exit;

final class Image {

	/**
	 * @param int    $attachment_id Attachment id (0 if unknown).
	 * @param string $url           Image URL (used when no id is given).
	 * @return array{url:string,width:int,height:int,type:string,id:int}|null
	 */
	public static function resolve( $attachment_id = 0, $url = '' ) {
		$attachment_id = (int) $attachment_id;
		if ( ! $attachment_id && $url ) {
			$attachment_id = (int) attachment_url_to_postid( $url );
		}
		if ( $attachment_id ) {
			$src = wp_get_attachment_image_src( $attachment_id, 'full' );
			if ( $src ) {
				return array(
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'type'   => (string) get_post_mime_type( $attachment_id ),
					'id'     => $attachment_id,
				);
			}
		}
		if ( $url ) {
			$ext  = strtolower( pathinfo( wp_parse_url( $url, PHP_URL_PATH ) ? wp_parse_url( $url, PHP_URL_PATH ) : '', PATHINFO_EXTENSION ) );
			$mime = array(
				'jpg'  => 'image/jpeg',
				'jpeg' => 'image/jpeg',
				'png'  => 'image/png',
				'gif'  => 'image/gif',
				'webp' => 'image/webp',
				'avif' => 'image/avif',
			);
			return array(
				'url'    => $url,
				'width'  => 0,
				'height' => 0,
				'type'   => isset( $mime[ $ext ] ) ? $mime[ $ext ] : '',
				'id'     => 0,
			);
		}
		return null;
	}
}
