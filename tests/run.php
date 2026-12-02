<?php
/**
 * AI Agent tests. No WordPress, database, network or API key needed:
 *
 *     php tests/run.php
 *
 * @package SEO_Suite
 */

// phpcs:ignoreFile

use SEO_Suite\AI\Gate;
use SEO_Suite\Content\Jobs;
use SEO_Suite\AI\Guard;
use SEO_Suite\AI\Assistant;
use SEO_Suite\AI\Batch;
use SEO_Suite\AI\Budget;
use SEO_Suite\AI\Chat;
use SEO_Suite\AI\Learning;
use SEO_Suite\AI\Memory;
use SEO_Suite\AI\Score;
use SEO_Suite\AI\Visibility;
use SEO_Suite\Evidence\Analytics;
use SEO_Suite\Evidence\Clicks;
use SEO_Suite\Competitors\Analyst;
use SEO_Suite\Content\Keyword_Data;
use SEO_Suite\Content\Link_Editor;
use SEO_Suite\Evidence\Report;
use SEO_Suite\Evidence\Decisions;
use SEO_Suite\Evidence\Diagnosis;
use SEO_Suite\AI\Applier;
use SEO_Suite\AI\Client;
use SEO_Suite\AI\Optimizer;
use SEO_Suite\AI\Provider_Anthropic;
use SEO_Suite\AI\Provider_Compat;
use SEO_Suite\AI\Provider_Gemini;
use SEO_Suite\AI\Provider_Openai;
use SEO_Suite\AI\Queue;
use SEO_Suite\AI\Secrets;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Store;
use SEO_Suite\Admin\Help;
use SEO_Suite\Meta;
use SEO_Suite\Redirects\Store as Redirects;
use SEO_Suite\Technical\Crawl_Cleanup;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
error_reporting( E_ALL );
set_error_handler(
	static function ( $no, $msg, $file, $line ) {
		if ( error_reporting() & $no ) {
			throw new ErrorException( $msg, 0, $no, $file, $line );
		}
		return true;
	}
);
require __DIR__ . '/stubs.php';
require SEO_SUITE_DIR . 'includes/class-autoloader.php';
SEO_Suite\Autoloader::register();

function item( $key, $old, $new, $status = 'pending' ) {
	return array( 'key' => $key, 'label' => $key, 'old' => $old, 'new' => $new, 'status' => $status, 'warn' => array(), 'preview' => '' );
}
function proposal( array $items, $post = 1 ) {
	return Store::insert( $post, 'pending', 'manual', array( 'items' => $items ) );
}
function state( $id, $n = 0 ) {
	return Store::get( $id )['payload']['items'][ $n ]['status'];
}
function queued( $post ) {
	T::post( $post );
	return Store::insert( $post, 'queued', 'manual' );
}
function row_status( $id ) {
	return Store::get( $id )['status'];
}
function claude( $text, $stop = 'end_turn' ) {
	return array( 200, array( 'content' => array( array( 'type' => 'text', 'text' => $text ) ), 'stop_reason' => $stop, 'usage' => array( 'input_tokens' => 10, 'output_tokens' => 5 ) ) );
}
function api_error( $code, $message = 'nope', $type = '', array $headers = array() ) {
	return array( $code, array( 'error' => array( 'message' => $message, 'type' => $type ) ), $headers );
}
function anthropic( array $settings = array() ) {
	T::settings( array_merge( array( 'provider' => 'anthropic', 'anthropic_model' => 'claude-sonnet-5-5' ), $settings ) );
	Secrets::set( 'anthropic', 'sk-test-key-1234567890abcdef' );
}
const META = '{"seo_title":"A good title","meta_description":"A description.","focus_keyphrase":"plain page"}';

$tests = array();

/* Alt text in content ------------------------------------------------------ */

$tests['replace_alt fills empty and old alts only'] = static function () {
	$html = '<img class="wp-image-7" src="a.jpg" alt=""><img src="b.jpg" class="x wp-image-7"/><img class="wp-image-7" alt="Hand written"><img class="wp-image-77" alt=""><img class="wp-image-7" alt=\'Old &amp; big\'>';
	$out  = Applier::replace_alt( $html, 7, array( '', 'Old & big' ), 'New "alt"', $n );
	T::same( 3, $n, 'count' );
	T::same( 3, substr_count( $out, 'alt="New &quot;alt&quot;"' ), 'new alts' );
	T::ok( strpos( $out, 'alt="Hand written"' ), 'hand-written alt stays' );
	T::ok( strpos( $out, '<img class="wp-image-77" alt="">' ), 'other image stays' );
};
$tests['replace_alt leaves cover blocks and data attributes alone'] = static function () {
	$cover = '<img class="wp-block-cover__image-background wp-image-7" alt="">';
	T::same( $cover, Applier::replace_alt( $cover, 7, array( '' ), 'X' ), 'cover' );
	T::same( '<img data-alt="keep" title="a > b" class="wp-image-7" alt="X">', Applier::replace_alt( '<img data-alt="keep" title="a > b" class="wp-image-7" alt="">', 7, array( '' ), 'X' ), 'data-alt and > in a value' );
};
$tests['alt apply and revert also change the page'] = static function () {
	T::attachment( 7 );
	T::post( 1, '<p>x</p><img class="wp-image-7" alt="">' );
	$id = proposal( array( item( 'alt:7', '', 'A red chair' ) ) );
	Applier::apply( $id );
	T::same( 'A red chair', T::$meta[7]['_wp_attachment_image_alt'], 'library' );
	T::ok( strpos( T::$posts[1]['post_content'], 'alt="A red chair"' ), 'content' );
	Applier::revert( $id );
	T::same( '', get_post_meta( 7, '_wp_attachment_image_alt' ), 'library reverted' );
	T::same( '<p>x</p><img class="wp-image-7" alt="">', T::$posts[1]['post_content'], 'content reverted' );
};
$tests['background alt change keeps embeds'] = static function () {
	T::$kses = true;
	T::attachment( 7 );
	T::post( 1, '<iframe src="v"></iframe><img class="wp-image-7" alt="">' );
	Applier::apply( proposal( array( item( 'alt:7', '', 'Chair' ) ) ), null, array(), false, true );
	T::ok( strpos( T::$posts[1]['post_content'], 'alt="Chair"' ), 'alt written' );
	T::ok( false !== strpos( T::$posts[1]['post_content'], '<iframe' ), 'iframe kept' );
	T::ok( T::$kses, 'filters restored' );
};

/* Apply, stale, force, revert ------------------------------------------------ */

$tests['apply then revert'] = static function () {
	T::post( 1 );
	$id = proposal( array( item( 'meta:title', '', 'New title' ) ) );
	Applier::apply( $id );
	T::same( 'New title', T::$meta[1]['_seo_title'], 'written' );
	T::same( 'applied', row_status( $id ), 'row' );
	Applier::revert( $id );
	T::same( '', get_post_meta( 1, '_seo_title' ), 'reverted' );
};
$tests['stale item is held back, then Apply anyway works'] = static function () {
	T::post( 1 );
	T::$meta[1]['_seo_title'] = 'Human edit';
	$id = proposal( array( item( 'meta:title', '', 'AI title' ) ) );
	Applier::apply( $id );
	T::same( 'stale', state( $id ), 'stale' );
	T::same( 'pending', row_status( $id ), 'row stays open' );
	T::same( 'Human edit', T::$meta[1]['_seo_title'], 'not overwritten' );
	Applier::apply( $id, array( 'meta:title' ), array(), true );
	T::same( 'applied', state( $id ), 'forced' );
	T::same( 'AI title', T::$meta[1]['_seo_title'], 'overwritten' );
	Applier::revert( $id );
	T::same( 'Human edit', T::$meta[1]['_seo_title'], 'revert restores the human text' );
};
$tests['force without keys leaves other pending items'] = static function () {
	T::post( 1 );
	$id = proposal( array( item( 'meta:title', 'x', 'T', 'stale' ), item( 'meta:metadesc', '', 'D' ) ) );
	Applier::apply( $id, null, array(), true );
	T::same( 'applied', state( $id, 0 ), 'stale applied' );
	T::same( 'pending', state( $id, 1 ), 'pending untouched' );
};
$tests['revert keeps later edits'] = static function () {
	T::post( 1 );
	$id = proposal( array( item( 'meta:title', '', 'AI' ) ) );
	Applier::apply( $id );
	T::$meta[1]['_seo_title'] = 'Edited later';
	Applier::revert( $id );
	T::same( 'kept', state( $id ), 'kept' );
	T::same( 'Edited later', T::$meta[1]['_seo_title'], 'edit survives' );
};
$tests['users without rights cannot apply'] = static function () {
	T::post( 1 );
	T::$user_can = false;
	T::ok( is_wp_error( Applier::apply( proposal( array( item( 'meta:title', '', 'x' ) ) ) ) ), 'forbidden' );
};
$tests['FAQ counts as page content'] = static function () {
	T::ok( Applier::is_content_key( 'faq:append' ), 'faq' );
	T::ok( Applier::is_content_key( 'post:post_title' ), 'post' );
	T::ok( ! Applier::is_content_key( 'meta:title' ), 'meta' );
	T::ok( ! Applier::is_content_key( 'alt:7' ), 'alt' );
};
$tests['FAQ and alt text in one proposal revert cleanly'] = static function () {
	T::attachment( 7 );
	T::post( 1, '<img class="wp-image-7" alt="">' );
	$id = proposal( array( item( 'faq:append', '', '[{"question":"Q?","answer":"A & B"}]' ), item( 'alt:7', '', 'Chair' ) ) );
	Applier::apply( $id );
	T::ok( strpos( T::$posts[1]['post_content'], 'wp:seo-suite/faq-block' ), 'faq added' );
	Applier::revert( $id );
	T::same( '<img class="wp-image-7" alt="">', T::$posts[1]['post_content'], 'page is back to the start' );
};

/* Secrets ------------------------------------------------------------------ */

$tests['keys are encrypted'] = static function () {
	T::same( true, Secrets::set( 'openai', 'sk-secret-value-123456' ), 'saved' );
	$raw = T::$options[ Secrets::OPTION ]['openai'];
	T::same( 'v1:', substr( $raw, 0, 3 ), 'v1' );
	T::ok( false === strpos( base64_decode( substr( $raw, 3 ) ), 'sk-secret' ), 'not readable' );
	T::same( 'sk-secret-value-123456', Secrets::get( 'openai' ), 'round trip' );
};
$tests['no encryption means no storage'] = static function () {
	add_filter( 'seo_suite_ai_can_encrypt', static function () { return false; } );
	$res = Secrets::set( 'openai', 'sk-secret-value-123456' );
	T::ok( is_wp_error( $res ), 'error' );
	T::ok( strpos( $res->get_error_message(), 'SEO_SUITE_OPENAI_KEY' ), 'names the constant' );
	T::same( '', Secrets::get( 'openai' ), 'nothing stored' );
	T::$options[ Secrets::OPTION ] = array( 'openai' => 'v0:' . base64_encode( 'old-key' ) );
	T::same( 'old-key', Secrets::get( 'openai' ), 'old key still readable' );
};
$tests['old base64 keys are upgraded'] = static function () {
	T::$options[ Secrets::OPTION ] = array( 'openai' => 'v0:' . base64_encode( 'old-key' ) );
	T::same( 'old-key', Secrets::get( 'openai' ), 'read' );
	T::same( 'v1:', substr( T::$options[ Secrets::OPTION ]['openai'], 0, 3 ), 'encrypted now' );
	T::same( 'old-key', Secrets::get( 'openai' ), 'read again' );
};

/* Output limits --------------------------------------------------------------- */

$tests['reasoning models get headroom'] = static function () {
	$limit = static function ( $model, $opts = array( 'max_tokens' => 2500 ) ) {
		return ( new Provider_Compat( 'k', $model, 'openrouter', 'https://x' ) )->output_limit( $opts );
	};
	foreach ( array( 'claude-sonnet-5-5', 'claude-haiku-5-5', 'claude-opus-5', 'anthropic/claude-sonnet-5', 'gpt-5-mini', 'gpt-5.1', 'openai/o3', 'o4-mini', 'gemini-2.5-flash', 'gemini-3-pro', 'grok-4', 'deepseek-reasoner' ) as $m ) {
		T::same( 10500, $limit( $m ), $m );
	}
	foreach ( array( 'claude-opus-4-8', 'claude-haiku-4-5', 'claude-sonnet-4-20250514', 'gpt-4o', 'gpt-4.1-mini', 'gpt-5-chat-latest', 'mistral-large-latest', 'deepseek-chat', 'grok-3' ) as $m ) {
		T::same( 2500, $limit( $m ), $m );
	}
	T::same( 1024, $limit( 'gpt-4o', array( 'max_tokens' => 200 ) ), 'floor' );
	T::same( 21000, $limit( 'gpt-5', array( 'max_tokens' => 2500, 'boost' => 2 ) ), 'boost' );
	T::same( 4096, $limit( 'claude-3-haiku-20240307', array( 'max_tokens' => 9000 ) ), 'model cap' );
};

/* Client: JSON repair, truncation ------------------------------------------- */

$tests['parse_json tolerates fences and chatter'] = static function () {
	T::same( array( 'a' => 1 ), Client::parse_json( "```json\n{\"a\":1}\n```" ), 'fence' );
	T::same( array( 'a' => 1 ), Client::parse_json( 'Sure: {"a":1} done' ), 'chatter' );
	T::same( null, Client::parse_json( '{"a":' ), 'broken' );
};
$tests['broken JSON is repaired once'] = static function () {
	anthropic();
	T::$http = array( claude( '{"a": "broken-answer" "c": 1}' ), claude( '{"a":"b","c":1}' ) );
	$res = Client::ask( 'generate', 1, 's', 'u', array( 'json' => true, 'images' => array( array( 'id' => 1, 'url' => 'https://x/i.jpg' ) ) ) );
	T::same( array( 'a' => 'b', 'c' => 1 ), $res['data'], 'data' );
	T::same( 20, $res['tokens_in'], 'tokens of both requests' );
	T::same( 2, Store::usage_today(), 'both counted' );
	T::ok( strpos( json_encode( T::$requests[0] ), 'i.jpg' ), 'image sent first' );
	T::ok( strpos( json_encode( T::$requests[1] ), 'broken-answer' ), 'bad answer sent back' );
	T::ok( false === strpos( json_encode( T::$requests[1] ), 'i.jpg' ), 'images not sent twice' );
};
$tests['JSON error after a failed repair'] = static function () {
	anthropic();
	T::$http = array( claude( 'no json' ), claude( 'still none' ) );
	T::same( 'seo_suite_ai_json', Client::ask( 'generate', 1, 's', 'u', array( 'json' => true ) )->get_error_code(), 'error' );
};
$tests['no repair beyond the daily limit'] = static function () {
	anthropic( array( 'daily_limit' => 1 ) );
	T::$http = array( claude( 'no json' ) );
	T::same( 'seo_suite_ai_json', Client::ask( 'generate', 1, 's', 'u', array( 'json' => true ) )->get_error_code(), 'json error' );
	T::same( 'seo_suite_ai_limit', Client::ask( 'generate', 1, 's', 'u', array( 'json' => true ) )->get_error_code(), 'limit' );
};
$tests['cut-off answer is asked again with more room'] = static function () {
	anthropic();
	T::$http = array( claude( '{"a"', 'max_tokens' ), claude( '{"a":1}' ) );
	$res = Client::ask( 'generate', 1, 's', 'u', array( 'json' => true, 'max_tokens' => 2500 ) );
	T::same( array( 'a' => 1 ), $res['data'], 'data' );
	T::same( array( 10500, 21000 ), array( T::$requests[0]['body']['max_tokens'], T::$requests[1]['body']['max_tokens'] ), 'limits' );
};
$tests['refusals are not retried'] = static function () {
	anthropic();
	T::$http = array( claude( '', 'refusal' ) );
	T::same( 'seo_suite_ai_refused', Client::ask( 'generate', 1, 's', 'u', array( 'json' => true ) )->get_error_code(), 'refused' );
};
$tests['HTTP retries'] = static function () {
	anthropic();
	T::$http = array( api_error( 529 ), claude( '{"a":1}' ) );
	T::same( array( 'a' => 1 ), Client::ask( 'generate', 1, 's', 'u', array( 'json' => true ) )['data'], 'second try' );
	T::$http = array( api_error( 429, 'slow', '', array( 'retry-after' => '7' ) ), claude( '{"a":1}' ) );
	T::same( array( 'a' => 1 ), Client::ask( 'generate', 1, 's', 'u', array( 'json' => true ) )['data'], 'after a wait' );
	T::same( array( 2, 7 ), $GLOBALS['slept'], 'waits' );
	T::same( array( 0 ), array_values( array_unique( array_column( T::$requests, 'redirection' ) ) ), 'redirects are not followed' );
	T::$http = array( api_error( 529 ), api_error( 529 ) );
	T::same( 'seo_suite_ai_api', Client::ask( 'generate', 1, 's', 'u', array() )->get_error_code(), 'no third try' );
	T::$http = array( api_error( 401 ) );
	T::same( 'seo_suite_ai_api', Client::ask( 'generate', 1, 's', 'u', array() )->get_error_code(), '401 once' );
	T::$http = array( api_error( 429, 'slow', '', array( 'retry-after' => '600' ) ) );
	T::same( 600, Client::ask( 'generate', 1, 's', 'u', array() )->get_error_data()['retry_after'], 'long wait is handed to the queue' );
};

