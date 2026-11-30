<?php
/**
 * Any service that speaks the OpenAI "chat completions" format:
 * DeepSeek, Mistral, xAI (Grok), OpenRouter.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Provider_Compat extends Provider {

	/** @var string */
	private $id;

	/** @var string */
	private $base;

	public function __construct( $key, $model, $id, $base ) {
		parent::__construct( $key, $model );
		$this->id   = (string) $id;
		$this->base = rtrim( (string) $base, '/' );
	}

	public function id() {
		return $this->id;
	}

	public function complete( $system, $user, array $opts = array() ) {
		$payload = array(
			'model'      => $this->model,
			'max_tokens' => $this->output_limit( $opts ),
			'messages'   => array(
				array( 'role' => 'system', 'content' => (string) $system ),
				array( 'role' => 'user', 'content' => (string) $user ),
			),
		);
		// OpenRouter routes to many models and not all accept response_format; the prompt demands JSON anyway.
		if ( ! empty( $opts['json'] ) && 'openrouter' !== $this->id ) {
			$payload['response_format'] = array( 'type' => 'json_object' );
		}
		$headers = array( 'Authorization' => 'Bearer ' . $this->key );
		if ( 'openrouter' === $this->id ) {
			$headers['HTTP-Referer'] = home_url( '/' );
			$headers['X-Title']      = 'SEO Suite';
		}

		$body = $this->post_json( $this->base . '/chat/completions', $headers, $payload, $opts );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$choice = isset( $body['choices'][0] ) ? $body['choices'][0] : array();
		$text   = isset( $choice['message']['content'] ) && is_string( $choice['message']['content'] ) ? $choice['message']['content'] : '';
		$tin  = isset( $body['usage']['prompt_tokens'] ) ? (int) $body['usage']['prompt_tokens'] : 0;
		$tout = isset( $body['usage']['completion_tokens'] ) ? (int) $body['usage']['completion_tokens'] : 0;
		if ( isset( $choice['finish_reason'] ) && 'length' === $choice['finish_reason'] ) {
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
