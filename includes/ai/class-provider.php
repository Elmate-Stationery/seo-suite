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

	/** @var int Log id of the answered request that still has to be settled. */
	public $bill = 0;

	/** @var int Web searches the last answer used. */
	public $searches = 0;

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
	 * Options: json (bool), max_tokens (int, room for the answer itself), boost (int multiplier used
	 * after a truncated answer), images (array of array{id:int,url:string}), web_search (bool),
	 * max_searches (int), timeout (int seconds), retries (int), booked (bool, the caller has reserved the cost).
	 *
	 * @return array{text:string,tokens_in:int,tokens_out:int}|\WP_Error
	 */
	abstract public function complete( $system, $user, array $opts = array() );

	public function model() {
		return $this->model;
	}

	/** Models that spend part of the output limit on thinking before they answer. */
	public function is_reasoning() {
		return (bool) preg_match( '/(^|\/)(gpt-[5-9](?![\w.-]*chat)|o[1-9](-|$))|claude-(fable|mythos|opus|sonnet|haiku)-([5-9]|\d{2})(?!\d)|gemini-(2\.5|[3-9])|grok-(3-mini|[4-9])|deepseek-(reasoner|r\d)|magistral|qwq|thinking|reasoning/i', $this->model );
	}

	/** Largest output the model accepts (a cautious guess for unknown models). */
	protected function output_cap() {
		$caps = array(
			'/claude-3-(haiku|opus|sonnet)/i' => 4096,
			'/claude-3-5/i'                   => 8192,
			'/gpt-(3\.5|4-turbo|4-\d{4})/i'   => 4096,
			'/gpt-4o/i'                       => 16384,
			'/deepseek-chat/i'                => 8192,
			'/gemini-(1|2\.0)/i'              => 8192,
		);
		foreach ( $caps as $pattern => $cap ) {
			if ( preg_match( $pattern, $this->model ) ) {
				return $cap;
			}
		}
		return 32000;
	}

	/** Can the service be told a maximum number of web searches? */
	public function caps_searches() {
		return true;
	}

	/** The most web searches one request may make. */
	public function max_searches( array $opts ) {
		return isset( $opts['max_searches'] ) ? max( 1, (int) $opts['max_searches'] ) : 5;
	}

	/** Output limit to send: the requested answer length, plus room for thinking. */
	public function output_limit( array $opts ) {
		$limit = max( 1024, isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 2000 );
		if ( $this->is_reasoning() ) {
			$limit += 8000;
		}
		$limit *= max( 1, isset( $opts['boost'] ) ? (int) $opts['boost'] : 1 );
		return (int) min( $limit, $this->output_cap() );
	}

	/** @return array<int,array{id:int,url:string}> */
	protected static function images( array $opts ) {
		$out = array();
		foreach ( (array) ( isset( $opts['images'] ) ? $opts['images'] : array() ) as $img ) {
			$img = is_array( $img ) ? $img : array( 'url' => $img );
			if ( ! empty( $img['data'] ) && ! empty( $img['mime'] ) ) {
				// A copy read from this site's own files, sent inline: the service never fetches anything from the site.
				$out[] = array( 'id' => isset( $img['id'] ) ? (int) $img['id'] : 0, 'url' => '', 'data' => (string) $img['data'], 'mime' => (string) $img['mime'] );
			} elseif ( ! empty( $img['url'] ) ) {
				$out[] = array( 'id' => isset( $img['id'] ) ? (int) $img['id'] : 0, 'url' => (string) $img['url'] );
			}
		}
		return $out;
	}

	/** Error for an answer that was paid for but can't be used. */
	protected static function unusable( $code, $message, $tokens_in, $tokens_out ) {
		return new \WP_Error( $code, $message, array( 'status' => 502, 'tokens_in' => (int) $tokens_in, 'tokens_out' => (int) $tokens_out ) );
	}

	protected static function truncated( $tokens_in, $tokens_out ) {
		return self::unusable( 'seo_suite_ai_truncated', __( 'The AI answer was cut off. Try again or use a shorter page.', 'seo-suite' ), $tokens_in, $tokens_out );
	}

	protected static function no_text( $tokens_in, $tokens_out ) {
		return self::unusable( 'seo_suite_ai_empty', __( 'The AI service returned no text.', 'seo-suite' ), $tokens_in, $tokens_out );
	}

	protected static function refused( $tokens_in, $tokens_out ) {
		return self::unusable( 'seo_suite_ai_refused', __( 'The AI service declined to answer for this content.', 'seo-suite' ), $tokens_in, $tokens_out );
	}

	/** GET without retries. @return string|\WP_Error */
	public function get_text( $url, array $headers ) {
		$res = wp_remote_get( $url, array( 'timeout' => 60, 'headers' => $headers, 'redirection' => 0 ) );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'seo_suite_ai_http', $res->get_error_message(), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			/* translators: 1: HTTP status, 2: message */
			return new \WP_Error( 'seo_suite_ai_api', sprintf( __( 'AI service error (%1$d): %2$s', 'seo-suite' ), $code, (string) wp_remote_retrieve_response_message( $res ) ), array( 'status' => 502, 'http_code' => $code ) );
		}
		return (string) wp_remote_retrieve_body( $res );
	}

	/** POST without a body for something that costs nothing, for example taking work back. Also works while everything is stopped. @return true|\WP_Error */
	public function post_free( $url, array $headers ) {
		$res  = wp_remote_post( $url, array( 'timeout' => 30, 'headers' => $headers, 'redirection' => 0, 'body' => '' ) );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 200 && $code < 300 ) {
			return true;
		}
		return new \WP_Error( 'seo_suite_ai_http', is_wp_error( $res ) ? $res->get_error_message() : sprintf( /* translators: 1: HTTP status, 2: message */ __( 'AI service error (%1$d): %2$s', 'seo-suite' ), $code, (string) wp_remote_retrieve_response_message( $res ) ), array( 'status' => 502, 'http_code' => $code ) );
	}

	/** @return array|\WP_Error */
	public function get_json( $url, array $headers ) {
		$t = $this->get_text( $url, $headers );
		$d = is_wp_error( $t ) ? null : json_decode( $t, true );
		return is_wp_error( $t ) ? $t : ( is_array( $d ) ? $d : new \WP_Error( 'seo_suite_ai_http', __( 'The AI service did not answer.', 'seo-suite' ), array( 'status' => 502 ) ) );
	}

	/** Seconds the service asks us to wait (0 = not stated). */
	private static function retry_after( $res ) {
		$h = wp_remote_retrieve_header( $res, 'retry-after' );
		$h = is_array( $h ) ? reset( $h ) : $h;
		if ( is_numeric( $h ) ) {
			return max( 0, (int) ceil( (float) $h ) );
		}
		$t = '' !== (string) $h ? strtotime( (string) $h ) : false;
		return $t ? max( 0, $t - time() ) : 0;
	}

	/** Answers after which the service certainly did not work (and did not charge). */
	const FREE = array( 429, 503, 529 );

	/**
	 * POST JSON and return the decoded body. Never exposes the API key in errors.
	 *
	 * Each attempt is booked on its own. It is sent again only when the service said it did nothing; after a
	 * timeout or a server error nobody knows, so a person decides.
	 */
	public function post_json( $url, array $headers, array $payload, array $opts ) {
		$got = Gate::acquire( 'direct' );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		try {
			return $this->attempts( $url, $headers, $payload, $opts );
		} finally {
			Gate::release();
		}
	}

	private function attempts( $url, array $headers, array $payload, array $opts ) {
		$timeout = isset( $opts['timeout'] ) ? max( 10, (int) $opts['timeout'] ) : ( ! empty( $opts['web_search'] ) || $this->is_reasoning() ? 120 : 75 );
		$retries = isset( $opts['retries'] ) ? max( 0, (int) $opts['retries'] ) : 1;
		$headers = array_merge( array( 'Content-Type' => 'application/json' ), $headers );
		$last    = null;
		$wait    = 0;

		for ( $attempt = 0; $attempt <= $retries; $attempt++ ) {
			if ( $attempt > 0 ) {
				sleep( max( 2 * $attempt, $wait ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions
			}
			$this->bill = 0;
			$bill       = 0;
			$no         = Gate::check();
			$no         = $no ? $no : Gate::beat( $timeout );
			if ( ! is_wp_error( $no ) && empty( $opts['booked'] ) ) {
				$bill = Budget::reserve( $this, $payload, $opts );
				$no   = $bill;
			}
			if ( is_wp_error( $no ) ) {
				return $last ? $last : $no; // What the service said is worth more than "no second try".
			}
			$res = wp_remote_post(
				$url,
				array(
					'timeout'     => $timeout,
					'redirection' => 0, // A redirect would send it again without being counted, perhaps to another server.
					'headers'     => $headers,
					'body'        => wp_json_encode( $payload ),
				)
			);
			if ( is_wp_error( $res ) ) {
				$text = $res->get_error_message();
				$sent = ! preg_match( '/cURL error (5|6|7|35|51|60)\b/', $text ); // Otherwise it never got there.
				$last = new \WP_Error( 'seo_suite_ai_http', sprintf( /* translators: %s: error message */ __( 'Could not reach the AI service: %s', 'seo-suite' ), $text ), array( 'status' => 502, 'unsure' => $sent ) );
				Budget::settle( $bill, $sent ? 'unsure' : 'free', array( 'error' => $last->get_error_message() ) );
				break;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( $code >= 200 && $code < 300 && is_array( $body ) ) {
				$this->bill = $bill;
				return $body;
			}
			$message = '';
			$reason  = '';
			if ( is_array( $body ) && isset( $body['error'] ) ) {
				$message = is_array( $body['error'] ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : ( is_string( $body['error'] ) ? $body['error'] : '' );
			}
			if ( is_array( $body ) && isset( $body['error'] ) && is_array( $body['error'] ) ) {
				foreach ( array( 'code', 'type', 'status' ) as $k ) {
					if ( isset( $body['error'][ $k ] ) && is_string( $body['error'][ $k ] ) ) {
						$reason = trim( $reason . ' ' . $body['error'][ $k ] );
					}
				}
			}
			$free    = in_array( $code, self::FREE, true ) || ( $code >= 300 && $code < 500 && 408 !== $code );
			$wait    = self::retry_after( $res );
			$message = '' !== $message ? $message : (string) wp_remote_retrieve_response_message( $res );
			$last    = new \WP_Error(
				'seo_suite_ai_api',
				sprintf( /* translators: 1: HTTP status, 2: message */ __( 'AI service error (%1$d): %2$s', 'seo-suite' ), $code, substr( wp_strip_all_tags( $message ), 0, 300 ) ),
				array(
					'status'      => 401 === $code || 403 === $code ? 400 : 502,
					'http_code'   => $code,
					'reason'      => substr( $reason, 0, 120 ),
					'retry_after' => $wait,
					'unsure'      => ! $free,
				)
			);
			Budget::settle( $bill, $free ? 'free' : 'unsure', array( 'error' => $last->get_error_message() ) );
			if ( ! in_array( $code, self::FREE, true ) ) {
				break; // Client errors will not fix themselves, and after a server error the request may have been paid.
			}
			if ( $wait > 20 || false !== strpos( $reason, 'insufficient_quota' ) ) {
				break; // Too long to wait inside one request.
			}
		}
		return $last ? $last : new \WP_Error( 'seo_suite_ai_http', __( 'The AI service did not answer.', 'seo-suite' ), array( 'status' => 502 ) );
	}
}