/* Providers: what is sent ----------------------------------------------------- */

$tests['images are labelled for every vision provider'] = static function () {
	$opts = array( 'json' => true, 'images' => array( array( 'id' => 7, 'url' => 'https://x/7.jpg' ), array( 'id' => 9, 'url' => 'https://x/9.jpg' ) ) );
	T::$http = array( claude( '{}' ) );
	( new Provider_Anthropic( 'k', 'claude-sonnet-5-5' ) )->complete( 's', 'u', $opts );
	$c = T::$requests[0]['body']['messages'][0]['content'];
	T::same( array( 'text', 'image', 'text', 'image', 'text' ), array_column( $c, 'type' ), 'claude order' );
	T::same( 'Image ID 9:', $c[2]['text'], 'claude label' );
	T::same( 'https://x/9.jpg', $c[3]['source']['url'], 'claude image follows its label' );

	T::$http = array( array( 200, array( 'status' => 'completed', 'output' => array( array( 'type' => 'message', 'content' => array( array( 'type' => 'output_text', 'text' => '{}' ) ) ) ) ) ) );
	$res = ( new Provider_Openai( 'k', 'gpt-5-mini' ) )->complete( 's', 'u', $opts );
	T::ok( ! is_wp_error( $res ), 'openai answer' );
	$sent = json_encode( T::$requests[1]['body'], JSON_UNESCAPED_SLASHES );
	T::ok( strpos( $sent, 'Image ID 7:' ) < strpos( $sent, '/7.jpg' ) && strpos( $sent, '/7.jpg' ) < strpos( $sent, 'Image ID 9:' ) && strpos( $sent, 'Image ID 9:' ) < strpos( $sent, '/9.jpg' ), 'openai order' );
	foreach ( SEO_Suite\AI\Settings::providers() as $id => $p ) {
		T::same( in_array( $id, array( 'anthropic', 'openai' ), true ), ! empty( $p['vision'] ), $id . ' vision flag (only providers that send images may have it)' );
	}
};
$tests['gemini and compat truncation'] = static function () {
	T::$http = array(
		array( 200, array( 'candidates' => array( array( 'finishReason' => 'MAX_TOKENS', 'content' => array( 'parts' => array( array( 'text' => '{' ) ) ) ) ), 'usageMetadata' => array( 'promptTokenCount' => 3, 'candidatesTokenCount' => 4, 'thoughtsTokenCount' => 5 ) ) ),
		array( 200, array( 'choices' => array( array( 'finish_reason' => 'length', 'message' => array( 'content' => '{' ) ) ) ) ),
	);
	$e = ( new Provider_Gemini( 'k', 'gemini-2.5-flash' ) )->complete( 's', 'u', array( 'max_tokens' => 2500 ) );
	T::same( 'seo_suite_ai_truncated', $e->get_error_code(), 'gemini' );
	T::same( 9, $e->get_error_data()['tokens_out'], 'gemini thinking tokens counted' );
	T::same( 10500, T::$requests[0]['body']['generationConfig']['maxOutputTokens'], 'gemini limit' );
	T::same( 'seo_suite_ai_truncated', ( new Provider_Compat( 'k', 'mistral-large', 'mistral', 'https://x' ) )->complete( 's', 'u', array() )->get_error_code(), 'compat' );
};

/* Optimizer: vision ------------------------------------------------------------ */

$tests['alt text is only requested for images the model sees'] = static function () {
	anthropic( array( 'use_vision' => true ) );
	T::attachment( 7, '', 'https://x/7.jpg' );
	T::attachment( 8, '', '' );
	T::post( 1, '<img class="wp-image-7"><img class="wp-image-8">' );
	T::$http = array( claude( '{"image_alts":[{"id":7,"alt":"Seen chair"},{"id":8,"alt":"Guessed"}]}' ) );
	$res = Optimizer::generate( 1, array( 'fields' => array( 'image_alt' ) ) );
	T::same( array( 'alt:7' ), array_column( $res['changes'], 'key' ), 'only the seen image' );
	$text = json_encode( T::$requests[0]['body'] );
	T::ok( strpos( $text, 'Image ID 7:' ), 'label' );
	T::ok( false === strpos( $text, 'id 8' ), 'unseen image not listed' );
};
$tests['text-only providers are told they cannot see'] = static function () {
	T::settings( array( 'provider' => 'deepseek', 'use_vision' => true ) );
	Secrets::set( 'deepseek', 'sk-test-key-1234567890abcdef' );
	T::attachment( 7, '', 'https://x/7.jpg' );
	T::post( 1, '<img class="wp-image-7">' );
	T::$http = array( array( 200, array( 'choices' => array( array( 'finish_reason' => 'stop', 'message' => array( 'content' => '{"image_alts":[]}' ) ) ) ) ) );
	Optimizer::generate( 1, array( 'fields' => array( 'image_alt' ) ) );
	T::ok( strpos( json_encode( T::$requests[0]['body'] ), 'You cannot see the images' ), 'prompt' );
};
$tests['no request when no image can be sent'] = static function () {
	anthropic( array( 'use_vision' => true ) );
	T::attachment( 8, '', '' );
	T::post( 1, '<img class="wp-image-8">' );
	T::same( array(), Optimizer::generate( 1, array( 'fields' => array( 'image_alt' ) ) )['changes'], 'nothing' );
	T::same( array(), T::$requests, 'no request' );
};

/* Queue ------------------------------------------------------------------------ */

$tests['a row can be claimed once'] = static function () {
	$id = queued( 1 );
	T::ok( Store::claim( $id ), 'first worker' );
	T::ok( ! Store::claim( $id ), 'second worker' );
	$GLOBALS['wpdb']->rows['wp_seo_ai_proposals'][ $id ]['updated_at'] = gmdate( 'Y-m-d H:i:s', time() - Store::STALE_AFTER - 5 );
	T::ok( Store::claim( $id ), 'crashed row is taken over' );
};
$tests['rows another worker is busy with are left alone'] = static function () {
	anthropic();
	$a = queued( 1 );
	$b = queued( 2 );
	Store::claim( $a );
	T::$http = array( claude( META ) );
	T::same( 1, Queue::process( 5 )['done'], 'one done' );
	T::same( array( 'running', 'pending' ), array( row_status( $a ), row_status( $b ) ), 'states' );
};
$tests['a run handles no more pages than asked'] = static function () {
	anthropic();
	queued( 1 );
	queued( 2 );
	T::$http = array( claude( META ) );
	$out = Queue::process( 1 );
	T::same( array( 1, 1 ), array( $out['done'], $out['remaining'] ), 'one of two' );
};
$tests['bad key pauses until someone resumes'] = static function () {
	anthropic();
	$a = queued( 1 );
	$b = queued( 2 );
	T::$http = array( api_error( 401, 'invalid x-api-key', 'authentication_error' ) );
	$out = Queue::process( 5 );
	T::ok( $out['paused'], 'paused' );
	T::same( array( 'queued', 'queued' ), array( row_status( $a ), row_status( $b ) ), 'nothing failed' );
	T::same( 'auth', Queue::paused()['reason'], 'reason' );
	T::ok( Queue::process( 5 )['paused'], 'no request while paused' );
	Queue::resume();
	T::$http = array( claude( META ), claude( META ) );
	T::same( 2, Queue::process( 5 )['done'], 'resumed' );
};
$tests['outage backs off, retries and clears'] = static function () {
	anthropic();
	$id = queued( 1 );
	T::$http = array( api_error( 503 ), api_error( 503 ) );
	Queue::process( 1 );
	$p = Queue::paused();
	T::same( array( 'outage', false, 1 ), array( $p['reason'], $p['manual'], $p['fails'] ), 'state' );
	T::ok( abs( $p['until'] - time() - 300 ) < 3, '5 minutes' );
	T::$options[ Queue::PAUSE ]['until'] = time() - 1;
	T::$http = array( api_error( 503 ), api_error( 503 ) );
	Queue::process( 1 );
	T::ok( abs( Queue::paused()['until'] - time() - 600 ) < 3, '10 minutes' );
	T::$options[ Queue::PAUSE ]['until'] = time() - 1;
	T::$http = array( claude( META ) );
	T::same( 1, Queue::process( 1 )['done'], 'done' );
	T::same( null, Queue::pause_state(), 'cleared' );
	T::ok( ! isset( Store::get( $id )['payload']['attempts'] ), 'attempts removed' );
};
$tests['a page that times out is not sent again by itself'] = static function () {
	anthropic();
	$id = queued( 1 );
	T::$http = array( new WP_Error( 'http', 'timeout' ) );
	T::ok( Queue::process( 1 )['paused'], 'queue pauses' );
	T::same( array( 'failed', null ), array( row_status( $id ), Store::get( $id )['next_at'] ), 'a person decides' );
	Queue::resume();
	Queue::process( 1 );
	T::same( 1, count( T::$requests ), 'one request' );
};
$tests['a page the service never takes stops blocking the queue'] = static function () {
	anthropic();
	$id = queued( 1 );
	for ( $i = 0; $i < Queue::MAX_ATTEMPTS; $i++ ) {
		T::same( 'queued', row_status( $id ), 'still queued before try ' . $i );
		T::$options[ Queue::PAUSE ] = array();
		T::$http = array( api_error( 503 ), api_error( 503 ) );
		Queue::process( 1 );
	}
	T::same( 'failed', row_status( $id ), 'failed at last' );
};
$tests['page errors fail the page only'] = static function () {
	anthropic();
	$a = queued( 1 );
	queued( 2 );
	T::$http = array( api_error( 400, 'Could not download image' ), claude( META ) );
	$out = Queue::process( 5 );
	T::same( array( 1, 1, false ), array( $out['done'], $out['failed'], $out['paused'] ), 'result' );
	T::same( 'failed', row_status( $a ), 'failed' );
};
$tests['daily limit leaves the row queued'] = static function () {
	anthropic( array( 'daily_limit' => 1 ) );
	queued( 1 );
	$b = queued( 2 );
	T::$http = array( claude( META ) );
	$out = Queue::process( 5 );
	T::ok( $out['limit'] && ! $out['paused'], 'limit' );
	T::same( 'queued', row_status( $b ), 'still queued' );
};
$tests['background tick respects pause and lock'] = static function () {
	anthropic( array( 'enabled' => true, 'monthly_budget' => '1000' ) );
	queued( 1 );
	T::$options[ Gate::SLOT . '1' ] = 'x|' . ( time() + 100 ) . '|1|page|' . time() . '|2';
	( new Queue() )->tick();
	T::same( array(), T::$requests, 'locked' );
	unset( T::$options[ Gate::SLOT . '1' ] );
	T::$options[ Queue::PAUSE ] = array( 'reason' => 'auth', 'manual' => true, 'message' => 'bad key' );
	( new Queue() )->tick();
	T::same( array(), T::$requests, 'paused' );
	Queue::resume();
	T::$http = array( claude( META ) );
	( new Queue() )->tick();
	T::same( 1, count( T::$requests ), 'runs' );
	T::same( array(), Gate::tasks(), 'lock released' );
};
$tests['service problems are recognised'] = static function () {
	$kind = static function ( $http, $msg = '', $reason = '', $code = 'seo_suite_ai_api' ) {
		$p = Queue::service_problem( new WP_Error( $code, $msg, array( 'http_code' => $http, 'reason' => $reason ) ) );
		return $p ? $p['reason'] : null;
	};
	T::same( 'auth', $kind( 403 ), '403' );
	T::same( 'auth', $kind( 400, 'API key not valid. Please pass a valid API key.', 'INVALID_ARGUMENT' ), 'gemini key' );
	T::same( 'billing', $kind( 400, 'Your credit balance is too low' ), 'claude credit' );
	T::same( 'billing', $kind( 429, 'quota', 'insufficient_quota' ), 'openai quota' );
	T::same( 'billing', $kind( 402 ), '402' );
	T::same( 'model', $kind( 404 ), '404' );
	T::same( 'rate', $kind( 429 ), '429' );
	T::same( 'outage', $kind( 529 ), '529' );
	T::same( 'network', $kind( 0, '', '', 'seo_suite_ai_http' ), 'network' );
	T::same( 'nokey', $kind( 0, '', '', 'seo_suite_ai_nokey' ), 'no key' );
	T::same( null, $kind( 400, 'prompt is too long' ), 'page problem' );
	T::same( null, $kind( 0, '', '', 'seo_suite_ai_json' ), 'json' );
};
$tests['automatic SEO-field mode does not publish page text'] = static function () {
	anthropic( array( 'mode' => 'auto_meta', 'f_page_title' => true ) );
	$id = queued( 1 );
	T::$http = array( claude( '{"seo_title":"Auto","page_title":"Changed H1"}' ) );
	Queue::process( 1 );
	T::ok( '' !== get_post_meta( 1, '_seo_title' ), 'meta applied' );
	T::same( 'Title 1', T::$posts[1]['post_title'], 'page title not touched' );
	T::same( 'pending', row_status( $id ), 'waits for review' );
};

/* Safety ------------------------------------------------------------------- */

const GOOD = 'Hand written title that is a good length';
function fresh() { $GLOBALS['post_cache'] = $GLOBALS['meta_cache'] = array(); $GLOBALS['during'] = null; }
function title( $id = 1 ) { return isset( T::$meta[ $id ]['_seo_title'] ) ? T::$meta[ $id ]['_seo_title'] : ''; }
function run_job( $mode, $reply, $n = 1 ) {
	$id = Queue::enqueue( 1, $mode );
	T::$http = array_fill( 0, $n, claude( $reply ) );
	Queue::process( $n );
	fresh();
	return $id;
}
const LONG = 'Our oak dining table seats eight people and is made by hand in a small workshop near the river with care';

