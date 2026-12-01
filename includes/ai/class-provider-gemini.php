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
		// Google takes no maximum number of searches, so this is off unless the owner accepts that.
		return 'web' === $cap && Settings::get( 'web_uncapped' );
	}

	public function caps_searches() {
		return false;
	}

	public function max_searches( array $opts ) {
		return 10; // Not a limit of the service, only what is reserved.
	}

	public function complete( $system, $user, array $opts = array() ) {
		$gen     = array( 'maxOutputTokens' => $this->output_limit( $opts ) );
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
		$usage = isset( $body['usageMetadata'] ) && is_array( $body['usageMetadata'] ) ? $body['usageMetadata'] : array();
		$tin   = isset( $usage['promptTokenCount'] ) ? (int) $usage['promptTokenCount'] : 0;

		$this->searches = isset( $body['candidates'][0]['groundingMetadata']['webSearchQueries'] ) ? count( (array) $body['candidates'][0]['groundingMetadata']['webSearchQueries'] ) : 0;
		if ( ! empty( $body['promptFeedback']['blockReason'] ) ) {
			return self::unusable( 'seo_suite_ai_blocked', __( 'Gemini blocked this request.', 'seo-suite' ), $tin, 0 );
		}
		$cand = isset( $body['candidates'][0] ) ? $body['candidates'][0] : array();
		$text = '';
		foreach ( (array) ( isset( $cand['content']['parts'] ) ? $cand['content']['parts'] : array() ) as $part ) {
			if ( is_array( $part ) && isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$text .= $part['text'];
			}
		}
		$tout = ( isset( $usage['candidatesTokenCount'] ) ? (int) $usage['candidatesTokenCount'] : 0 ) + ( isset( $usage['thoughtsTokenCount'] ) ? (int) $usage['thoughtsTokenCount'] : 0 );
		if ( isset( $cand['finishReason'] ) && 'MAX_TOKENS' === $cand['finishReason'] ) {
			return self::truncated( $tin, $tout );
		}
		if ( '' === trim( $text ) ) {
			return self::no_text( $tin, $tout );
		}
		$src = array();
		foreach ( isset( $cand['groundingMetadata']['groundingChunks'] ) && is_array( $cand['groundingMetadata']['groundingChunks'] ) ? $cand['groundingMetadata']['groundingChunks'] : array() as $g ) {
			if ( ! empty( $g['web']['uri'] ) ) { // The address is a redirect of Google; the title is the domain.
				$src[] = array( 'url' => (string) $g['web']['uri'], 'title' => isset( $g['web']['title'] ) ? (string) $g['web']['title'] : '' );
			}
		}
		return array(
			'text'       => $text,
			'tokens_in'  => $tin,
			'tokens_out' => $tout,
			'sources'    => $src,
		);
	}
}
