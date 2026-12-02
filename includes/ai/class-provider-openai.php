<?php
/**
 * OpenAI (ChatGPT) Responses API.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Provider_Openai extends Provider {

	public function id() {
		return 'openai';
	}

	public function supports( $cap ) {
		return in_array( $cap, array( 'web', 'vision' ), true );
	}

	public function complete( $system, $user, array $opts = array() ) {
		$parts = array();
		foreach ( self::images( $opts ) as $img ) {
			if ( $img['id'] ) {
				$parts[] = array(
					'type' => 'input_text',
					'text' => 'Image ID ' . $img['id'] . ':',
				);
			}
			$parts[] = array(
				'type'      => 'input_image',
				'image_url' => '' === $img['url'] ? 'data:' . $img['mime'] . ';base64,' . $img['data'] : $img['url'],
			);
		}
		$parts[] = array(
			'type' => 'input_text',
			'text' => (string) $user,
		);

		$payload = array(
			'model'             => $this->model,
			'instructions'      => (string) $system,
			'input'             => array(
				array(
					'role'    => 'user',
					'content' => $parts,
				),
			),
			'max_output_tokens' => $this->output_limit( $opts ),
			'store'             => false,
		);
		if ( ! empty( $opts['web_search'] ) ) {
			$payload['tools']          = array( array( 'type' => 'web_search' ) );
			$payload['max_tool_calls'] = $this->max_searches( $opts );
		} elseif ( ! empty( $opts['json'] ) ) {
			$payload['text'] = array( 'format' => array( 'type' => 'json_object' ) );
		}

		$body = $this->post_json(
			'https://api.openai.com/v1/responses',
			array( 'Authorization' => 'Bearer ' . $this->key ),
			$payload,
			$opts
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$text = '';
		$src  = array();

		$this->searches = 0;
		foreach ( (array) ( isset( $body['output'] ) ? $body['output'] : array() ) as $item ) {
			if ( is_array( $item ) && isset( $item['type'] ) && 'web_search_call' === $item['type'] ) {
				$this->searches++;
			}
			if ( ! is_array( $item ) || ! isset( $item['type'] ) || 'message' !== $item['type'] ) {
				continue;
			}
			foreach ( (array) ( isset( $item['content'] ) ? $item['content'] : array() ) as $c ) {
				if ( is_array( $c ) && isset( $c['type'], $c['text'] ) && 'output_text' === $c['type'] ) {
					$text .= $c['text'];
					foreach ( isset( $c['annotations'] ) && is_array( $c['annotations'] ) ? $c['annotations'] : array() as $a ) {
						if ( isset( $a['type'], $a['url'] ) && 'url_citation' === $a['type'] ) {
							$src[ (string) $a['url'] ] = array( 'url' => (string) $a['url'], 'title' => isset( $a['title'] ) ? (string) $a['title'] : '' );
						}
					}
				}
			}
		}
		$tin  = isset( $body['usage']['input_tokens'] ) ? (int) $body['usage']['input_tokens'] : 0;
		$tout = isset( $body['usage']['output_tokens'] ) ? (int) $body['usage']['output_tokens'] : 0;
		if ( isset( $body['status'] ) && 'incomplete' === $body['status'] ) {
			$why = isset( $body['incomplete_details']['reason'] ) ? $body['incomplete_details']['reason'] : '';
			return 'content_filter' === $why ? self::refused( $tin, $tout ) : self::truncated( $tin, $tout );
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