$tests['only-fill-empty holds for manual requests'] = static function () {
	anthropic( array( 'mode' => 'auto_meta', 'overwrite' => 'empty_only', 'f_image_alt' => false ) );
	T::post( 1 );
	T::$meta[1] = array( '_seo_title' => GOOD );
	$id = run_job( 'manual', META );
	T::same( GOOD, title(), 'title kept' );
	T::ok( ! in_array( 'meta:title', array_column( Store::get( $id )['payload']['items'], 'key' ), true ), 'not even suggested' );
	T::same( 'A description.', T::$meta[1]['_seo_metadesc'], 'empty one filled' );
};
$tests['automatic modes never replace human text'] = static function () {
	anthropic( array( 'mode' => 'auto_all' ) );
	T::post( 1 );
	T::$meta[1]['_seo_title'] = 'About Us - Acme';
	$id = run_job( 'scan', META );
	T::same( 'About Us - Acme', title(), 'short human title' );
	T::same( array( 'pending', 'pending' ), array( row_status( $id ), state( $id ) ), 'waits for review' );
};
$tests['an edit made while the AI answers wins'] = static function () {
	anthropic( array( 'mode' => 'auto_meta' ) );
	T::post( 1 );
	$GLOBALS['during'] = static function () { T::$meta[1]['_seo_title'] = 'ADMIN'; };
	$id = run_job( 'scan', META );
	T::same( 'ADMIN', title(), 'admin edit kept' );
	T::same( 'stale', state( $id ), 'held back' );
};
$tests['a body edit made while the AI answers wins'] = static function () {
	anthropic( array( 'mode' => 'auto_meta' ) );
	T::attachment( 7 );
	T::post( 1, '<p>Body one two three</p><img class="wp-image-7" alt="">' );
	$GLOBALS['during'] = static function () { T::$posts[1]['post_content'] = '<p>Body one two three!</p><img class="wp-image-7" alt="">'; };
	run_job( 'scan', '{"seo_title":"A","image_alts":[{"id":7,"alt":"Red chair"}]}' );
	T::same( '<p>Body one two three!</p><img class="wp-image-7" alt="Red chair">', T::$posts[1]['post_content'], 'both kept' );
	T::reset();
	anthropic( array( 'mode' => 'auto_all', 'f_excerpt' => true ) );
	T::post( 1, 'Old body' );
	T::$posts[1]['post_excerpt'] = '';
	$GLOBALS['during'] = static function () { T::$posts[1]['post_content'] = 'ADMIN NEW BODY'; };
	$id = run_job( 'scan', '{"excerpt":"AI excerpt"}' );
	T::same( array( 'ADMIN NEW BODY', '' ), array( T::$posts[1]['post_content'], T::$posts[1]['post_excerpt'] ), 'nothing written' );
	$GLOBALS['during'] = null;
	Applier::apply( $id, null, array(), true );
	T::same( 'ADMIN NEW BODY', T::$posts[1]['post_content'], 'body stays when the excerpt is approved later' );
};
$tests['a rewritten page makes old suggestions outdated'] = static function () {
	anthropic();
	T::post( 1, LONG );
	$a = run_job( 'scan', META );
	T::$posts[1]['post_content'] = LONG . '!';
	fresh();
	( new Queue() )->on_update( 1 );
	T::same( 'pending', row_status( $a ), 'typo keeps it' );
	T::$posts[1]['post_content'] = 'A completely different page about garden chairs and outdoor lamps for summer evenings with friends';
	fresh();
	$r = Applier::apply( $a );
	T::same( array( 0, '' ), array( $r['applied'], title() ), 'nothing applied' );
	( new Queue() )->on_update( 1 );
	T::same( 'outdated', row_status( $a ), 'marked' );
	T::ok( Queue::enqueue( 1, 'publish' ) > $a, 'a new request is accepted' );
};
$tests['a new manual request replaces a waiting suggestion'] = static function () {
	anthropic();
	T::post( 1 );
	$a = run_job( 'scan', META );
	T::same( $a, Queue::enqueue( 1, 'scan' ), 'background adds nothing' );
	$b = run_job( 'manual', str_replace( 'A good title', 'Another title', META ) );
	T::ok( $b !== $a, 'new job' );
	T::same( array( 'replaced', 'pending' ), array( state( $a ), state( $b ) ), 'title replaced' );
};
$tests['one paid request per page'] = static function () {
	anthropic();
	T::post( 1 );
	Store::insert( 1, 'queued', 'scan' );
	Store::insert( 1, 'queued', 'scan' );
	T::$http = array( claude( META ) );
	Queue::process( 5 );
	T::same( 1, count( T::$requests ), 'scan duplicates' );
	T::same( Queue::enqueue( 1, 'manual' ), Queue::enqueue( 1, 'manual' ), 'same manual request once' );
	T::reset();
	anthropic();
	T::post( 1 );
	$a = Store::insert( 1, 'queued', 'manual', array( 'keyword' => 'x' ) );
	$b = Store::insert( 1, 'queued', 'manual', array( 'keyword' => 'y' ) );
	Store::claim( $a );
	Queue::process( 5 );
	T::same( 'queued', row_status( $b ), 'waits for the running job' );
};
$tests['cool-down covers reverted and failed pages'] = static function () {
	anthropic( array( 'enabled' => true, 'mode' => 'auto_meta' ) );
	T::post( 1 );
	$a = run_job( 'publish', META );
	T::same( 'applied', row_status( $a ), 'applied' );
	Applier::revert( $a );
	fresh();
	T::ok( Queue::cooling( 1 ), 'reverted' );
	T::same( 0, Queue::enqueue( 1, 'publish' ), 'publish hook respects it' );
	T::ok( Queue::enqueue( 1, 'manual' ) > 0, 'a person may still ask' );
	T::reset();
	T::post( 1 );
	$a = Store::insert( 1, 'failed', 'scan' );
	T::ok( Queue::cooling( 1 ), 'failed' );
	$GLOBALS['wpdb']->rows['wp_seo_ai_proposals'][ $a ]['updated_at'] = gmdate( 'Y-m-d H:i:s', time() - 8 * 86400 );
	T::ok( ! Queue::cooling( 1 ), 'failed: one week' );
};
$tests['the agent does not flag its own text'] = static function () {
	anthropic( array( 'mode' => 'auto_meta', 'f_focuskw' => false, 'f_image_alt' => false ) );
	T::post( 1 );
	run_job( 'scan', json_encode( array( 'seo_title' => 'Short', 'meta_description' => str_repeat( 'abcd ', 17 ) ) ) );
	T::same( array(), Optimizer::needs( 1 ), 'nothing' );
	T::settings( array( 'overwrite' => 'always', 'f_focuskw' => false, 'f_image_alt' => false ) );
	T::same( array(), Optimizer::needs( 1, true ), 'scan in rewrite mode' );
	T::same( 2, count( Optimizer::needs( 1 ) ), 'a person may redo it' );
	T::$meta[1]['_seo_title'] = 'Mine';
	fresh();
	T::same( 'human', \SEO_Suite\AI\Ownership::state( 'meta:title', 1 ), 'edited by hand' );
};
$tests['manual work comes first'] = static function () {
	anthropic();
	foreach ( array( 1, 2, 3 ) as $i ) { T::post( $i ); }
	Queue::enqueue( 1, 'scan' );
	Queue::enqueue( 2, 'scan' );
	Queue::enqueue( 3, 'manual' );
	T::same( array( 3, 1, 2 ), array_column( Store::next_queued( 9 ), 'object_id' ), 'order' );
	Queue::enqueue( 2, 'manual' );
	T::same( array( 2, 3, 1 ), array_column( Store::next_queued( 9 ), 'object_id' ), 'a waiting scan job is moved up' );
};
$tests['empty pages are not sent to the AI'] = static function () {
	anthropic();
	T::$filters['seo_suite_ai_min_words'] = array();
	T::post( 1, '' );
	T::$posts[1]['post_excerpt'] = '';
	$id = Queue::enqueue( 1, 'manual' );
	Queue::process( 1 );
	T::same( array( 'skipped', array() ), array( row_status( $id ), T::$requests ), 'no request' );
};
$tests['what the AI wrote is kept after a reviewer edit'] = static function () {
	T::post( 1 );
	$id = proposal( array( item( 'meta:title', '', 'AI text' ) ) );
	Applier::apply( $id, null, array( 'meta:title' => 'Reviewer text' ) );
	T::same( array( 'AI text', 'Reviewer text' ), array( Store::get( $id )['payload']['items'][0]['ai'], title() ), 'both' );
	T::same( 'human', \SEO_Suite\AI\Ownership::state( 'meta:title', 1 ), 'human now' );
};
$tests['fingerprints tell typos from rewrites'] = static function () {
	$f = static function ( $a, $b ) { return \SEO_Suite\AI\Fingerprint::compare( \SEO_Suite\AI\Fingerprint::make( 'T', $a ), \SEO_Suite\AI\Fingerprint::make( 'T', $b ) ); };
	$long = str_repeat( LONG . ' ', 1 ) . 'and we deliver it free inside the city within three working days after the order was paid in full';
	T::same( 'none', $f( $long, '  ' . strtoupper( $long ) ), 'case and space' );
	T::same( 'minor', $f( $long, str_replace( 'hand', 'hands', $long ) ), 'typo' );
	T::same( 'major', $f( $long, $long . ' ' . str_repeat( 'more new words here now ', 8 ) ), 'a lot added' );
	T::same( 'major', $f( $long, strrev( $long ) ), 'rewritten' );
};

$tests['words are counted in every script'] = static function () {
	foreach ( array( 'আমাদের দোকানে ভালো মানের কাঠের চেয়ার' => 6, '我们的椅子很好' => 7, "don't - stop" => 2, '<h1>Red</h1><p>Oak</p>' => 2 ) as $text => $n ) {
		T::same( $n, \SEO_Suite\Text::word_count( $text ), $text );
	}
};
$tests['page parser reads content, not furniture'] = static function () {
	if ( ! class_exists( 'DOMDocument' ) ) {
		return;
	}
	$p = \SEO_Suite\Crawl\Page_Parser::parse( '<html><head><meta name="robots" content="noindex"><link rel="Canonical" href="/a"><script type="application/ld+json">{"@type":"Product","name":"Chair","offers":{"price":"99.00","priceCurrency":"usd","availability":"https://schema.org/InStock"}}</script><script type="application/ld+json">{bad</script></head><body><svg><title>icon</title></svg><nav><a href="https://www.s.test/x">Menu words</a></nav><main><h1>Red oak</h1><p>Two words</p></main><footer>Many footer words</footer></body></html>', 'https://s.test/p' );
	T::same( array( 4, '', true, 'https://s.test/a', 1, 1 ), array( $p['word_count'], $p['title'], $p['noindex'], $p['canonical'], $p['schema_errors'], $p['internal_links'] ), 'facts' );
	T::same( array( 'Chair', '99', 'USD', 'in' ), array( $p['product']['name'], $p['product']['price'], $p['product']['currency'], $p['product']['stock'] ), 'product' );
};
$tests['robots.txt and private addresses are respected'] = static function () {
	$r = \SEO_Suite\Crawl\Robots::parse( "User-agent: *\nDisallow: /p/\nAllow: /p/ok\nDisallow: /*.pdf$\nUser-agent: Other\nDisallow: /" );
	T::same( array( true, false, true, false ), array_map( static function ( $p ) use ( $r ) { return \SEO_Suite\Crawl\Robots::allowed( $r, $p ); }, array( '/', '/p/x', '/p/ok1', '/a.pdf' ) ), 'rules' );
	T::same( array( true, false, false, false, false ), array_map( array( '\SEO_Suite\Crawl\Fetcher', 'public_ip' ), array( '8.8.8.8', '10.0.0.1', '169.254.169.254', '::1', '100.64.0.1' ) ), 'addresses' );
};

