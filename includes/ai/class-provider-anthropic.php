<?php
/**
 * Anthropic (Claude) Messages API.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Provider_Anthropic extends Provider {

	public function id() {
		return 'anthropic';
	}

	public function supports( $cap ) {
		return in_array( $cap, array( 'web', 'vision' ), true );
	}

	public function headers() {
		return array(
			'x-api-key'         => $this->key,
			'anthropic-version' => '2023-06-01',
		);
	}

	public function complete( $system, $user, array $opts = array() ) {
		$body = $this->post_json( 'https://api.anthropic.com/v1/messages', $this->headers(), $this->payload( $system, $user, $opts ), $opts );
		return is_wp_error( $body ) ? $body : $this->parse( $body );
	}

	/** The request body; a batch takes the same. */
	public function payload( $system, $user, array $opts = array() ) {
		$content = array();
		foreach ( self::images( $opts ) as $img ) {
			if ( $img['id'] ) {
				$content[] = array(
					'type' => 'text',
					'text' => 'Image ID ' . $img['id'] . ':',
				);
			}
			$content[] = array(
				'type'   => 'image',
				'source' => '' === $img['url'] ? array(
					'type'       => 'base64',
					'media_type' => $img['mime'],
					'data'       => $img['data'],
				) : array(
					'type' => 'url',
					'url'  => $img['url'],
				),
			);
		}
		$content[] = array(
			'type' => 'text',
			'text' => (string) $user,
		);

		$payload = array(
			'model'      => $this->model,
			'max_tokens' => $this->output_limit( $opts ),
			'system'     => (string) $system,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => $content,
				),
			),
		);
		if ( ! empty( $opts['web_search'] ) ) {
			$payload['tools'] = array(
				array(
					'type'     => 'web_search_20250305',
					'name'     => 'web_search',
					'max_uses' => $this->max_searches( $opts ),
				),
			);
		}

		return $payload;
	}

	/** @return array|\WP_Error */
	public function parse( array $body ) {
		$text = '';
		$src  = array();
		foreach ( (array) ( isset( $body['content'] ) ? $body['content'] : array() ) as $block ) {
			if ( is_array( $block ) && isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
				foreach ( isset( $block['citations'] ) && is_array( $block['citations'] ) ? $block['citations'] : array() as $c ) {
					if ( ! empty( $c['url'] ) ) {
						$src[ (string) $c['url'] ] = array( 'url' => (string) $c['url'], 'title' => isset( $c['title'] ) ? (string) $c['title'] : '' );
					}
				}
			}
		}
		$tin  = isset( $body['usage']['input_tokens'] ) ? (int) $body['usage']['input_tokens'] : 0;
		$tout = isset( $body['usage']['output_tokens'] ) ? (int) $body['usage']['output_tokens'] : 0;
		foreach ( array( 'cache_creation_input_tokens', 'cache_read_input_tokens' ) as $k ) {
			$tin += isset( $body['usage'][ $k ] ) ? (int) $body['usage'][ $k ] : 0;
		}
		$this->searches = isset( $body['usage']['server_tool_use']['web_search_requests'] ) ? (int) $body['usage']['server_tool_use']['web_search_requests'] : 0;

		$stop = isset( $body['stop_reason'] ) ? $body['stop_reason'] : '';
		if ( 'refusal' === $stop ) {
			return self::refused( $tin, $tout );
		}
		if ( 'max_tokens' === $stop ) {
			return self::truncated( $tin, $tout );
		}
		if ( '' === trim( $text ) ) {
			return self::no_text( $tin, $tout );
		}
		return array(
			'text'       => $text,
			'tokens_in'  => $tin,
			'tokens_out' => $tout,
			'sources'    => array_values( $src ),
		);
	}
}
