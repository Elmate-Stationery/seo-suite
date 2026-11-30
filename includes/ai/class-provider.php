<?php
/**
 * Base class for AI providers: HTTP, retries and error handling.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

abstract class Provider {

	/** @var string */
	protected $key;

	/** @var string */
	protected $model;

	public function __construct( $key, $model ) {
		$this->key   = (string) $key;
		$this->model = (string) $model;
	}

	abstract public function id();

	/** Capabilities: web (built-in web search), vision (image input). */
	public function supports( $cap ) {
		return false;
	}

	/**
	 * Send one prompt.
	 *
	 * Options: json (bool), max_tokens (int), images (string[] URLs), web_search (bool),
	 * max_searches (int), timeout (int seconds), retries (int).
	 *
	 * @return array{text:string,tokens_in:int,tokens_out:int}|\WP_Error
	 */
	abstract public function complete( $system, $user, array $opts = array() );

	public function model() {
		return $this->model;
	}

	/** POST JSON and return the decoded body. Never exposes the API key in errors. */
	protected function post_json( $url, array $headers, array $payload, array $opts ) {
		$timeout = isset( $opts['timeout'] ) ? max( 10, (int) $opts['timeout'] ) : ( ! empty( $opts['web_search'] ) ? 120 : 75 );
		$retries = isset( $opts['retries'] ) ? max( 0, (int) $opts['retries'] ) : 2;
		$headers = array_merge( array( 'Content-Type' => 'application/json' ), $headers );
		$last    = null;

		for ( $attempt = 0; $attempt <= $retries; $attempt++ ) {
			if ( $attempt > 0 ) {
				sleep( 2 * $attempt ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions
			}
			$res = wp_remote_post(
				$url,
				array(
					'timeout' => $timeout,
					'headers' => $headers,
					'body'    => wp_json_encode( $payload ),
				)
			);
			if ( is_wp_error( $res ) ) {
				$last = new \WP_Error( 'seo_suite_ai_http', sprintf( /* translators: %s: error message */ __( 'Could not reach the AI service: %s', 'seo-suite' ), $res->get_error_message() ) );
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( $code >= 200 && $code < 300 && is_array( $body ) ) {
				return $body;
			}
			$message = '';
			if ( is_array( $body ) && isset( $body['error'] ) ) {
				$message = is_array( $body['error'] ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : ( is_string( $body['error'] ) ? $body['error'] : '' );
			}
			$message = '' !== $message ? $message : (string) wp_remote_retrieve_response_message( $res );
			$last    = new \WP_Error(
				'seo_suite_ai_api',
				sprintf( /* translators: 1: HTTP status, 2: message */ __( 'AI service error (%1$d): %2$s', 'seo-suite' ), $code, substr( wp_strip_all_tags( $message ), 0, 300 ) ),
				array( 'status' => 401 === $code || 403 === $code ? 400 : 502 )
			);
			if ( 429 !== $code && $code < 500 ) {
				break; // Client errors (bad key, bad model) will not fix themselves.
			}
		}
		return $last ? $last : new \WP_Error( 'seo_suite_ai_http', __( 'The AI service did not answer.', 'seo-suite' ) );
	}
}
