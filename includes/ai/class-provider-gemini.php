<?php
/**
 * Google Gemini (generateContent API).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Provider_Gemini extends Provider {

	public function id() {
		return 'gemini';
	}

	public function supports( $cap ) {
		return 'web' === $cap;
	}

	public function complete( $system, $user, array $opts = array() ) {
		// Gemini 2.5 models spend part of the budget on thinking, so leave extra room.
		$gen     = array( 'maxOutputTokens' => max( 1024, isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 2000 ) * 2 );
		$payload = array(
			'systemInstruction' => array( 'parts' => array( array( 'text' => (string) $system ) ) ),
			'contents'          => array( array( 'role' => 'user', 'parts' => array( array( 'text' => (string) $user ) ) ) ),
		);
		if ( ! empty( $opts['web_search'] ) ) {
			$payload['tools'] = array( array( 'google_search' => new \stdClass() ) );
		} elseif ( ! empty( $opts['json'] ) ) {
			$gen['responseMimeType'] = 'application/json';
		}
		$payload['generationConfig'] = $gen;

		$body = $this->post_json(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $this->model ) . ':generateContent',
			array( 'x-goog-api-key' => $this->key ),
			$payload,
			$opts
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( ! empty( $body['promptFeedback']['blockReason'] ) ) {
			return new \WP_Error( 'seo_suite_ai_blocked', __( 'Gemini blocked this request.', 'seo-suite' ) );
		}
		$cand = isset( $body['candidates'][0] ) ? $body['candidates'][0] : array();
		$text = '';
		foreach ( (array) ( isset( $cand['content']['parts'] ) ? $cand['content']['parts'] : array() ) as $part ) {
			if ( is_array( $part ) && isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$text .= $part['text'];
			}
		}
		if ( isset( $cand['finishReason'] ) && 'MAX_TOKENS' === $cand['finishReason'] ) {
			return new \WP_Error( 'seo_suite_ai_truncated', __( 'The AI answer was cut off. Try again or use a shorter page.', 'seo-suite' ) );
		}
		if ( '' === trim( $text ) ) {
			return new \WP_Error( 'seo_suite_ai_empty', __( 'The AI service returned no text.', 'seo-suite' ) );
		}
		return array(
			'text'       => $text,
			'tokens_in'  => isset( $body['usageMetadata']['promptTokenCount'] ) ? (int) $body['usageMetadata']['promptTokenCount'] : 0,
			'tokens_out' => isset( $body['usageMetadata']['candidatesTokenCount'] ) ? (int) $body['usageMetadata']['candidatesTokenCount'] : 0,
		);
	}
}
