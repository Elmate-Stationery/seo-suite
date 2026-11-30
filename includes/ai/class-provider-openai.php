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
		if ( ! empty( $opts['images'] ) ) {
			foreach ( (array) $opts['images'] as $url ) {
				$parts[] = array(
					'type'      => 'input_image',
					'image_url' => (string) $url,
				);
			}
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
			'max_output_tokens' => isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 2000,
			'store'             => false,
		);
		if ( ! empty( $opts['web_search'] ) ) {
			$payload['tools'] = array( array( 'type' => 'web_search' ) );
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
		foreach ( (array) ( isset( $body['output'] ) ? $body['output'] : array() ) as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['type'] ) || 'message' !== $item['type'] ) {
				continue;
			}
			foreach ( (array) ( isset( $item['content'] ) ? $item['content'] : array() ) as $c ) {
				if ( is_array( $c ) && isset( $c['type'], $c['text'] ) && 'output_text' === $c['type'] ) {
					$text .= $c['text'];
				}
			}
		}
		if ( isset( $body['status'] ) && 'incomplete' === $body['status'] ) {
			return new \WP_Error( 'seo_suite_ai_truncated', __( 'The AI answer was cut off. Try again or use a shorter page.', 'seo-suite' ) );
		}
		if ( '' === trim( $text ) ) {
			return new \WP_Error( 'seo_suite_ai_empty', __( 'The AI service returned no text.', 'seo-suite' ) );
		}
		return array(
			'text'       => $text,
			'tokens_in'  => isset( $body['usage']['input_tokens'] ) ? (int) $body['usage']['input_tokens'] : 0,
			'tokens_out' => isset( $body['usage']['output_tokens'] ) ? (int) $body['usage']['output_tokens'] : 0,
		);
	}
}