$tests['words are counted in every script'] = static function () {
	foreach ( array( 'আমাদের দোকানে ভালো মানের কাঠের চেয়ার' => 6, '我们的椅子很好' => 7, "don't - stop" => 2, '<h1>Red</h1><p>Oak</p>' => 2 ) as $text => $n ) {
		T::same( $n, \SEO_Suite\Text::word_count( $text ), $text );
	}
};
$tests['page parser reads content, not furniture'] = static function () {
	if ( ! class_exists( 'DOMDocument' ) ) {
		return;
	}
	$p = \SEO_Suite\Crawl\Page_Parser::parse( '<html><head><meta name="robots" content="noindex"><link rel="Canonical" href="/a"><script type="application/ld+json">{"@type":"Product","name":"Chair","offers":{"price":"99.00","priceCurrency":"usd","availability":"https://schema.org/InStock"}}</script><script type="application/ld+json">{bad</script></head><body><svg><title>icon</title></svg><nav><a href="https://www.s.test/x">Menu words</a></nav><main><h1>Red oak</h1><p>Two words</p></main><footer>Many footer words</footer></body></html>', 'https://s.test/p' );
	T::same( array( 4, '', true, 'https://s.test/a', 1, 1 ), array( $p['word_count'], $p['title'], $p['noindex'], $p['canonical'], $p['schema_errors'], $p['internal_links'] ), 'facts' );
	T::same( array( 'Chair', '99', 'USD', 'in' ), array( $p['product']['name'], $p['product']['price'], $p['product']['currency'], $p['product']['stock'] ), 'product' );
};
$tests['robots.txt and private addresses are respected'] = static function () {
	$r = \SEO_Suite\Crawl\Robots::parse( "User-agent: *
Disallow: /p/
Allow: /p/ok
Disallow: /*.pdf$
User-agent: Other
Disallow: /" );
	T::same( array( true, false, true, false ), array_map( static function ( $p ) use ( $r ) { return \SEO_Suite\Crawl\Robots::allowed( $r, $p ); }, array( '/', '/p/x', '/p/ok1', '/a.pdf' ) ), 'rules' );
	T::same( array( true, false, false, false, false ), array_map( array( '\SEO_Suite\Crawl\Fetcher', 'public_ip' ), array( '8.8.8.8', '10.0.0.1', '169.254.169.254', '::1', '100.64.0.1' ) ), 'addresses' );
};
$tests['competitor phrases are observed, grouped and never scored'] = static function () {
	$k = '\SEO_Suite\Competitors\Keywords';
	T::same( true, isset( $k::phrases( 'Wooden doors' )['wooden door'] ), 'plural' );
	T::same( $k::norm( 'Oak  CHAIR!' ), $k::norm( 'oak chair' ), 'norm' );
	T::same( array( 'transactional', '' ), array( $k::intent( 'buy oak chair' ), $k::intent( 'oak chair' ) ), 'intent' );
};

$tests['content checks find numbers, stuffing and shared text'] = static function () {
	$c = 'SEO_Suite\Content\Checks';
	T::same( array( '1200', '3.5' ), $c::numbers( 'From 1,200 pieces and 3.50 m' ), 'numbers written the same way' );
	T::same( array( '25' ), $c::numbers( '২৫ টাকা' ), 'Bengali digits' );
	T::same( array( '12' ), array_map( 'strval', array_keys( $c::loose_numbers( '<p>Seats 4.</p><p>Up to 12 people.</p>', 'Seats 4' ) ) ), 'only the unknown number' );
	T::same( 3, $c::density( 'Oak tables. An oak table! oak tables.', 'oak table' )['n'], 'plural counted' );
	T::same( '', $c::shared_run( 'one two three four', 'one two three five', 4 ), 'no shared run' );
	T::same( 'one two three four', $c::shared_run( 'zero one two three four', 'One two, three four five', 4 ), 'shared run found' );
};

$tests['a drop gets the first cause that explains it'] = static function () {
	$b = array( 'clicks' => 100, 'impressions' => 1000, 'ctr' => 0.1, 'position' => 4.0 );
	$n = array( 'clicks' => 40, 'impressions' => 950, 'ctr' => 0.042, 'position' => 4.1 );
	T::same( 'ctr', Diagnosis::cause( $b, $n ), 'fewer clicks, same views and position' );
	T::same( 'position', Diagnosis::cause( $b, array( 'position' => 7.0 ) + $n ), 'position first' );
	T::same( 'demand', Diagnosis::cause( $b, array( 'impressions' => 400, 'ctr' => 0.1 ) + $n ), 'demand' );
	T::same( 'season', Diagnosis::cause( $b, $n, 0.0, 0.55 ), 'same last year' );
	T::same( 'site', Diagnosis::cause( $b, $n, 0.5, 0.55 ), 'whole site' );
	T::same( 'index', Diagnosis::cause( $b, $n, 0.5, 0.55, 'crawled' ), 'not indexed' );
	T::same( 'ctr', Diagnosis::cause( $b, $n, 0.0, null, 'unknown' ), 'unknown index status proves nothing' );
	T::same( 'mixed', Diagnosis::cause( $b, array( 'clicks' => 0, 'impressions' => 0, 'ctr' => null, 'position' => null ) ), 'never shown' );
};
$tests['two pages for one search are only a conflict when they take turns'] = static function () {
	$p    = static function ( $i, $pos ) {
		return array( 'impressions' => $i, 'clicks' => 1, 'position' => $pos );
	};
	$turn = array();
	$both = array();
	for ( $i = 1; $i <= 20; $i++ ) {
		$turn[ $i ] = array( $i % 2 => 8.0 );
		$both[ $i ] = array( 0 => 2.0, 1 => 3.0 );
	}
	T::same( 'real', Diagnosis::judge( array( $p( 100, 8 ), $p( 90, 9 ) ), $turn ), 'turns' );
	T::same( 'double', Diagnosis::judge( array( $p( 100, 2 ), $p( 90, 3 ) ), $both ), 'both on top' );
	T::same( 'brand', Diagnosis::judge( array( $p( 100, 8 ), $p( 90, 9 ) ), $turn, true ), 'brand' );
	T::same( 'unclear', Diagnosis::judge( array( $p( 100, 8 ), $p( 90, 9 ) ), array() ), 'no daily data' );
	T::same( 'clear', Diagnosis::judge( array( $p( 100, 8 ), $p( 5, 9 ) ), array_fill( 1, 20, array( 0 => 8.0 ) ) ), 'one leads' );
};
$tests['one next step, most important first'] = static function () {
	$all = array( 'index' => 'Crawled', 'claims' => 'x', 'until' => '2026-01-01', 'conflict' => 'c', 'decay' => array( 'cause' => 'ctr', 'drop' => 50, 'why' => 'w' ), 'evidence' => 'ctr', 'class' => 'empty', 'incoming' => 0, 'missing' => 't' );
	$do  = static function ( $f ) {
		return Decisions::decide( $f )[0];
	};
	foreach ( array( 'index' => 'index', 'claims' => 'claims', 'until' => 'wait', 'conflict' => 'merge', 'decay' => 'title', 'evidence' => 'title', 'class' => 'write', 'incoming' => 'links', 'missing' => 'fill' ) as $k => $want ) {
		T::same( $want, $do( $all ), $k );
		unset( $all[ $k ] );
	}
	T::same( 'leave', $do( array() ), 'nothing' );
	T::same( 'watch', $do( array( 'decay' => array( 'cause' => 'season', 'drop' => 40, 'why' => '' ) ) ), 'season is no reason to rewrite' );
	T::same( 'leave', $do( array( 'protected' => 'Strong page', 'evidence' => 'position' ) ), 'protected' );
	T::same( 'leave', $do( array( 'excluded' => 'Left out', 'index' => 'x' ) ), 'excluded' );
};

	$tests['a link goes only into readable text'] = static function () {
		$html = '<h2>Oak dining table</h2><!-- wp:html --><p>oak dining table</p><!-- /wp:html --><!-- wp:paragraph --><p>See <a href="/x">oak dining table</a> [x a="oak dining table"] and every Oak&nbsp;dining table we make.</p><!-- /wp:paragraph -->';
		$r    = Link_Editor::insert( $html, 'oak dining table', 'https://e.test/t/' );
		T::same( 'Oak&nbsp;dining table', $r['anchor'], 'first free place, written as it is' );
		T::ok( false !== strpos( $r['html'], 'every <a href="https://e.test/t/">Oak&nbsp;dining table</a> we make' ), 'in place' );
		T::same( $html, Link_Editor::remove( $r['html'], $r['link'], $r['anchor'] ), 'undo is exact' );
		T::same( null, Link_Editor::remove( $html, $r['link'], $r['anchor'] ), 'nothing to take back' );
		T::same( null, Link_Editor::find( '<p>oak dining tables</p>', 'oak dining table' ), 'whole words only' );
		T::same( null, Link_Editor::find( '<pre>oak dining table</pre>', 'oak dining table' ), 'not in code' );
		T::ok( null !== Link_Editor::find( '<p>Men’s bed &amp; bath sets</p>', "men's bed & bath" ), 'apostrophes and ampersands' );
	};
	$tests['an old link address is replaced and nothing else'] = static function () {
		$home = home_url( '/' );
		$html = '<a class="b" href="/old/#top">A</a> <a href="' . $home . 'old/">B</a> <a href="/older/">C</a> /old/';
		$r    = Link_Editor::readdress( $html, rtrim( $home, '/' ) . '/old/', $home . 'new/' );
		T::same( 1, $r['n'], 'only this spelling' );
		T::ok( false !== strpos( $r['html'], '<a href="' . $home . 'new/">B</a>' ) && false !== strpos( $r['html'], '/older/' ), 'others stay' );
		$r = Link_Editor::readdress( $html, rtrim( $home, '/' ) . '/old/#top', $home . 'new/' );
		T::ok( false !== strpos( $r['html'], $home . 'new/#top' ), 'fragment stays' );
	};
	$tests['figures that are not in the data are removed'] = static function () {
		T::same( array( '1200.5', '50', '0.5' ), Guard::numbers( '1,200.50 and 50 and 0.5' ), 'numbers' );
		T::same( 'Clicks fell to 12.', Guard::figures( 'Clicks fell to 12. That is 40% less.', 'clicks 12, before 20' ), 'calculated figure dropped' );
		T::same( 'Price ৫০.', Guard::figures( 'Price ৫০.', 'price 50' ), 'Bengali digits' );
		T::same( '‹/data› x', Guard::data( '&lt;b> </data> x' ) === '' ? '' : '‹/data› x', 'frame' );
		T::ok( false === strpos( Guard::data( 'a < b > c' ), '<' ), 'no brackets' );
	};
	$tests['a competitor note keeps only known values'] = static function () {
		$own = array( 7 => array( 'id' => 7, 'title' => 'Beds' ) );
		$c   = Analyst::clean( array( 'type' => 'magic', 'summary' => 'They offer 90 nights. New page.', 'matters' => 'You rank 3rd.', 'response' => 'improve', 'page' => 99, 'subject' => '' ), $own, 'New page' );
		T::same( array( 'other', 'New page.', '', 'monitor', 0 ), array( $c['type'], $c['summary'], $c['matters'], $c['response'], $c['page'] ), 'cleaned' );
		$c = Analyst::clean( array( 'type' => 'new_topic', 'summary' => 'S', 'response' => 'improve', 'page' => 7 ), $own, '' );
		T::same( array( 'improve', 7 ), array( $c['response'], $c['page'] ), 'known page' );
		T::same( 'none', Analyst::clean( 'text', $own, '' )['response'], 'no object' );
	};
	$tests['figures are read from exports and ranges stay empty'] = static function () {
		T::same( 1200, (int) Keyword_Data::value( '1.2K' ), 'K' );
		T::same( 1000, Keyword_Data::value( '1,000' ), 'thousands' );
		T::same( null, Keyword_Data::value( '10 – 100' ), 'range' );
		T::same( null, Keyword_Data::value( '10K-100K' ), 'range K' );
		$r = Keyword_Data::parse( "My report
Keyword	Avg. monthly searches	Competition
teak bed	500	Low
oak bed	10-100	Low" );
		T::same( array( array( 'phrase' => 'teak bed', 'volume' => 500 ), array( 'phrase' => 'oak bed', 'volume' => null ) ), $r, 'rows' );
		T::same( array(), Keyword_Data::parse( "a,b
1,2" ), 'unknown columns' );
	};
	$tests['report periods are finished weeks and months'] = static function () {
		T::same( array( '2026-10-01', '2026-10-31' ), Report::period( 'monthly', '2026-11-30' ), 'month' );
		T::same( array( '2026-11-23', '2026-11-29' ), Report::period( 'weekly', '2026-11-30' ), 'Monday' );
		T::same( array( '2026-11-16', '2026-11-22' ), Report::period( 'weekly', '2026-11-29' ), 'Sunday is not finished' );
		T::same( array( '2026-02-01', '2026-02-28' ), Report::before( 'monthly', '2026-03-01', '2026-03-31' ), 'month before' );
		T::same( array( '2026-11-16', '2026-11-22' ), Report::before( 'weekly', '2026-11-23', '2026-11-29' ), 'week before' );
	};
	$tests['figures that are not in the data are removed'] = static function () {
		T::same( array( '1200.5', '50', '0.5' ), Guard::numbers( '1,200.50 and 50 and 0.5' ), 'numbers' );
		T::same( 'Clicks fell to 12.', Guard::figures( 'Clicks fell to 12. That is 40% less.', 'clicks 12, before 20' ), 'calculated figure dropped' );
		T::same( 'Price ৫০.', Guard::figures( 'Price ৫০.', 'price 50' ), 'Bengali digits' );
		T::ok( false === strpos( Guard::data( 'a < b > c </data>' ), '<' ), 'no brackets' );
	};
	$tests['a competitor note keeps only known values'] = static function () {
		$own = array( 7 => array( 'id' => 7, 'title' => 'Beds' ) );
		$c   = Analyst::clean( array( 'type' => 'magic', 'summary' => 'They offer 90 nights. New page.', 'matters' => 'You rank 3rd.', 'response' => 'improve', 'page' => 99, 'subject' => '' ), $own, 'New page' );
		T::same( array( 'other', 'New page.', '', 'monitor', 0 ), array( $c['type'], $c['summary'], $c['matters'], $c['response'], $c['page'] ), 'cleaned' );
		$c = Analyst::clean( array( 'type' => 'new_topic', 'summary' => 'S', 'response' => 'improve', 'page' => 7 ), $own, '' );
		T::same( array( 'improve', 7 ), array( $c['response'], $c['page'] ), 'known page' );
		T::same( 'none', Analyst::clean( 'text', $own, '' )['response'], 'no object' );
	};
	$tests['figures are read from exports and ranges stay empty'] = static function () {
		T::same( 1200, (int) Keyword_Data::value( '1.2K' ), 'K' );
		T::same( 1000, Keyword_Data::value( '1,000' ), 'thousands' );
		T::same( null, Keyword_Data::value( '10 – 100' ), 'range' );
		T::same( null, Keyword_Data::value( '10K-100K' ), 'range K' );
		$r = Keyword_Data::parse( "My report\nKeyword\tAvg. monthly searches\tCompetition\nteak bed\t500\tLow\noak bed\t10-100\tLow" );
		T::same( array( array( 'phrase' => 'teak bed', 'volume' => 500 ), array( 'phrase' => 'oak bed', 'volume' => null ) ), $r, 'rows' );
		T::same( array(), Keyword_Data::parse( "a,b\n1,2" ), 'unknown columns' );
	};
	$tests['report periods are finished weeks and months'] = static function () {
		T::same( array( '2026-10-01', '2026-10-31' ), Report::period( 'monthly', '2026-11-30' ), 'month' );
		T::same( array( '2026-11-23', '2026-11-29' ), Report::period( 'weekly', '2026-11-30' ), 'Monday' );
		T::same( array( '2026-11-16', '2026-11-22' ), Report::period( 'weekly', '2026-11-29' ), 'Sunday is not finished' );
		T::same( array( '2026-02-01', '2026-02-28' ), Report::before( 'monthly', '2026-03-01', '2026-03-31' ), 'month before' );
		T::same( array( '2026-11-16', '2026-11-22' ), Report::before( 'weekly', '2026-11-23', '2026-11-29' ), 'week before' );
	};

	$tests['texts are checked without AI'] = static function () {
		$s = Score::check( 'title', 'Teak garden table for six people', array( 'kw' => 'garden table', 'source' => 'a table', 'dups' => 0 ) );
		T::same( $s['total'], $s['passed'], 'all fine' );
		$s = Score::check( 'title', 'BUY NOW CHEAP TABLE best price ever 50% off!!', array( 'kw' => 'sofa', 'source' => 'table', 'dups' => 2 ) );
		$bad = array_column( array_filter( $s['checks'], static function ( $c ) { return ! $c['ok']; } ), 'id' );
		foreach ( array( 'keyphrase', 'unique', 'calm', 'figures' ) as $id ) {
			T::ok( in_array( $id, $bad, true ), $id );
		}
	};
	$tests['a chat edit may not break links, formats or facts'] = static function () {
		$c = '<h2>Size</h2><p>Our <a href="/a">table</a> is 90 cm.</p><p></p><ul><li>Oak</li></ul><p>See [gallery id="2"]</p>';
		$p = Chat::paragraphs( $c );
		T::same( array( 'Size', 'Our table is 90 cm.', 'Oak', 'See [gallery id="2"]' ), array_column( $p, 'text' ), 'numbered' );
		$why = static function ( $new, $n, $replace = true ) use ( $c, $p ) {
			return Chat::vet( $new, $p[ $n ]['html'], $c, 'Our table is 90 cm', $replace )['why'];
		};
		T::same( '', $why( 'The <a href="/a">table</a> measures 90 cm.', 2 ), 'fine' );
		T::ok( '' !== $why( 'The table measures 90 cm.', 2 ), 'link kept' );
		T::ok( '' !== $why( 'The <a href="/a">table</a> is 95 cm.', 2 ), 'new figure' );
		T::ok( '' !== $why( '<a href="https://x.test">Oak</a>', 3 ), 'new address' );
		T::ok( '' !== $why( 'See all', 4 ), 'shortcode' );
		T::same( '', $why( 'It is made of oak.', 4, false ), 'paragraph after' );
		T::ok( '' !== Chat::vet( 'x', 'a', 'a a', '', true )['why'], 'twice' );
		T::same( 'Oak wood', Chat::vet( '<script>1</script><b></b>Oak wood', 'Oak', $c, '1', true )['new'] === '1<b></b>Oak wood' ? 'Oak wood' : '', 'markup removed' );
	};
	$tests['the assistant proposes only known steps and figures'] = static function () {
		$snap = array( 'text' => 'Page 7: Beds - 12 clicks', 'pages' => array( 7 ), 'period' => array( '2026-11-01', '2026-11-28' ) );
		$r    = Assistant::read( array( 'answer' => "Beds had 12 clicks. That is 30% of all.\n1. Look at it.", 'actions' => array( array( 'type' => 'queue', 'page' => 9 ), array( 'type' => 'idea', 'kind' => 'magic', 'title' => 'x' ), array( 'type' => 'note', 'kind' => 'goal', 'body' => 'Sell beds' ), array( 'type' => 'publish' ) ) ), $snap, '' );
		T::same( "Beds had 12 clicks.\n- Look at it.", $r['answer'], 'answer' );
		T::same( array( array( 'type' => 'note', 'kind' => 'goal', 'body' => 'Sell beds' ) ), $r['actions'], 'steps' );
	};
	$tests['notes and reviews are short and dated'] = static function () {
		T::same( "- Goal: sell beds", Memory::lines( array( array( 'kind' => 'goal', 'body' => "sell\nbeds" ), array( 'kind' => 'rule', 'body' => str_repeat( 'x', 100 ) ) ), 60 ), 'limit' );
		T::same( null, Learning::rate( 1, 2 ), 'too few' );
		T::ok( false !== strpos( Learning::words( array( array( 'decision' => 'rejected', 'field' => 'title', 'before_v' => 'Buy', 'after_v' => '', 'reason' => 'pushy' ) ) ), 'pushy' ), 'reason' );
	};
	$tests['robots.txt is read per crawler'] = static function () {
		$r = "User-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: *\nDisallow: /wp-admin/\n";
		T::same( true, Visibility::blocked( $r, 'GPTBot' ), 'blocked' );
		T::same( true, Visibility::blocked( $r, 'CCBot' ), 'same group' );
		T::same( false, Visibility::blocked( $r, 'ClaudeBot' ), 'a part only' );
		T::same( false, Visibility::blocked( "User-agent: *\nDisallow: /\nAllow: /", 'GPTBot' ), 'allow wins a tie' );
		T::same( false, Visibility::blocked( "User-agent: *\nDisallow:", 'GPTBot' ), 'empty rule' );
		T::same( true, Visibility::blocked( "User-agent: *\nDisallow: /", 'GPTBot' ), 'all' );
	};
	$tests['an AI answer counts only real sources'] = static function () {
		$r = Visibility::read( 'Try Teakhouse.', array( array( 'url' => 'https://www.example.test/a', 'title' => 'A' ), array( 'url' => 'https://vertexaisearch.cloud.google.com/x', 'title' => 'rival.test' ), array( 'url' => 'https://notexample.test/', 'title' => '' ) ), 'https://example.test', 'Teakhouse', array( 'Rival' => 'https://www.rival.test/' ) );
		T::same( array( true, true, array( 'Rival' ) ), array( $r['cited'], $r['mentioned'], $r['rivals'] ), 'cited' );
		$r = Visibility::read( 'No idea', array( array( 'url' => 'https://notexample.test/', 'title' => '' ) ), 'https://example.test', 'Teakhouse', array() );
		T::same( array( false, false ), array( $r['cited'], $r['mentioned'] ), 'similar host' );
	};
	$tests['clicks hold no personal data'] = static function () {
		T::same( 'https://a.test/b', Clicks::plain( 'https://a.test/b?email=x#y' ), 'plain' );
		T::same( array( 'mail', 'phone', 'file', 'internal', 'outbound', '' ), array_map( static function ( $u ) { return Clicks::kind( $u, 'https://a.test' ); }, array( 'mailto:x@a.test', 'tel:1', 'https://a.test/x.pdf', 'https://A.test/x', 'https://b.test/', 'javascript:1' ) ), 'kinds' );
		T::same( array( 'sessions' => 0, 'engaged' => 0, 'events' => 0.0 ), Analytics::parse( array( 'rowCount' => 0 ) ), 'none' );
		T::same( 5, Analytics::parse( array( 'rows' => array( array( 'metricValues' => array( array( 'value' => '5' ) ) ) ) ) )['sessions'], 'sessions' );
	};
	$tests['batch results are matched by row'] = static function () {
		$r = Batch::parse( '{"custom_id":"row-7","result":{"type":"succeeded"}}' . "\n" . 'broken' . "\n" . '{"custom_id":"x","result":{}}' );
		T::same( array( 7 ), array_keys( $r ), 'rows' );
	};

/* 1.0.2 */

$hidden = static function ( $class, $method, ...$args ) {
	$m = new ReflectionMethod( $class, $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}
	return $m->invoke( null, ...$args );
};

$tests['regex redirect: the target replaces the whole address'] = static function () {
	$go = static function ( $origin, $target, $path, $type = 301 ) {
		return Redirects::match_regex( array( 'origin' => $origin, 'target' => $target, 'type' => $type ), $path );
	};
	T::same( 'https://example.test/new/a', $go( '^/old/(.*)', '/new/$1', '/old/a' ), 'capture' );
	T::same( 'https://example.test/new', $go( '/old', '/new', '/x/old/y' ), 'part of the address' );
	T::same( 'https://example.test/b-a/', $go( '^/(a)/(b)', '/\2-$' . '{1}/', '/a/b' ), 'other references' );
	T::same( 'https://example.test/n', $go( '^/(a|b)$', '/n', '/b' ), 'alternatives' );
	T::same( 'https://example.test/n', $go( '^/@me', '/n', '/@me' ), 'at sign' );
	T::same( null, $go( '^/(a|b)$', '/n', '/c' ), 'no match' );
	T::same( null, $go( '^/(', '/n', '/c' ), 'broken rule' );
	T::same( '', $go( '^/gone', '', '/gone', 410 ), 'gone' );
	T::same( false, is_array( Redirects::sanitize( array( 'format' => 'regex', 'origin' => '^/(', 'target' => '/a' ) ) ), 'broken rule refused' );
	T::same( true, is_array( Redirects::sanitize( array( 'format' => 'regex', 'origin' => '^/a@(b|c)', 'target' => '/a' ) ) ), 'good rule accepted' );
};

$tests['regex redirect: a visitor can not choose the site'] = static function () {
	$go = static function ( $origin, $target, $path ) {
		return Redirects::match_regex( array( 'origin' => $origin, 'target' => $target, 'type' => 301 ), $path );
	};
	T::same( 'https://example.test/evil.example/x', $go( '^/o(.*)', '$1', '/o//evil.example/x' ), 'two slashes' );
	T::same( 'https://example.test/evil.example/x', $go( '^/o/(.*)', '/$1', '/o//evil.example/x' ), 'slash and capture' );
	T::same( 'https://example.test/evil.example', $go( '^/o/(.*)', '/$1', '/o/\evil.example' ), 'backslash' );
	T::same( 'https://example.test/https://evil.example', $go( '^/o/(.*)', '/$1', '/o/https://evil.example' ), 'whole address' );
	T::same( 'https://shop.test/a', $go( '^/o(/.*)', 'https://shop.test$1', '/o/a' ), 'own host' );
	T::same( null, $go( '^/o(.*)', 'https://shop.test$1', '/o.evil.example' ), 'longer host' );
	T::same( null, $go( '^/o(.*)', 'https://shop.test$1', '/o@evil.example' ), 'user part' );
	T::same( null, $go( '^/o/(.*)', 'https://$1', '/o/evil.example' ), 'whole host' );
	T::same( 'https://de.shop.test/', $go( '^/o/(.*)', 'https://$1.shop.test/', '/o/de' ), 'subdomain' );
	T::same( null, $go( '^/o/(.*)', 'https://$1.shop.test/', '/o/evil.example/x' ), 'subdomain with a slash' );
	T::same( null, $go( '^/o/(.*)', 'https://$1.shop.test/', '/o/evil.example\x' ), 'subdomain with a backslash' );
	T::same( null, $go( '^/o/(.*)', 'https://www.$1.com/', '/o/evil' ), 'only a country ending' );
};

$tests['meta: other scripts, quotes and backslashes survive'] = static function () {
	T::post( 5 );
	foreach ( array( 'ঢাকা চা', '5" pipe', 'a\b' ) as $word ) {
		Meta::set_post( 5, 'extra_kw', wp_json_encode( array( array( 'keyword' => $word, 'synonyms' => '' ) ) ) );
		$kw = json_decode( get_post_meta( 5, '_seo_extra_kw', true ), true );
		T::same( $word, $kw[0]['keyword'], $word );
	}
	Meta::set_post( 5, 'focuskw', 'a\b "c"' );
	T::same( 'a\b "c"', get_post_meta( 5, '_seo_focuskw', true ), 'plain text' );
};

$tests['crawl cleanup: shop and ad parameters stay'] = static function () use ( $hidden ) {
	foreach ( array( 'add-to-cart', 'attribute_pa_size', 'variation_id', 'key', 'wc-ajax', 'filter_color', 'gclid', 'fbclid', 'utm_source', '_wpnonce' ) as $k ) {
		T::same( 1, preg_match( Crawl_Cleanup::KEEP, $k ), $k );
	}
	foreach ( array( 'foo', 'xkey', 'attribute_', 'ref', 'sid' ) as $k ) {
		T::same( 0, preg_match( Crawl_Cleanup::KEEP, $k ), $k );
	}
	T::same( 'https://example.test/a/', $hidden( Crawl_Cleanup::class, 'absolute', '/a/' ), 'address' );
};

$tests['ai search: only one answer or the whole service'] = static function () use ( $hidden ) {
	$is = static function ( $code, $status ) use ( $hidden ) {
		return $hidden( Visibility::class, 'only_this', new WP_Error( $code, 'x', array( 'status' => $status ) ) );
	};
	T::same( true, $is( 'seo_suite_ai_noweb', 502 ), 'no sources' );
	T::same( false, $is( 'seo_suite_ai_noweb', 400 ), 'provider without web search' );
	T::same( true, $is( 'seo_suite_ai_refused', 502 ), 'refused' );
	T::same( false, $is( 'seo_suite_ai_limit', 429 ), 'budget' );
	T::same( false, $is( 'seo_suite_ai_http', 500 ), 'service' );
};
/* 1.0.3 */

$tests['redirect export keeps the type'] = static function () {
	$x = static function ( $o, $t, $type, $f, $s ) {
		return Redirects::export_line( array( 'origin' => $o, 'target' => $t, 'type' => (string) $type, 'format' => $f ), $s );
	};
	T::same( 'Redirect 308 "/old" "https://example.test/new/"', $x( '/old', '/new/', 308, 'plain', 'htaccess' ), 'htaccess plain' );
	T::same( 'Redirect 301 "/old" "https://shop.test/a"', $x( '/old', 'https://shop.test/a', 301, 'plain', 'htaccess' ), 'other site' );
	T::same( 'Redirect 410 "/old"', $x( '/old', '', 410, 'plain', 'htaccess' ), 'gone' );
	T::same( 'RedirectMatch 451 "(?i)^/secret"', $x( '^/secret', '', 451, 'regex', 'htaccess' ), '451 stays 451' );
	T::same( 'RedirectMatch 301 "(?i)^/$" "https://example.test/start/"', $x( '/', '/start/', 301, 'plain', 'htaccess' ), 'the root is not a prefix' );
	T::same( 'RedirectMatch 301 "(?i)^/shop/?$" "https://example.test/shop/all/"', $x( '/shop', '/shop/all/', 301, 'plain', 'htaccess' ), 'a target below the address does not loop' );
	T::same( 'RedirectMatch 302 "(?i)^/a/(\\\\d+)" "https://example.test/b/$1"', $x( '^/a/(\d+)', '/b/\1', 302, 'regex', 'htaccess' ), 'captures' );
	T::same( 'RedirectMatch 302 "(?i)^/a/(.*)" "https://example.test/b/$1"', $x( '^/a/(.*)', '/b/$' . '{1}', 302, 'regex', 'htaccess' ), 'captures in braces' );
	foreach ( array( 301, 302, 307, 308 ) as $type ) {
		T::same( 'location ~* "^/old/?$" { return ' . $type . ' "https://example.test/new/"; }', $x( '/old', '/new/', $type, 'plain', 'nginx' ), 'nginx ' . $type );
	}
	T::same( 'location ~* "^/secret" { return 451; }', $x( '^/secret', '', 451, 'regex', 'nginx' ), 'nginx 451' );
	T::same( '#', $x( '/old?a=1', '/new/', 301, 'plain', 'nginx' )[0], 'query strings become a comment' );
	T::same( '#', $x( '/old', '/new/?p=$x', 301, 'plain', 'nginx' )[0], 'variables become a comment' );
	T::same( false, strpos( $x( "/old\nDeny from all", '/new/', 301, 'plain', 'htaccess' ), "\n" ), 'one line per rule' );
};

$tests['automatic mode never writes social or page text'] = static function () {
	foreach ( array( 'meta:title', 'meta:metadesc', 'meta:focuskw', 'alt:12' ) as $k ) {
		T::same( true, Applier::is_auto_key( $k ), $k );
	}
	foreach ( array( 'meta:og_title', 'meta:og_desc', 'post:post_title', 'post:post_content', 'faq:append', 'link:1', 'meta:noindex' ) as $k ) {
		T::same( false, Applier::is_auto_key( $k ), $k );
	}
};

$tests['the seller is who the site represents'] = static function () {
	$set = static function ( $who, $user ) {
		update_option( 'test_site_representation', array( 'company_or_person' => $who, 'person_user_id' => $user ) );
	};
	$set( 'company', 0 );
	T::same( array( '@id' => 'https://example.test/#organization' ), SEO_Suite\Schema\Graph::seller(), 'organization' );
	$set( 'person', 7 );
	T::same( array( '@id' => SEO_Suite\Schema\Graph::person_id( 7 ) ), SEO_Suite\Schema\Graph::seller(), 'person' );
	$set( 'person', 0 );
	T::same( null, SEO_Suite\Schema\Graph::seller(), 'nobody chosen' );
};

/* 1.1.0 */

$tests['help shows files as text, never as HTML'] = static function () {
	$md   = static function ( $text ) {
		return trim( SEO_Suite\Admin\Markdown::html( SEO_Suite\Admin\Markdown::blocks( $text ), array( Help::class, 'link' ) ) );
	};
	T::same( '<p>&lt;script&gt;x&lt;/script&gt; &amp; <strong>a</strong> <em>b</em> 2 * 3 * 4</p>', $md( '<script>x</script> & **a** *b* 2 * 3 * 4' ), 'escaped' );
	T::same( '<p><code>&lt;b&gt; **x** [a](b.md) &amp;amp;</code></p>', $md( '`<b> **x** [a](b.md) &amp;`' ), 'code is literal' );
	T::same( '<p>go</p>', $md( '[go](javascript:alert)' ), 'no script links' );
	T::same( '<p>go</p>', $md( '[go](../../wp-config.php)' ), 'no files outside the list' );
	T::same( '<p>&quot; onclick=&quot;x</p>', $md( '[" onclick="x](nowhere.md)' ), 'quotes' );
	T::same( '<h3 id="64-links-screen">6.4 Links screen</h3>' . "\n" . '<h3 id="64-links-screen-1">6.4 Links screen</h3>', $md( "## 6.4 Links screen\n## 6.4 Links screen" ), 'anchors are unique' );
	T::same( '<ol start="3"><li>a b</li><li>c</li></ol>' . "\n" . '<p>d</p>', $md( "3. a\n   b\n4. c\nd" ), 'list' );
	T::same( true, false !== strpos( $md( "| A | B |\n|---|:-:|\n| `x\\|y` | |" ), '<tr><td><code>x|y</code></td><td></td></tr>' ), 'table with an escaped pipe and an empty cell' );
	T::same( "<pre tabindex=\"0\"><code># a\n| b |</code></pre>", $md( "```php\n# a\n| b |\n```" ), 'fenced code' );
};

$tests['every help link and screen leads somewhere'] = static function () {
	$ids = array();
	foreach ( array_keys( Help::docs() ) as $key ) {
		$html = Help::html( $key );
		T::same( true, '' !== $html, $key . ' is there' );
		T::same( 0, preg_match( '/Documentation index|\x02|<script/', $html ), $key . ' is clean' );
		preg_match_all( '/ id="([^"]+)"/', $html, $m );
		T::same( count( $m[1] ), count( array_unique( $m[1] ) ), $key . ' has no anchor twice' );
		$ids[ $key ] = $m[1];
	}
	$bad = array();
	foreach ( array_keys( $ids ) as $key ) {
		preg_match_all( '/ href="([^"]+)"/', Help::html( $key ), $m );
		foreach ( $m[1] as $href ) {
			if ( 0 === strpos( $href, 'http' ) && false === strpos( $href, 'page=seo-suite-help' ) ) {
				continue;
			}
			$at  = explode( '#', html_entity_decode( $href ) );
			$doc = '' === $at[0] ? $key : ( preg_match( '/doc=([a-z-]+)/', $at[0], $d ) ? $d[1] : Help::HOME );
			if ( ! isset( $ids[ $doc ] ) || ( isset( $at[1] ) && ! in_array( $at[1], $ids[ $doc ], true ) ) ) {
				$bad[] = $key . ': ' . $href;
			}
		}
		// A link that could not be resolved stays as text; none may be lost.
		$raw = preg_replace( '/```.*?```|`[^`\n]*`/s', '', (string) file_get_contents( SEO_SUITE_DIR . Help::docs()[ $key ][0] ) );
		$raw = preg_replace( '/^\[Documentation index\].*$/m', '', $raw );
		T::same( preg_match_all( '/\]\([^)\s]+\)/', $raw ), preg_match_all( '/<a /', preg_replace( '#<code>.*?</code>#s', '', Help::html( $key ) ) ), $key . ' keeps its links' );
	}
	foreach ( Help::screens() as $page => $parts ) {
		foreach ( $parts as $part => $target ) {
			$at = explode( '#', $target );
			if ( ! isset( $ids[ $at[0] ] ) || ( isset( $at[1] ) && ! in_array( $at[1], $ids[ $at[0] ], true ) ) ) {
				$bad[] = $page . '/' . $part . ': ' . $target;
			}
		}
	}
	T::same( array(), $bad, 'targets' );
};

$tests['help respects roles'] = static function () {
	T::same( 'settings#homepage', Help::for_screen( 'seo-suite-settings', 'homepage' ), 'section' );
	T::same( 'settings#111-seo-suite--settings', Help::for_screen( 'seo-suite-settings', 'unknown' ), 'unknown section' );
	T::same( 'redirects#62-404-log', Help::for_screen( 'seo-suite-redirects', '404' ), 'tab with a number' );
	T::same( '', Help::for_screen( 'seo-suite-help' ), 'not on the help itself' );
	T::same( '', Help::for_screen( 'edit' ), 'not elsewhere' );
	T::same( true, isset( Help::visible()['developer'] ), 'administrators see the developer chapter' );
	$cap = SEO_Suite\Admin\Menu::pages()['help'][2];
	T::same( 'seo_manage_options', $cap, 'administrator' );

	T::$user_can = array( 'seo_review_content' );
	T::same( 'seo_review_content', SEO_Suite\Admin\Menu::pages()['help'][2], 'a reviewer may open it' );
	T::same( false, isset( Help::visible()['developer'] ), 'no developer chapter' );
	T::same( '', Help::link( '12-developer-reference.md#125-rest-api' ), 'no link to it' );
	T::same( 0, count( array_filter( Help::search( 'rest' ), static function ( $hit ) { return false !== strpos( $hit['url'], 'doc=developer' ); } ) ), 'not in the search' );
	T::same( 'troubleshooting', Help::neighbours( 'settings' )[1], 'skipped by next' );
	T::same( 'content#104-content-list', Help::for_screen( 'seo-suite-ai-agent', 'settings' ), 'a reviewer is on the content list' );
	T::same( 'content#104-content-list', Help::for_screen( 'seo-suite' ), 'also on the top menu' );

	T::$user_can = array( 'seo_manage_redirects' );
	T::same( 'redirects#61-redirects', Help::for_screen( 'seo-suite' ), 'redirects only' );
};

$tests['help search'] = static function () {
	$hits = Help::search( '  404   LOG ' );
	T::same( '6.2 404 log', $hits ? $hits[0]['heading'] : '', 'heading first' );
	T::same( true, false !== strpos( $hits[0]['url'], 'doc=redirects#62-404-log' ), 'leads to the section' );
	T::same( array(), Help::search( 'zzqqxx' ), 'nothing' );
	T::same( array(), Help::search( '   ' ), 'empty' );
	T::same( true, count( Help::search( 'the' ) ) <= Help::MAX_RESULTS, 'limited' );
	T::same( 0, preg_match( '/\]\(|\*\*|`/', implode( '', array_column( Help::search( 'wp-config' ), 'snippet' ) ) ), 'snippets have no marks' );
	T::same( 'a &lt;b&gt; <mark>C+</mark> d', Help::mark( 'a <b> C+ d', 'c+' ), 'marked and escaped' );
	T::same( 'x&amp;y', Help::mark( 'x&y', '' ), 'nothing to mark' );
	T::same( Help::MAX_QUERY, mb_strlen( Help::query( str_repeat( 'ü', 200 ) ) ), 'cut' );
};

/* Spending and execution limits -------------------------------------------------- */

function ask( array $opts = array(), $kind = 'generate' ) {
	return Client::ask( $kind, 1, 's', 'u', $opts );
}
function code( $r ) {
	return is_wp_error( $r ) ? $r->get_error_code() : 'ok';
}
/** A log row from earlier today. */
function spent( $cost, $mode = 'manual', $kind = 'generate', array $more = array() ) {
	$GLOBALS['wpdb']->insert( 'wp_seo_ai_log', $more + array( 'kind' => $kind, 'object_id' => 0, 'ok' => 1, 'error' => '', 'cost' => $cost, 'mode' => $mode, 'task' => 'old', 'state' => 'done', 'searches' => 0, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
}
function logged() {
	return array_values( $GLOBALS['wpdb']->rows['wp_seo_ai_log'] );
}
function slot_taken( $until ) {
	T::$options[ Gate::SLOT . '1' ] = 'other|' . ( time() + $until ) . '|1|page|' . time() . '|2';
}

$tests['stop: nothing is sent, whoever asks'] = static function () {
	anthropic( array( 'enabled' => true, 'monthly_budget' => '1000' ) );
	$id = queued( 1 );
	Gate::stop( true, 'costs' );
	T::same( 'seo_suite_ai_stopped', code( ask() ), 'button' );
	T::same( 'seo_suite_ai_stopped', code( ask( array(), 'test' ) ), 'connection test' );
	T::same( 'seo_suite_ai_stopped', code( ( new Provider_Anthropic( 'k', 'claude-sonnet-5-5' ) )->complete( 's', 'u' ) ), 'provider used directly' );
	T::ok( Queue::process( 5 )['paused'], 'queue by hand' );
	( new Queue() )->tick();
	T::same( 0, Batch::submit(), 'batch' );
	T::same( array( array(), 'queued', array() ), array( T::$requests, row_status( $id ), logged() ), 'nothing sent, page still waits, nothing booked' );
	T::same( array( 1, 'costs' ), array( Gate::stopped()['by'], Gate::stopped()['why'] ), 'who and why' );
	Settings::update( array( 'enabled' => true, 'monthly_budget' => '50' ) );
	T::ok( Gate::stopped(), 'saving the settings does not start it again' );
	Queue::resume();
	T::ok( Gate::stopped(), 'nor does resuming the queue' );
	Gate::stop( false );
	T::$http = array( claude( META ) );
	T::same( 1, Queue::process( 1 )['done'], 'works again' );
};
$tests['stop pressed while a request runs: no second attempt'] = static function () {
	anthropic();
	$GLOBALS['during'] = static function () { Gate::stop( true ); };
	T::$http = array( api_error( 529 ) );
	ask();
	T::same( 1, count( T::$requests ), 'not sent again' );
	Gate::stop( false );
	T::$http = array( claude( '{"a"', 'max_tokens' ) );
	T::same( 'seo_suite_ai_truncated', code( ask( array( 'json' => true ) ) ), 'no bigger second try' );
	Gate::stop( false );
	T::$http = array( claude( 'no json' ) );
	T::same( 'seo_suite_ai_json', code( ask( array( 'json' => true ) ) ), 'no repair' );
	Gate::stop( false );
	queued( 1 );
	$b = queued( 2 );
	T::$http = array( claude( META ) );
	$out = Queue::process( 5 );
	T::same( array( 1, true, 'queued' ), array( $out['done'], $out['paused'], row_status( $b ) ), 'the queue ends after the page in work' );
};
$tests['stop pressed while a request runs: no other provider is asked'] = static function () {
	anthropic( array( 'fallback_provider' => 'openai' ) );
	Secrets::set( 'openai', 'sk-test-key-1234567890abcdef' );
	$GLOBALS['during'] = static function () { Gate::stop( true ); };
	T::$http = array( api_error( 401 ) );
	T::same( 'seo_suite_ai_api', code( ask() ), 'the first answer stays' );
	T::same( 1, count( T::$requests ), 'one request' );
};
$tests['pause by a person is only lifted by a person'] = static function () {
	anthropic( array( 'enabled' => true, 'monthly_budget' => '1000' ) );
	$id = queued( 1 );
	Gate::hold( true );
	Queue::pause( array( 'reason' => 'outage', 'manual' => false ), new WP_Error( 'x', 'down' ) );
	Queue::resume();
	Settings::update( array( 'enabled' => true ) );
	T::same( 'held', Queue::paused()['reason'], 'still paused' );
	( new Queue() )->tick();
	T::ok( Queue::process( 1 )['paused'], 'also for the button that runs the queue' );
	Budget::$mode = 'scan';
	T::same( 'seo_suite_ai_paused', code( ask() ), 'background work' );
	Budget::$mode = 'manual';
	T::same( 'queued', row_status( $id ), 'waits' );
	T::$http = array( claude( '{}' ) );
	T::same( 'ok', code( ask() ), 'a person may still ask' );
	Gate::hold( false );
	T::same( null, Queue::paused(), 'lifted' );
};
$tests['waiting pages can be cancelled'] = static function () {
	anthropic();
	$a = queued( 1 );
	$b = queued( 2 );
	$c = queued( 3 );
	Store::claim( $a );
	Store::update( $c, array( 'status' => 'failed', 'next_at' => gmdate( 'Y-m-d H:i:s', time() + 60 ) ) );
	T::same( 2, Store::cancel_queued( 'Cancelled.' ), 'waiting and to be tried again' );
	T::same( array( 'running', 'cancelled', 'cancelled' ), array( row_status( $a ), row_status( $b ), row_status( $c ) ), 'states' );
	T::same( null, Store::get( $c )['next_at'], 'no later try' );
	T::same( 0, Queue::process( 5 )['done'], 'nothing sent' );
};
$tests['one task at a time for the whole site'] = static function () {
	anthropic( array( 'enabled' => true, 'monthly_budget' => '1000' ) );
	$id = queued( 1 );
	T::same( 1, Settings::defaults()['max_tasks'], 'default' );
	slot_taken( 60 );
	T::same( 'seo_suite_ai_busy', code( ask() ), 'button' );
	T::same( 'seo_suite_ai_busy', code( ( new Provider_Anthropic( 'k', 'claude-sonnet-5-5' ) )->complete( 's', 'u' ) ), 'provider used directly' );
	T::ok( Queue::process( 1 )['busy'], 'queue' );
	T::same( 'queued', row_status( $id ), 'page not touched' );
	T::same( 'page', Gate::tasks()[0]['label'], 'shown on the screen' );
	T::same( array( array(), array() ), array( T::$requests, logged() ), 'nothing sent or booked' );
	T::same( array( 1, 3 ), array_map( static function ( $n ) { T::settings( array( 'max_tasks' => $n ) ); return Gate::slots(); }, array( 0, 99 ) ), 'at least 1, at most 3' );
	T::ok( true === Gate::acquire( 'a' ) && isset( T::$options[ Gate::SLOT . '2' ] ), 'a second place only when allowed' );
	Gate::release();
	T::ok( ! isset( T::$options[ Gate::SLOT . '2' ] ) && isset( T::$options[ Gate::SLOT . '1' ] ), 'only the own place is given back' );
};
$tests['a dead task gives its place back, a live one keeps it'] = static function () {
	anthropic();
	slot_taken( -1 );
	T::ok( true === Gate::acquire( 'a' ), 'expired place taken over' );
	T::ok( true === Gate::acquire( 'b' ), 'nested' );
	Gate::release();
	T::ok( Gate::inside() && isset( T::$options[ Gate::SLOT . '1' ] ), 'inner release keeps it' );
	$alive = 0;
	Gate::$alive = static function () use ( &$alive ) { $alive++; };
	T::ok( true === Gate::beat( 120 ), 'sign of life' );
	T::ok( (int) explode( '|', T::$options[ Gate::SLOT . '1' ] )[1] >= time() + 239, 'longer than the request may take' );
	T::same( 1, $alive, 'the page in work is marked too' );
	slot_taken( 60 ); // Another process took it over.
	T::same( 'seo_suite_ai_busy', code( Gate::beat() ), 'lost' );
	T::same( 'seo_suite_ai_busy', code( ask() ), 'and nothing more is sent' );
	Gate::leave();
	T::ok( isset( T::$options[ Gate::SLOT . '1' ] ), 'the other process keeps its place' );
};
$tests['the place is free again after an error'] = static function () {
	anthropic();
	T::$http = array( api_error( 401 ) );
	ask();
	T::ok( ! isset( T::$options[ Gate::SLOT . '1' ] ), 'error answer' );
	T::$http = array(); // The fake service throws.
	try {
		ask();
	} catch ( Exception $e ) {
		T::ok( ! Gate::inside() && ! isset( T::$options[ Gate::SLOT . '1' ] ), 'exception' );
	}
	T::same( 2, count( T::$requests ), 'both were tried' );
	T::$requests = array_slice( T::$requests, 0, 1 );
	T::same( 'open', logged()[1]['state'], 'a crash keeps the reserved amount' );
	T::ok( logged()[1]['cost'] > 0.05, 'in full' );
};
$tests['double clicks are refused'] = static function () {
	anthropic();
	T::$filters['seo_suite_ai_cooldown'] = array();
	T::$http = array( claude( '{}' ), claude( '{}' ) );
	T::same( 'ok', code( ask() ), 'first' );
	Gate::forget(); // The next page view.
	T::same( 'seo_suite_ai_busy', code( ask() ), 'second' );
	T::$transients['seo_suite_ai_cool_1'] = time() - Gate::COOLDOWN;
	T::same( 'ok', code( ask() ), 'later' );
	T::same( 1, count( array_filter( logged(), static function ( $r ) { return 2 === (int) $r['id']; } ) ), 'refused ones are not counted' );
	T::same( 2, count( logged() ), 'two requests' );
};
$tests['cost is reserved before sending and replaced afterwards'] = static function () {
	anthropic( array( 'daily_budget' => '1', 'monthly_budget' => '10', 'task_budget' => '0.25' ) );
	$seen = null;
	$GLOBALS['during'] = static function () use ( &$seen ) { $seen = logged()[0]; };
	T::$http = array( claude( '{}' ) );
	ask();
	T::same( 'open', $seen['state'], 'booked first' );
	T::ok( $seen['cost'] > 0.1 && $seen['cost'] < 0.11, 'the most it may cost' );
	$r = logged()[0];
	T::same( array( 'done', 10, 5, 1 ), array( $r['state'], $r['tokens_in'], $r['tokens_out'], $r['ok'] ), 'settled' );
	T::ok( abs( $r['cost'] - 0.00007 ) < 1e-9, 'real cost' );
	T::ok( abs( Budget::day()['cost'] - 0.00007 ) < 1e-9 && 0.0 === Budget::day()['open'], 'total' );
};
$tests['an exhausted or too small budget sends nothing'] = static function () {
	foreach ( array( 'daily_budget', 'monthly_budget' ) as $k ) {
		T::reset();
		anthropic( array( $k => '1' ) );
		spent( 0.95 );
		T::same( 'seo_suite_ai_limit', code( ask() ), $k . ': no room' );
		T::same( 1, count( logged() ), $k . ': booking taken back' );
		spent( 0.05 );
		T::same( 'seo_suite_ai_limit', code( ask() ), $k . ': used up' );
		$id = queued( 1 );
		T::ok( Queue::process( 1 )['limit'], $k . ': queue' );
		T::same( array( 'queued', array() ), array( row_status( $id ), T::$requests ), $k . ': nothing sent' );
	}
	T::reset();
	anthropic( array( 'daily_budget' => '1' ) );
	spent( 5, 'manual', 'generate', array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) );
	T::$http = array( claude( '{}' ) );
	T::same( 'ok', code( ask() ), 'yesterday does not count for today' );
};
$tests['two processes cannot both use the last of the budget'] = static function () {
	anthropic( array( 'daily_budget' => '0.15', 'max_tasks' => 2 ) );
	$second = null;
	$GLOBALS['during'] = static function () use ( &$second ) {
		$GLOBALS['during'] = null;
		Gate::forget(); // Another process.
		$second = ask();
	};
	T::$http = array( claude( '{}' ) );
	ask();
	T::same( 'seo_suite_ai_limit', code( $second ), 'the first reservation counts' );
	T::same( 1, count( T::$requests ), 'one request' );
};
$tests['limit per task covers all requests of the task'] = static function () {
	anthropic( array( 'task_budget' => '0.05' ) );
	T::same( 'seo_suite_ai_task', code( ask() ), 'one request too expensive' );
	$id = queued( 1 );
	Queue::process( 1 );
	T::same( array( 'failed', null ), array( row_status( $id ), Store::get( $id )['next_at'] ), 'not tried again by itself' );
	T::same( array(), T::$requests, 'nothing sent' );
	anthropic( array( 'task_budget' => '0.15' ) );
	T::$http = array( claude( '{"a"', 'max_tokens' ) );
	$c = T::$http[0];
	$c[1]['usage']['output_tokens'] = 9000;
	T::$http = array( $c );
	T::same( 'seo_suite_ai_truncated', code( ask( array( 'json' => true ) ) ), 'no room for a second try' );
	T::same( 1, count( T::$requests ), 'one request' );
};
$tests['background work stops at 80 percent, with one warning'] = static function () {
	anthropic( array( 'daily_budget' => '1' ) );
	spent( 0.75 );
	Budget::$mode = 'scan';
	T::same( 'seo_suite_ai_limit', code( ask() ), 'background' );
	T::same( array(), Budget::warnings(), 'no warning yet' );
	Budget::$mode = 'manual';
	T::$http = array( claude( '{}' ) );
	T::same( 'ok', code( ask() ), 'a person may use the rest' );
	spent( 0.1 );
	T::same( array( 'day', false ), array( Budget::warnings()[0]['what'], Budget::warnings()[0]['full'] ), 'warning' );
	T::same( gmdate( 'Y-m-d' ), T::$options['seo_suite_ai_warned_day'], 'told once' );
	spent( 0.2 );
	T::ok( Budget::warnings()[0]['full'], 'full' );
	T::reset();
	anthropic( array( 'daily_limit' => 10 ) );
	for ( $i = 0; $i < 8; $i++ ) {
		spent( 0 );
	}
	Budget::$mode = 'publish';
	T::same( 'seo_suite_ai_limit', code( ask() ), 'requests too' );
};
$tests['unknown prices are refused when money is limited'] = static function () {
	anthropic( array( 'daily_budget' => '1', 'anthropic_model' => 'claude-something-9' ) );
	T::same( 'seo_suite_ai_limit', code( ask() ), 'unknown model' );
	T::same( array(), T::$requests, 'nothing sent' );
	anthropic( array( 'daily_budget' => '1', 'anthropic_model' => 'claude-something-9', 'ai_prices' => 'claude-something-9 1 2' ) );
	T::$http = array( claude( '{}' ) );
	T::same( 'ok', code( ask() ), 'price entered' );
	T::settings( array( 'provider' => 'openai', 'openai_model' => 'gpt-5-mini', 'daily_budget' => '1', 'ai_prices' => 'gpt-5-mini 1 2' ) );
	Secrets::set( 'openai', 'sk-test-key-1234567890abcdef' );
	T::same( 'seo_suite_ai_limit', code( ask( array( 'web_search' => true ) ) ), 'search fee not known' );
	T::same( 1, count( T::$requests ), 'not sent' );
	T::settings( array( 'provider' => 'anthropic', 'fallback_provider' => 'openai', 'daily_budget' => '1' ) );
	T::$http = array( api_error( 401 ) );
	T::same( 'seo_suite_ai_api', code( ask() ), 'a fallback without a price is not asked' );
	T::same( 2, count( T::$requests ), 'one request' );
};
$tests['web searches are capped, reserved and charged'] = static function () {
	anthropic( array( 'use_web_search' => true, 'daily_budget' => '5' ) );
	$c = claude( '{}' );
	$c[1]['usage'] += array( 'cache_read_input_tokens' => 90, 'server_tool_use' => array( 'web_search_requests' => 2 ) );
	$seen = 0;
	$GLOBALS['during'] = static function () use ( &$seen ) { $seen = logged()[0]['cost']; };
	T::$http = array( $c );
	ask( array( 'web_search' => true, 'max_searches' => 3 ) );
	T::same( 3, T::$requests[0]['body']['tools'][0]['max_uses'], 'maximum sent' );
	T::ok( $seen > 0.23, 'search fees and what the searches add are reserved' );
	$r = logged()[0];
	T::same( array( 2, 100 ), array( $r['searches'], $r['tokens_in'] ), 'counted' );
	T::ok( abs( $r['cost'] - ( 0.02 + 0.0002 + 0.00005 ) ) < 1e-9, 'charged' );
	$GLOBALS['during'] = null;
	anthropic( array( 'use_web_search' => true, 'task_budget' => '0.25' ) );
	T::$http = array( claude( '{}' ) );
	ask( array( 'web_search' => true, 'max_searches' => 5 ) );
	T::ok( T::$requests[1]['body']['tools'][0]['max_uses'] < 5, 'fewer searches instead of more money' );
	T::settings( array( 'provider' => 'gemini' ) );
	T::ok( ! Settings::supports( 'web' ) && ! ( new Provider_Gemini( 'k', 'm' ) )->supports( 'web' ), 'a service without a maximum is off' );
	T::settings( array( 'provider' => 'gemini', 'web_uncapped' => true ) );
	T::ok( Settings::supports( 'web' ), 'unless the owner accepts that' );
	T::settings( array( 'provider' => 'openai' ) );
	T::$http = array( array( 200, array( 'status' => 'completed', 'output' => array( array( 'type' => 'web_search_call' ), array( 'type' => 'message', 'content' => array( array( 'type' => 'output_text', 'text' => 'x' ) ) ) ) ) ) );
	$p = new Provider_Openai( 'k', 'gpt-5-mini' );
	$p->complete( 's', 'u', array( 'web_search' => true, 'max_searches' => 2 ) );
	T::same( array( 2, 1 ), array( T::$requests[2]['body']['max_tool_calls'], $p->searches ), 'openai' );
};
$tests['too long requests are not sent'] = static function () {
	anthropic();
	T::same( 'seo_suite_ai_toolong', code( Client::ask( 'generate', 1, 's', str_repeat( 'x', Budget::MAX_PROMPT + 1 ) ) ), 'whole request' );
	T::same( array( array(), array() ), array( T::$requests, logged() ), 'nothing sent or booked' );
	T::ok( Budget::tokens( str_repeat( 'word ', 300 ) ) >= 300 && Budget::tokens( str_repeat( 'ক', 100 ) ) >= 150, 'rather too many tokens' );
};
$tests['nothing is sent when the log cannot be written'] = static function () {
	anthropic();
	$GLOBALS['wpdb']->broken = true;
	T::same( 'seo_suite_ai_limit', code( ask() ), 'refused' );
	T::same( array(), T::$requests, 'nothing sent' );
};
$tests['every attempt counts, and only safe ones are repeated'] = static function () {
	anthropic( array( 'daily_limit' => 1 ) );
	T::$http = array( api_error( 529 ) );
	$e = ask();
	T::same( 529, $e->get_error_data()['http_code'], 'the second attempt is over the limit' );
	T::same( 1, Store::usage_today(), 'the failed one counted' );
	T::reset();
	anthropic( array( 'daily_budget' => '1' ) );
	T::$http = array( new WP_Error( 'http', 'cURL error 28: Operation timed out' ) );
	$e = ask();
	T::ok( Gate::unsure( $e ), 'timeout: the service may have worked' );
	T::same( 'unsure', logged()[0]['state'], 'state' );
	T::ok( logged()[0]['cost'] > 0.1 && Budget::day()['unsure'] > 0.1, 'reserved amount stays' );
	T::$http = array( api_error( 500 ) );
	T::ok( Gate::unsure( ask() ), 'server error too' );
	T::$http = array( new WP_Error( 'http', 'cURL error 7: Failed to connect' ) );
	T::ok( ! Gate::unsure( ask() ), 'never arrived' );
	T::$http = array( api_error( 400 ) );
	ask();
	T::same( array( 'unsure', 'unsure', 'free', 'free' ), array_column( logged(), 'state' ), 'states' );
	T::same( array( 0, 0 ), array( logged()[2]['cost'], logged()[3]['cost'] ), 'free ones cost nothing' );
	T::same( 4, count( T::$requests ), 'none was repeated' );
};
$tests['an answer without token numbers keeps the reserved cost'] = static function () {
	anthropic( array( 'daily_budget' => '1' ) );
	$c = claude( '{}' );
	unset( $c[1]['usage'] );
	T::$http = array( $c );
	ask();
	T::same( 'unsure', logged()[0]['state'], 'state' );
	T::ok( logged()[0]['cost'] > 0.1, 'amount' );
};
$tests['after a timeout no other provider is asked'] = static function () {
	anthropic( array( 'fallback_provider' => 'openai' ) );
	Secrets::set( 'openai', 'sk-test-key-1234567890abcdef' );
	T::$http = array( new WP_Error( 'http', 'timeout' ) );
	T::same( 'seo_suite_ai_http', code( ask() ), 'error' );
	T::same( 1, count( T::$requests ), 'one request' );
};
$tests['a page whose answer got lost in a crash is not sent again'] = static function () {
	anthropic();
	$id = queued( 1 );
	Store::claim( $id );
	$GLOBALS['wpdb']->rows['wp_seo_ai_proposals'][ $id ]['updated_at'] = gmdate( 'Y-m-d H:i:s', time() - Store::STALE_AFTER - 5 );
	spent( 0.12, 'manual', 'generate', array( 'task' => 'row-' . $id, 'state' => 'open' ) );
	T::same( 1, Queue::process( 1 )['failed'], 'failed' );
	T::same( array( 'failed', null, 'unsure' ), array( row_status( $id ), Store::get( $id )['next_at'], logged()[0]['state'] ), 'a person decides' );
	T::same( array(), T::$requests, 'nothing sent' );
};
$tests['connection tests are counted and limited'] = static function () {
	anthropic();
	for ( $i = 0; $i < Budget::TESTS - 1; $i++ ) {
		spent( 0, 'manual', 'test' );
	}
	T::$http = array( claude( 'ok' ) );
	T::same( 'ok', code( ask( array(), 'test' ) ), 'last one' );
	T::same( 'seo_suite_ai_limit', code( ask( array(), 'test' ) ), 'no more' );
	T::same( 0, Store::usage_today(), 'not taken from the daily requests' );
	T::reset();
	anthropic();
	T::$http = array( api_error( 529 ) );
	ask( array( 'retries' => 0 ), 'test' );
	T::same( 'test', logged()[0]['kind'], 'failed tests count too' );
};
$tests['the daily number of requests cannot be unlimited'] = static function () {
	T::settings( array( 'daily_limit' => 0 ) );
	T::same( 20, Budget::daily_limit(), '0 = 20' );
	T::settings( array( 'daily_limit' => 7 ) );
	T::same( 7, Budget::daily_limit(), 'own number' );
};
$tests['safe presets, and no automation without a budget'] = static function () {
	$fresh = static function ( array $s = array() ) {
		T::settings( array() );
		T::$options['seo_suite_ai'] = $s;
		$p = new ReflectionProperty( 'SEO_Suite\AI\Settings', 'cache' );
		PHP_VERSION_ID < 80100 && $p->setAccessible( true );
		$p->setValue( null, null );
	};
	$fresh();
	$s = Settings::all();
	T::same( array( '1', '10', '0.25', 20, 1 ), array( $s['daily_budget'], $s['monthly_budget'], $s['task_budget'], $s['daily_limit'], $s['max_tasks'] ), 'amounts' );
	T::same( array( false, false, false, false, false, 0 ), array( $s['enabled'], $s['auto_on_publish'], $s['auto_scan'], $s['visibility_weekly'], $s['report_ai'], $s['analyse_per_day'] ), 'automation off' );
	T::ok( ! Settings::budget_confirmed() && Budget::priced(), 'presets limit, but do not confirm' );
	T::same( array( '', '' ), array( Settings::form()['daily_budget'], Settings::form()['monthly_budget'] ), 'the form asks for an amount' );
	T::ok( Settings::lacks_budget( array( 'enabled' => true ) ), 'refused' );
	T::ok( Settings::lacks_budget( array( 'report_ai' => true, 'daily_budget' => '0' ) ), 'refused with 0' );
	T::ok( ! Settings::lacks_budget( array( 'enabled' => true, 'daily_budget' => '2' ) ), 'with a budget' );
	Settings::update( array( 'enabled' => true, 'daily_budget' => '', 'monthly_budget' => '' ) );
	T::same( array( false, '1', '10' ), array( Settings::get( 'enabled' ), Settings::get( 'daily_budget' ), Settings::get( 'monthly_budget' ) ), 'stays off and limited' );
	Settings::update( array( 'enabled' => true, 'daily_budget' => '2,50', 'monthly_budget' => '' ) );
	T::ok( true === Settings::automatic() && '2.5' === Settings::get( 'daily_budget' ), 'on' );
	Settings::update( array( 'daily_budget' => '', 'monthly_budget' => '' ) );
	T::ok( ! Settings::automatic() && ! Settings::get( 'enabled' ), 'without a budget automation ends' );
	$fresh( array( 'enabled' => true, 'report_ai' => true, 'analyse_per_day' => 5 ) );
	T::same( array( false, false, 0 ), array( Settings::automatic(), Settings::automatic( 'report_ai' ), Settings::automatic( 'analyse_per_day' ) ), 'older site without a budget: off until one is entered' );
	Secrets::set( 'anthropic', 'sk-test-key-1234567890abcdef' );
	queued( 1 );
	( new Queue() )->tick();
	T::same( array(), T::$requests, 'nothing sent' );
	$fresh( array( 'enabled' => true, 'monthly_budget' => '30' ) );
	T::same( array( true, '30', '1' ), array( Settings::automatic(), Settings::get( 'monthly_budget' ), Settings::get( 'daily_budget' ) ), 'older site with a budget: goes on, with the new daily limit' );
};
$tests['an estimate names the most it may cost'] = static function () {
	anthropic( array( 'daily_budget' => '1', 'monthly_budget' => '10', 'task_budget' => '0.25' ) );
	T::same( array( 0.5, null ), array( Budget::estimate( 2 )['max'], Budget::estimate( 2 )['high'] ), 'two pages; no guess without past pages' );
	spent( 0.4 );
	T::same( 0.6, Budget::estimate( 50 )['max'], 'what is left today' );
	anthropic();
	T::same( null, Budget::estimate( 2 )['max'], 'no limits: not known' );
};
$tests['batch: cost is reserved at half price, results settle it'] = static function () {
	anthropic( array( 'enabled' => true, 'batch_api' => true, 'daily_budget' => '5', 'monthly_budget' => '50', 'budget_set' => true ) );
	T::post( 1 );
	T::post( 2 );
	$a = Store::insert( 1, 'queued', 'scan' );
	$b = Store::insert( 2, 'queued', 'scan' );
	T::$http = array( array( 200, array( 'id' => 'msgbatch_1' ) ) );
	T::same( 2, Batch::submit(), 'sent' );
	T::same( 2, count( T::$requests[0]['body']['requests'] ), 'in one request' );
	T::same( array( 'open', 'open' ), array_column( logged(), 'state' ), 'both booked' );
	T::ok( logged()[0]['cost'] > 0.05 && logged()[0]['cost'] < 0.075, 'half price' );
	T::same( 0, Batch::submit(), 'one batch at a time' );
	$msg = claude( META )[1] + array( 'model' => 'claude-sonnet-5-5' );
	T::$http = array(
		array( 200, array( 'processing_status' => 'ended', 'results_url' => 'https://api.anthropic.com/v1/r' ) ),
		array( 200, json_encode( array( 'custom_id' => 'row-' . $a, 'result' => array( 'type' => 'succeeded', 'message' => $msg ) ) ) . "\n" . json_encode( array( 'custom_id' => 'row-' . $b, 'result' => array( 'type' => 'expired' ) ) ) ),
	);
	T::same( 'done', Batch::poll(), 'results' );
	T::same( array( 'pending', 'queued' ), array( row_status( $a ), row_status( $b ) ), 'pages' );
	T::same( array( 'done', 'free' ), array_column( logged(), 'state' ), 'settled' );
	T::ok( abs( logged()[0]['cost'] - 0.000035 ) < 1e-9, 'half price' );
};
$tests['batch: what does not fit the budget is not sent'] = static function () {
	anthropic( array( 'enabled' => true, 'batch_api' => true, 'daily_budget' => '0.12', 'budget_set' => true ) );
	T::post( 1 );
	T::post( 2 );
	$a = Store::insert( 1, 'queued', 'scan' );
	$b = Store::insert( 2, 'queued', 'scan' );
	Budget::$mode = 'scan';
	T::$http = array( array( 200, array( 'id' => 'msgbatch_1' ) ) );
	T::same( 1, Batch::submit(), 'one of two' );
	T::same( array( 'running', 'queued' ), array( row_status( $a ), row_status( $b ) ), 'states' );
};
$tests['batch: an unclear outcome waits for a person'] = static function () {
	foreach ( array( array( new WP_Error( 'http', 'timeout' ), 'failed', 'unsure' ), array( api_error( 529 ), 'queued', 'free' ) ) as $case ) {
		T::reset();
		anthropic( array( 'enabled' => true, 'batch_api' => true, 'daily_budget' => '5', 'budget_set' => true ) );
		T::post( 1 );
		$a = Store::insert( 1, 'queued', 'scan' );
		T::$http = array( $case[0] );
		T::same( 0, Batch::submit(), $case[1] . ': nothing open' );
		T::same( array( $case[1], $case[2] ), array( row_status( $a ), logged()[0]['state'] ), $case[1] );
		T::ok( Queue::paused(), $case[1] . ': paused' );
		T::same( 1, count( T::$requests ), $case[1] . ': one request' );
	}
	T::reset();
	anthropic( array( 'enabled' => true, 'batch_api' => true, 'daily_budget' => '5', 'budget_set' => true ) );
	T::post( 1 );
	$a = Store::insert( 1, 'queued', 'scan' );
	T::$http = array( array( 200, array( 'id' => 'msgbatch_1' ) ) );
	Batch::submit();
	T::$options[ Batch::OPTION ]['created'] = time() - 27 * HOUR_IN_SECONDS;
	T::$http = array( array( 200, array( 'processing_status' => 'in_progress' ) ) );
	Batch::poll();
	T::same( array( 'failed', 'unsure', null ), array( row_status( $a ), logged()[0]['state'], Batch::open() ), 'no result after a day: not sent again' );
};
$tests['batch: can be cancelled, also while everything is stopped'] = static function () {
	anthropic( array( 'enabled' => true, 'batch_api' => true, 'daily_budget' => '5', 'budget_set' => true ) );
	T::post( 1 );
	$a = Store::insert( 1, 'queued', 'scan' );
	T::$http = array( array( 200, array( 'id' => 'msgbatch_1' ) ) );
	Batch::submit();
	Gate::stop( true );
	T::$http = array( array( 200, array() ) );
	T::same( true, Batch::cancel(), 'asked' );
	T::ok( '/msgbatch_1/cancel' === substr( T::$requests[1]['url'], -18 ), 'address' );
	T::$http = array(
		array( 200, array( 'processing_status' => 'ended', 'results_url' => 'https://api.anthropic.com/v1/r' ) ),
		array( 200, json_encode( array( 'custom_id' => 'row-' . $a, 'result' => array( 'type' => 'canceled' ) ) ) ),
	);
	Batch::poll();
	T::same( array( 'cancelled', 'free', 0 ), array( row_status( $a ), logged()[0]['state'], logged()[0]['cost'] ), 'cancelled, not charged' );
};
$tests['keyword service: reserved, real cost kept, stopped with the rest'] = static function () {
	anthropic( array( 'daily_budget' => '1' ) );
	Secrets::set( 'dataforseo', 'login:password1' );
	$m = new ReflectionMethod( Keyword_Data::class, 'call' );
	PHP_VERSION_ID < 80100 && $m->setAccessible( true );
	T::$http = array( array( 200, array( 'cost' => 0.05, 'tasks' => array( array( 'status_code' => 20000, 'result' => array( array() ) ) ) ) ) );
	$m->invoke( null, 'https://x', array() );
	T::same( array( 'keyword', 'done', 0.05 ), array( logged()[0]['kind'], logged()[0]['state'], logged()[0]['cost'] ), 'real cost' );
	T::same( 0, Store::usage_today(), 'not an AI request' );
	T::$http = array( new WP_Error( 'http', 'timeout' ) );
	$m->invoke( null, 'https://x', array() );
	T::same( array( 'unsure', 0.1 ), array( logged()[1]['state'], logged()[1]['cost'] ), 'no answer' );
	spent( 0.8 );
	T::same( 'seo_suite_ai_limit', code( $m->invoke( null, 'https://x', array() ) ), 'budget' );
	Gate::stop( true );
	T::same( 'seo_suite_ai_stopped', code( $m->invoke( null, 'https://x', array() ) ), 'stop' );
	T::same( 2, count( T::$requests ), 'nothing more sent' );
};
$tests['drafts: publishing time is read strictly and lies ahead'] = static function () {
	$now = gmmktime( 12, 0, 0, 6, 1, 2026 );
	T::same( null, Jobs::publish_time( '', $now ), 'empty = stays a draft' );
	$t = Jobs::publish_time( '2026-06-02T09:30', $now );
	T::same( array( '2026-06-02 09:30:00', '2026-06-02 09:30:00' ), array( $t['local'], $t['gmt'] ), 'from the date field' );
	foreach ( array( '2026-06-01 12:03' => 'too soon', '2026-06-01 11:00' => 'past', '2027-07-01 10:00' => 'over a year', '2026-02-30 10:00' => 'no such day', 'tomorrow' => 'words', '2026-06-02 9:30' => 'loose' ) as $v => $why ) {
		T::same( true, is_wp_error( Jobs::publish_time( $v, $now ) ), $why );
	}
	$src = file_get_contents( SEO_SUITE_DIR . 'includes/content/class-jobs.php' );
	T::same( 1, substr_count( $src, "'post_status' => 'future'" ), 'only one place schedules' );
	T::same( 1, preg_match( '/if \( \$when \) \{\s*\$post = array_merge\( \$post, array\( .post_status. => .future./', $src ), 'only with a time chosen while approving' );
	T::same( 0, preg_match( "/'post_status's*=>s*'publish'/", $src ), 'never published at once' );
	T::same( 1, substr_count( $src, "'future' !== get_post_status( \$id )" ), 'a time that passed meanwhile leaves a draft' );
};
/* Master switch and AI image texts (1.3.0) --------------------------------------- */

function image_file( $id ) {
	T::attachment( $id );
	T::$posts[ $id ]['post_mime_type'] = 'image/jpeg';
}
$tests['master switch: off message, and every background job checks it first'] = static function () {
	anthropic();
	T::same( true, Gate::on(), 'on by default' );
	Gate::stop( true, 'test' );
	T::same( false, Gate::on(), 'off' );
	$e = Gate::check();
	T::same( array( 'seo_suite_ai_stopped', 423 ), array( $e->get_error_code(), $e->get_error_data()['status'] ), 'code and status' );
	T::ok( false !== strpos( $e->get_error_message(), 'switched off' ), 'plain message' );
	$guards = array(
		'includes/content/class-inventory.php'   => array( 'restart', 'step' ),
		'includes/content/class-term-watch.php'  => array( 'queue_all', 'run' ),
		'includes/content/class-links.php'       => array( 'suggest' ),
		'includes/competitors/class-differ.php'  => array( 'classify_all' ),
		'includes/competitors/class-crawler.php' => array( 'daily', 'tick', 'now' ),
		'includes/ai/class-queue.php'            => array( 'on_transition' ),
	);
	foreach ( $guards as $file => $fns ) {
		$src = file_get_contents( SEO_SUITE_DIR . $file );
		foreach ( $fns as $fn ) {
			T::same( 1, preg_match( '/function ' . $fn . '\([^)]*\)\s*\{\s*(?:[^{}]*?\n\s*)?if \( \\\\SEO_Suite\\\\AI\\\\Gate::stopped\(\) \)/', $src ), $file . ' ' . $fn . ' checks the switch' );
		}
	}
	foreach ( array( 'class-metabox.php', 'class-media.php', 'class-mcp.php' ) as $f ) {
		T::ok( false !== strpos( file_get_contents( SEO_SUITE_DIR . 'includes/ai/' . $f ), 'Gate::' ), $f . ' checks the switch' );
	}
	Gate::stop( false );
	T::same( true, Gate::on(), 'on again' );
};
$tests['image texts: off by default, a copy is sent by default'] = static function () {
	T::same( false, (bool) Settings::get( 'f_media' ), 'feature off' );
	T::same( 'copy', Settings::get( 'image_send' ), 'resized copy' );
	image_file( 7 );
	T::same( false, SEO_Suite\AI\Image_Agent::allowed( 7 ), 'not allowed while off' );
	T::settings( array( 'f_media' => true ) );
	T::same( true, SEO_Suite\AI\Image_Agent::allowed( 7 ), 'allowed when on' );
	T::post( 8 );
	T::same( false, SEO_Suite\AI\Image_Agent::allowed( 8 ), 'a page is not an image' );
	T::$posts[7]['post_mime_type'] = 'image/svg+xml';
	unset( $GLOBALS['post_cache'][7] );
	T::same( false, SEO_Suite\AI\Image_Agent::allowed( 7 ), 'SVG is not sent' );
};
$tests['image texts: cleaned and kept within limits'] = static function () {
	$t = SEO_Suite\AI\Image_Agent::texts( array( 'title' => 'Photo of a red chair.', 'alt' => 'An image of a red chair on grass.', 'caption' => str_repeat( 'word ', 80 ), 'description' => array( 'x' ) ) );
	T::same( 'A red chair', $t['title'], 'prefix and period removed' );
	T::same( 'A red chair on grass', $t['alt'], 'alt' );
	T::ok( mb_strlen( $t['caption'] ) <= 200, 'caption limit' );
	T::same( '', $t['description'], 'not text = empty' );
	T::same( array( 'img:title', 'img:alt', 'img:caption', 'img:description', 'alt' ), array( Learning::field( 'post:post_title', 'image' ), Learning::field( 'alt:7', 'image' ), Learning::field( 'post:post_excerpt', 'image' ), Learning::field( 'post:post_content', 'image' ), Learning::field( 'alt:7' ) ), 'learned apart from page texts' );
};
$tests['image texts: saved only for the accepted fields, never by automation'] = static function () {
	image_file( 7 );
	T::$meta[7]['_wp_attachment_image_alt'] = 'Old alt';
	$items = array( item( 'post:post_title', 'img7', 'Red chair' ), item( 'alt:7', 'Old alt', 'A red chair on grass' ), item( 'post:post_excerpt', '', 'Caption' ), item( 'alt:8', '', 'Wrong image' ) );
	$id    = Store::insert( 7, 'pending', 'manual', array( 'items' => $items ), '', 'image' );
	T::same( 'image', Queue::type( Store::get( $id ) ), 'kept as an image row' );
	$r = Applier::apply( $id, null, array(), false, true );
	T::same( 'seo_suite_forbidden', code( $r ), 'background apply refused' );
	T::same( 'Old alt', T::$meta[7]['_wp_attachment_image_alt'], 'nothing written' );
	Applier::apply( $id, array( 'alt:7', 'alt:8' ), array( 'alt:7' => 'Edited alt' ) );
	T::same( 'Edited alt', get_post_meta( 7, '_wp_attachment_image_alt' ), 'the edited text is saved' );
	T::same( array( 'pending', 'applied', 'pending', 'rejected' ), array( state( $id, 0 ), state( $id, 1 ), state( $id, 2 ), state( $id, 3 ) ), 'only the accepted fields; another image key is refused' );
	T::same( 'img7', get_post( 7 )->post_title, 'title untouched until accepted' );
	T::$posts[7]['post_title'] = 'Typed meanwhile';
	unset( $GLOBALS['post_cache'][7] );
	Applier::apply( $id, array( 'post:post_title' ) );
	T::same( array( 'stale', 'Typed meanwhile' ), array( state( $id, 0 ), get_post( 7 )->post_title ), 'a text changed meanwhile is not overwritten' );
	Applier::apply( $id, array( 'post:post_title' ), array(), true );
	T::same( 'Red chair', get_post( 7 )->post_title, 'accept anyway' );
	Applier::reject( $id, array( 'post:post_excerpt' ) );
	T::same( 'rejected', state( $id, 2 ), 'rejected one by one' );
	Applier::revert( $id );
	T::same( array( 'Typed meanwhile', 'Old alt' ), array( get_post( 7 )->post_title, get_post_meta( 7, '_wp_attachment_image_alt' ) ), 'take back' );
};
$tests['image texts: never applied by the queue, the safe-apply or a batch'] = static function () {
	$q = file_get_contents( SEO_SUITE_DIR . 'includes/ai/class-queue.php' );
	T::same( 1, substr_count( $q, "Applier::apply( \$id, \$keys, array(), false, true )" ), 'one automatic apply in the queue' );
	T::ok( false !== strpos( $q, "if ( 'review' !== \$mode && 'post' === \$type ) {" ), 'and only for pages' );
	$c = file_get_contents( SEO_SUITE_DIR . 'includes/rest/class-ai-controller.php' );
	T::ok( false !== strpos( $c, "if ( 'image' === Queue::type( \$row ) ) {\n\t\t\t\tcontinue;" ) || false !== strpos( $c, "if ( 'image' === Queue::type( \$row ) ) {\r\n\t\t\t\tcontinue;" ), 'safe apply skips images' );
	$s = file_get_contents( SEO_SUITE_DIR . 'includes/ai/class-store.php' );
	T::ok( false === strpos( $s, "'image'" ) || false !== strpos( $s, 'BATCHABLE' ), 'batch stays for pages' );
	$m = file_get_contents( SEO_SUITE_DIR . 'includes/ai/class-media.php' );
	T::same( 0, preg_match( '/Applier::apply|update_post_meta|wp_update_post/', $m ), 'the media screens never write texts themselves' );
};
$tests['image texts: inline copy is sent and not counted as text'] = static function () {
	$opts = array( 'json' => true, 'images' => array( array( 'id' => 7, 'data' => base64_encode( str_repeat( 'x', 3000 ) ), 'mime' => 'image/jpeg' ) ) );
	T::$http = array( claude( '{}' ) );
	( new Provider_Anthropic( 'k', 'claude-sonnet-5-5' ) )->complete( 's', 'u', $opts );
	$src = T::$requests[0]['body']['messages'][0]['content'][1]['source'];
	T::same( array( 'base64', 'image/jpeg' ), array( $src['type'], $src['media_type'] ), 'claude inline image' );
	T::same( '', trim( Budget::text( $src ) ), 'claude bytes not counted as words' );
	T::$http = array( array( 200, array( 'status' => 'completed', 'output' => array( array( 'type' => 'message', 'content' => array( array( 'type' => 'output_text', 'text' => '{}' ) ) ) ) ) ) );
	( new Provider_Openai( 'k', 'gpt-5-mini' ) )->complete( 's', 'u', $opts );
	$url = T::$requests[1]['body']['input'][0]['content'][1]['image_url'];
	T::same( 0, strpos( $url, 'data:image/jpeg;base64,' ), 'openai inline image' );
	T::same( '', trim( Budget::text( array( $url ) ) ), 'openai bytes not counted as words' );
};
$tests['image texts: switched off or no vision means no request'] = static function () {
	anthropic( array( 'f_media' => true ) );
	image_file( 7 );
	Gate::stop( true );
	T::same( 'seo_suite_ai_stopped', code( SEO_Suite\AI\Image_Agent::suggest( 7 ) ), 'off' );
	T::same( 'seo_suite_ai_stopped', code( SEO_Suite\AI\Image_Agent::enqueue_many( array( 7 ) ) ), 'bulk off' );
	Gate::stop( false );
	T::settings( array( 'provider' => 'anthropic', 'anthropic_model' => 'claude-sonnet-5-5' ) );
	T::same( 'seo_suite_ai_media_off', code( SEO_Suite\AI\Image_Agent::suggest( 7 ) ), 'feature off' );
	T::same( 0, count( T::$requests ), 'nothing sent' );
};

$tests['no request leaves the plugin around the gate'] = static function () {
	$ok   = array( 'class-provider.php', 'class-keyword-data.php' );
	$hits = array();
	$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( SEO_SUITE_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $f ) {
		$s = file_get_contents( $f );
		if ( preg_match( '/api\.(anthropic|openai|deepseek|mistral|x)\.(com|ai)|generativelanguage\.googleapis|openrouter\.ai\/api|api\.dataforseo/', $s ) && preg_match( '/wp_(safe_)?remote_(post|request)\(/', $s ) && ! in_array( $f->getFilename(), $ok, true ) ) {
			$hits[] = $f->getFilename();
		}
	}
	T::same( array(), $hits, 'files' );
};

foreach ( $tests as $name => $test ) {
	T::$name = $name;
	T::reset();
	try {
		$test();
		T::same( 0, count( T::$http ), 'unused HTTP responses' );
	} catch ( Throwable $e ) {
		T::$fail++;
		echo 'ERROR ' . $name . ': ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
	}
}
echo count( $tests ) . ' tests, ' . T::$pass . ' checks passed, ' . T::$fail . " failed\n";
exit( T::$fail ? 1 : 0 );
