<?php
/**
 * Entry point for every AI request: limit check, provider call, JSON parsing, logging.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

defined( 'ABSPATH' ) || exit;

final class Client {

	/** @return Provider|\WP_Error */
	public static function provider() {
		$id  = (string) Settings::get( 'provider' );
		$key = Secrets::get( $id );
		if ( '' === $key ) {
			return new \WP_Error( 'seo_suite_ai_nokey', __( 'No API key saved for the selected AI provider.', 'seo-suite' ), array( 'status' => 400 ) );
		}
		$model = Settings::model( $id );
		$meta  = Settings::providers();
		switch ( $id ) {
			case 'openai':
				return new Provider_Openai( $key, $model );
			case 'gemini':
				return new Provider_Gemini( $key, $model );
			case 'deepseek':
			case 'mistral':
			case 'xai':
			case 'openrouter':
				return new Provider_Compat( $key, $model, $id, $meta[ $id ]['base'] );
		}
		return new Provider_Anthropic( $key, $model );
	}

	/**
	 * Run one request.
	 *
	 * @param string $kind      generate|research|competitor|test.
	 * @param int    $object_id Related post ID (0 if none).
	 * @return array{text:string,data:?array,tokens_in:int,tokens_out:int,provider:string,model:string}|\WP_Error
	 */
	public static function ask( $kind, $object_id, $system, $user, array $opts = array() ) {
		$limit = (int) Settings::get( 'daily_limit' );
		if ( 'test' !== $kind && $limit > 0 && Store::usage_today() >= $limit ) {
			return new \WP_Error(
				'seo_suite_ai_limit',
				sprintf( /* translators: %d: requests per day */ __( 'The daily AI request limit (%d) has been reached. Raise it in the AI Agent settings or try again tomorrow.', 'seo-suite' ), $limit ),
				array( 'status' => 429 )
			);
		}
		$provider = self::provider();
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		// Drop options the provider cannot honour instead of failing.
		$web_wanted = ! empty( $opts['web_search'] );
		if ( $web_wanted && ! $provider->supports( 'web' ) ) {
			unset( $opts['web_search'], $opts['max_searches'] );
		}
		if ( ! empty( $opts['images'] ) && ! $provider->supports( 'vision' ) ) {
			unset( $opts['images'] );
		}

		$res = $provider->complete( $system, $user, $opts );
		if ( is_wp_error( $res ) ) {
			Store::log( $kind, $object_id, $provider->id(), $provider->model(), 0, 0, false, $res->get_error_message() );
			return $res;
		}

		$data = null;
		if ( ! empty( $opts['json'] ) ) {
			$data = self::parse_json( $res['text'] );
			if ( null === $data ) {
				Store::log( $kind, $object_id, $provider->id(), $provider->model(), $res['tokens_in'], $res['tokens_out'], false, 'Invalid JSON in the AI answer.' );
				return new \WP_Error( 'seo_suite_ai_json', __( 'The AI answer could not be read. Try again.', 'seo-suite' ), array( 'status' => 502 ) );
			}
		}
		Store::log( $kind, $object_id, $provider->id(), $provider->model(), $res['tokens_in'], $res['tokens_out'], true );

		$res['web_search_used'] = ! empty( $opts['web_search'] );
		$res['data']     = $data;
		$res['provider'] = $provider->id();
		$res['model']    = $provider->model();
		return $res;
	}

	/** Decode a JSON object from model output (tolerates fences and surrounding text). */
	public static function parse_json( $text ) {
		$t = trim( (string) $text );
		$t = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $t );
		$d = json_decode( $t, true );
		if ( is_array( $d ) ) {
			return $d;
		}
		$start = strpos( $t, '{' );
		$end   = strrpos( $t, '}' );
		if ( false !== $start && false !== $end && $end > $start ) {
			$d = json_decode( substr( $t, $start, $end - $start + 1 ), true );
			if ( is_array( $d ) ) {
				return $d;
			}
		}
		return null;
	}
}
