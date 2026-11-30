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

	public function complete( $system, $user, array $opts = array() ) {
		$content = array();
		if ( ! empty( $opts['images'] ) ) {
			foreach ( (array) $opts['images'] as $url ) {
				$content[] = array(
					'type'   => 'image',
					'source' => array(
						'type' => 'url',
						'url'  => (string) $url,
					),
				);
			}
		}
		$content[] = array(
			'type' => 'text',
			'text' => (string) $user,
		);

		$payload = array(
			'model'      => $this->model,
			'max_tokens' => isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 2000,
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
					'max_uses' => isset( $opts['max_searches'] ) ? (int) $opts['max_searches'] : 5,
				),
			);
		}

		$body = $this->post_json(
			'https://api.anthropic.com/v1/messages',
			array(
				'x-api-key'         => $this->key,
				'anthropic-version' => '2023-06-01',
			),
			$payload,
			$opts
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$text = '';
		foreach ( (array) ( isset( $body['content'] ) ? $body['content'] : array() ) as $block ) {
			if ( is_array( $block ) && isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
			}
		}
		if ( isset( $body['stop_reason'] ) && 'max_tokens' === $body['stop_reason'] ) {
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
