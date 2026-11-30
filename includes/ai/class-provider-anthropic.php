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
		foreach ( self::images( $opts ) as $img ) {
			if ( $img['id'] ) {
				$content[] = array(
					'type' => 'text',
					'text' => 'Image ID ' . $img['id'] . ':',
				);
			}
			$content[] = array(
				'type'   => 'image',
				'source' => array(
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
		$tin  = isset( $body['usage']['input_tokens'] ) ? (int) $body['usage']['input_tokens'] : 0;
		$tout = isset( $body['usage']['output_tokens'] ) ? (int) $body['usage']['output_tokens'] : 0;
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
		);
	}
}
