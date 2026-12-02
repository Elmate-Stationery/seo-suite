<?php
/**
 * AI Agent settings. Stored in their own option so exports never include them.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Options;
use SEO_Suite\Settings_Schema;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const KEY = 'seo_suite_ai';

	/** What runs by itself and may send paid requests, with its "off" value. Needs a budget a person has entered. */
	const AUTOMATIC = array(
		'enabled'           => false,
		'visibility_weekly' => false,
		'report_ai'         => false,
		'analyse_per_day'   => 0,
	);

	/** Amounts in US dollars. */
	const MONEY = array( 'daily_budget', 'monthly_budget', 'task_budget', 'search_price', 'kd_reserve' );

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		return array(
			'enabled'          => false,
			'provider'         => 'anthropic',
			'anthropic_model'  => 'claude-sonnet-5-5',
			'openai_model'     => 'gpt-5-mini',
			'gemini_model'     => 'gemini-2.5-flash',
			'deepseek_model'   => 'deepseek-chat',
			'mistral_model'    => 'mistral-large-latest',
			'xai_model'        => 'grok-4',
			'openrouter_model' => 'openai/gpt-4o-mini',
			'gsc_site'         => '',
			'enable_mcp'       => false,
			'language'         => '',
			'business'         => '',
			'audience'         => '',
			'tone'             => '',
			'avoid_words'      => '',
			'post_types'       => array( 'post', 'page', 'product' ),
			'f_seo_title'      => true,
			'f_metadesc'       => true,
			'f_focuskw'        => true,
			'f_social'         => false,
			'f_image_alt'      => true,
			'f_page_title'     => false,
			'f_excerpt'        => false,
			'f_product_desc'   => false,
			'f_media'          => false,
			'image_send'       => 'copy',
			'overwrite'        => 'improve',
			'append_site_name' => true,
			'mode'             => 'review',
			'auto_on_publish'  => false,
			'auto_scan'        => false,
			'batch_size'       => 1,
			'daily_limit'      => 20,
			'max_tasks'        => 1,
			'use_vision'       => false,
			'use_web_search'   => false,
			'web_uncapped'     => false,
			'use_autocomplete' => true,
			'max_content_chars' => 6000,
			'skip_noindex'     => true,
			'inspect_limit'    => 200,
			'alert_email'      => '',
			'alert_digest'     => 'weekly',
			'daily_budget'     => '1',
			'monthly_budget'   => '10',
			'task_budget'      => '0.25',
			'search_price'     => '',
			'kd_reserve'       => '0.10',
			'budget_set'       => false,
			'ai_prices'        => '',
			'check_external'   => false,
			'analyse_per_day'  => 0,
			'report_weekly'    => true,
			'report_monthly'   => true,
			'report_ai'        => false,
			'kd_location'      => '',
			'kd_language'      => '',
			'words_post'       => 300,
			'words_page'       => 150,
			'words_product'    => 80,
			'words_term'       => 50,
			'content_per_day'  => 5,
			'fallback_provider' => '',
			'model_simple'     => '',
			'batch_api'        => false,
			'learn'            => true,
			'track_links'      => false,
			'ga4_property'     => '',
			'visibility_weekly' => false,
		);
	}

	/** Provider catalogue. */
	public static function providers() {
		return array(
			'anthropic'  => array( 'label' => 'Anthropic (Claude)', 'key_label' => 'Claude (Anthropic) API key', 'base' => '', 'hint' => 'claude-sonnet-5-5 (best quality) or claude-haiku-5-5 (cheapest, good for bulk).', 'web' => true, 'vision' => true ),
			'openai'     => array( 'label' => 'OpenAI (ChatGPT)', 'key_label' => 'OpenAI API key', 'base' => '', 'hint' => 'A model ID from your OpenAI account, for example gpt-5-mini.', 'web' => true, 'vision' => true ),
			'gemini'     => array( 'label' => 'Google (Gemini)', 'key_label' => 'Google AI Studio (Gemini) API key', 'base' => '', 'hint' => 'gemini-2.5-flash (fast, cheap) or gemini-2.5-pro (best quality). Key from aistudio.google.com.', 'web' => true, 'vision' => false ),
			'deepseek'   => array( 'label' => 'DeepSeek', 'key_label' => 'DeepSeek API key', 'base' => 'https://api.deepseek.com', 'hint' => 'For example deepseek-chat. Very low cost. No web search.', 'web' => false, 'vision' => false ),
			'mistral'    => array( 'label' => 'Mistral', 'key_label' => 'Mistral API key', 'base' => 'https://api.mistral.ai/v1', 'hint' => 'For example mistral-large-latest. No web search.', 'web' => false, 'vision' => false ),
			'xai'        => array( 'label' => 'xAI (Grok)', 'key_label' => 'xAI API key', 'base' => 'https://api.x.ai/v1', 'hint' => 'A Grok model ID from your xAI console. No web search here.', 'web' => false, 'vision' => false ),
			'openrouter' => array( 'label' => 'OpenRouter (hundreds of models)', 'key_label' => 'OpenRouter API key', 'base' => 'https://openrouter.ai/api/v1', 'hint' => 'Any model ID from openrouter.ai/models, for example meta-llama/llama-3.3-70b-instruct. No web search here.', 'web' => false, 'vision' => false ),
		);
	}

	private static function f( $group, $key, $type, $label, $help = '', array $extra = array() ) {
		return array_merge(
			array(
				'group' => $group,
				'key'   => $key,
				'type'  => $type,
				'label' => $label,
				'help'  => $help,
			),
			$extra
		);
	}

	/** Field list used for rendering the form and for sanitizing. Call after "init". */
	public static function fields() {
		$providers        = self::providers();
		$provider_options = array();
		foreach ( $providers as $pid => $pm ) {
			$provider_options[ $pid ] = $pm['label'];
		}
		return array(
			self::f( 'connection', 'provider', 'select', __( 'AI provider', 'seo-suite' ), __( 'Which service writes the SEO text. Only the settings for the provider you pick are shown.', 'seo-suite' ), array( 'options' => $provider_options ) ),
			self::f( 'automation', 'fallback_provider', 'select', __( 'Second provider', 'seo-suite' ), __( 'Asked once when the first one is down, out of credit or refuses the key. It needs its own saved key. Page text is then sent to that service too.', 'seo-suite' ), array( 'options' => array_merge( array( '' => __( 'None', 'seo-suite' ) ), $provider_options ) ) ),
			self::f( 'automation', 'model_simple', 'text', __( 'Cheaper model for simple fields', 'seo-suite' ), __( 'A model of the selected provider for requests that only ask for alt text, social text or an excerpt, for example claude-haiku-5-5. Empty = the normal model.', 'seo-suite' ) ),
			self::f( 'automation', 'batch_api', 'toggle', __( 'Send background pages as a batch (Claude only)', 'seo-suite' ), __( 'Half the price. Pages found by the site scan or sent together are answered within 24 hours instead of at once. Needs the background agent.', 'seo-suite' ) ),
			self::f( 'models', 'anthropic_model', 'text', __( 'Model', 'seo-suite' ), $providers['anthropic']['hint'] ),
			self::f( 'models', 'openai_model', 'text', __( 'Model', 'seo-suite' ), $providers['openai']['hint'] ),
			self::f( 'models', 'gemini_model', 'text', __( 'Model', 'seo-suite' ), $providers['gemini']['hint'] ),
			self::f( 'models', 'deepseek_model', 'text', __( 'Model', 'seo-suite' ), $providers['deepseek']['hint'] ),
			self::f( 'models', 'mistral_model', 'text', __( 'Model', 'seo-suite' ), $providers['mistral']['hint'] ),
			self::f( 'models', 'xai_model', 'text', __( 'Model', 'seo-suite' ), $providers['xai']['hint'] ),
			self::f( 'models', 'openrouter_model', 'text', __( 'Model', 'seo-suite' ), $providers['openrouter']['hint'] ),

			self::f( 'automation', 'enabled', 'toggle', __( 'Run the agent automatically in the background', 'seo-suite' ), __( 'Uses WP-Cron to work through the queue every few minutes. Off = only manual runs. Needs a daily or monthly budget below.', 'seo-suite' ) ),
			self::f( 'automation', 'mode', 'select', __( 'What happens with the AI results', 'seo-suite' ), __( 'Review: you approve everything. Auto: SEO titles, descriptions, keyphrases and image alt text are applied by themselves when the field is empty or was written by the agent. Text written by a person, social texts, page titles, excerpts, product descriptions and FAQs always wait for your approval. You can always revert.', 'seo-suite' ), array( 'options' => array( 'review' => __( 'Review first (recommended)', 'seo-suite' ), 'auto_meta' => __( 'Auto-apply SEO fields, review everything else', 'seo-suite' ) ) ) ),
			self::f( 'automation', 'auto_on_publish', 'toggle', __( 'Queue new content when it is published', 'seo-suite' ) ),
			self::f( 'automation', 'auto_scan', 'toggle', __( 'Scan the whole site regularly for weak SEO', 'seo-suite' ), __( 'Finds existing content that needs work and adds it to the queue (a full pass at most once a week).', 'seo-suite' ) ),
			self::f( 'automation', 'batch_size', 'number', __( 'Pages per background run', 'seo-suite' ), '', array( 'min' => 1, 'max' => 10 ) ),
			self::f( 'automation', 'max_tasks', 'number', __( 'AI tasks at the same time', 'seo-suite' ), __( 'For the whole site: background work, buttons, drafts and chat together. 1 is recommended.', 'seo-suite' ), array( 'min' => 1, 'max' => Gate::MAX ) ),
			self::f( 'automation', 'daily_limit', 'number', __( 'AI requests per day', 'seo-suite' ), __( 'Every attempt counts, also repeated ones. Background work stops at 80%. Days start at 00:00 UTC.', 'seo-suite' ), array( 'min' => 1, 'max' => 5000 ) ),

			self::f( 'automation', 'daily_budget', 'text', __( 'Budget per day in US dollars', 'seo-suite' ), __( 'The most a request may cost is reserved before it is sent. What does not fit is not sent. Empty = no daily budget. With any budget, models need a known price.', 'seo-suite' ) ),
			self::f( 'automation', 'monthly_budget', 'text', __( 'Budget per month in US dollars', 'seo-suite' ), __( 'Counts AI requests, web search fees and keyword figures. You are warned at 80%. Empty = no monthly budget.', 'seo-suite' ) ),
			self::f( 'automation', 'task_budget', 'text', __( 'Limit per task in US dollars', 'seo-suite' ), __( 'One page, one draft or one question. The highest possible cost counts, which is usually more than the real cost. Empty = no limit per task.', 'seo-suite' ) ),
			self::f( 'automation', 'search_price', 'text', __( 'Web search fee in US dollars per 1,000 searches', 'seo-suite' ), __( 'Only needed for other providers than Claude, whose fee is known.', 'seo-suite' ) ),
			self::f( 'automation', 'ai_prices', 'textarea', __( 'Model prices', 'seo-suite' ), __( 'Only needed for models the plugin does not know. One per line: model input output, in dollars per million tokens, for example: gpt-5-mini 0.25/2', 'seo-suite' ) ),

			self::f( 'scope', 'overwrite', 'select', __( 'Existing SEO text', 'seo-suite' ), '', array( 'options' => array( 'empty_only' => __( 'Only fill empty fields', 'seo-suite' ), 'improve' => __( 'Fill empty fields and fix ones that are too short / too long', 'seo-suite' ), 'always' => __( 'Rewrite everything', 'seo-suite' ) ) ) ),
			self::f( 'scope', 'f_seo_title', 'toggle', __( 'SEO title', 'seo-suite' ) ),
			self::f( 'scope', 'f_metadesc', 'toggle', __( 'Meta description', 'seo-suite' ) ),
			self::f( 'scope', 'f_focuskw', 'toggle', __( 'Focus keyphrase', 'seo-suite' ) ),
			self::f( 'scope', 'f_social', 'toggle', __( 'Social title and description (Open Graph)', 'seo-suite' ) ),
			self::f( 'scope', 'f_image_alt', 'toggle', __( 'Image alt text (featured, gallery and in-content images)', 'seo-suite' ) ),
			self::f( 'scope', 'f_page_title', 'toggle', __( 'Page / product title (H1)', 'seo-suite' ), __( 'Changes what visitors see. Keep this on review.', 'seo-suite' ) ),
			self::f( 'scope', 'f_excerpt', 'toggle', __( 'Excerpt / product short description', 'seo-suite' ) ),
			self::f( 'scope', 'f_media', 'toggle', __( 'AI image texts (Media Library)', 'seo-suite' ), __( 'The AI looks at an image in the Media Library and suggests its title, alt text, caption and description. Nothing is saved until you accept it on the image. Needs a provider that can see images (Claude or OpenAI).', 'seo-suite' ) ),
			self::f( 'scope', 'image_send', 'select', __( 'How images are sent for image texts', 'seo-suite' ), __( 'A resized copy (at most 1024 pixels wide) is read from this site and sent with the request; it works on sites that are not public and costs fewer tokens. A link lets the provider download the image itself, so the site must be publicly reachable.', 'seo-suite' ), array( 'options' => array( 'copy' => __( 'Send a resized copy (recommended)', 'seo-suite' ), 'url' => __( 'Send a link to the image', 'seo-suite' ) ) ) ),
			self::f( 'scope', 'f_product_desc', 'toggle', __( 'Product description (WooCommerce, classic editor content only)', 'seo-suite' ), __( 'Block-editor, page-builder and shortcode content is never rewritten.', 'seo-suite' ) ),

			self::f( 'voice', 'language', 'text', __( 'Output language', 'seo-suite' ), __( 'Leave empty to write in the language of each page. Or type one, for example Bengali or English.', 'seo-suite' ) ),
			self::f( 'voice', 'business', 'textarea', __( 'About the business', 'seo-suite' ), __( 'One or two sentences. Helps the AI use the right vocabulary.', 'seo-suite' ) ),
			self::f( 'voice', 'audience', 'text', __( 'Target audience', 'seo-suite' ) ),
			self::f( 'voice', 'tone', 'text', __( 'Brand voice', 'seo-suite' ), __( 'For example: friendly, professional, concise.', 'seo-suite' ) ),
			self::f( 'voice', 'avoid_words', 'text', __( 'Words to avoid', 'seo-suite' ), __( 'Comma-separated.', 'seo-suite' ) ),

			self::f( 'voice', 'learn', 'toggle', __( 'Learn from reviews', 'seo-suite' ), __( 'Shows the AI your latest corrections and reasons for rejecting as examples of style.', 'seo-suite' ) ),
			self::f( 'advanced', 'append_site_name', 'toggle', __( 'Add the site name to SEO titles when it fits', 'seo-suite' ) ),
			self::f( 'advanced', 'skip_noindex', 'toggle', __( 'Skip content that is set to noindex', 'seo-suite' ) ),
			self::f( 'advanced', 'use_vision', 'toggle', __( 'Let the AI look at the images for alt text', 'seo-suite' ), __( 'Sends image URLs to the provider. Needs a publicly reachable site and uses more tokens.', 'seo-suite' ) ),
			self::f( 'advanced', 'use_web_search', 'toggle', __( 'Allow web search in keyword research and competitor discovery', 'seo-suite' ), __( 'Uses the provider\'s built-in web search tool. Each search costs a fee and makes the request longer.', 'seo-suite' ) ),
			self::f( 'advanced', 'web_uncapped', 'toggle', __( 'Allow web search with Gemini', 'seo-suite' ), __( 'Gemini can\'t be told a maximum number of searches. Ten are reserved per request, but more are possible.', 'seo-suite' ) ),
			self::f( 'advanced', 'use_autocomplete', 'toggle', __( 'Use Google autocomplete suggestions in keyword research', 'seo-suite' ), __( 'Calls Google\'s public suggestion endpoint from your server.', 'seo-suite' ) ),
			self::f( 'advanced', 'max_content_chars', 'number', __( 'Maximum page text sent to the AI (characters)', 'seo-suite' ), '', array( 'min' => 1000, 'max' => 20000 ) ),

			self::f( 'content', 'words_post', 'number', __( 'A post is short below this number of words', 'seo-suite' ), __( 'Only used to sort the list. Length alone does not make a page good.', 'seo-suite' ), array( 'min' => 20, 'max' => 3000 ) ),
			self::f( 'content', 'words_page', 'number', __( 'A page is short below', 'seo-suite' ), '', array( 'min' => 20, 'max' => 3000 ) ),
			self::f( 'content', 'words_product', 'number', __( 'A product description is short below', 'seo-suite' ), '', array( 'min' => 20, 'max' => 3000 ) ),
			self::f( 'content', 'words_term', 'number', __( 'A category description is short below', 'seo-suite' ), '', array( 'min' => 10, 'max' => 3000 ) ),
			self::f( 'content', 'content_per_day', 'number', __( 'Pages that may receive new text per day', 'seo-suite' ), __( 'Publishing many AI-assisted texts at once can hurt a site. 0 = no limit.', 'seo-suite' ), array( 'min' => 0, 'max' => 100 ) ),

			self::f( 'insights', 'gsc_site', 'text', __( 'Search Console property', 'seo-suite' ), __( 'Exactly as shown in Search Console, for example sc-domain:example.com or https://www.example.com/. Add the service account e-mail below as a user with "Full" permission on that property (Restricted is enough for search figures, but not for index checks).', 'seo-suite' ) ),
			self::f( 'insights', 'inspect_limit', 'number', __( 'Index checks per day', 'seo-suite' ), __( 'Asks Google what it stores about your pages. Google allows 2,000 a day per property. 0 = off.', 'seo-suite' ), array( 'min' => 0, 'max' => 1000 ) ),
			self::f( 'content', 'check_external', 'toggle', __( 'Check links to other websites', 'seo-suite' ), __( 'Asks a few linked websites per hour whether the page still exists. Off = only your own links are checked.', 'seo-suite' ) ),
			self::f( 'insights', 'alert_email', 'text', __( 'E-mail address for alerts', 'seo-suite' ), __( 'Leave empty for no e-mails. Separate several addresses with commas.', 'seo-suite' ) ),
			self::f( 'insights', 'alert_digest', 'select', __( 'Alert summary', 'seo-suite' ), '', array( 'options' => array( 'off' => __( 'Only urgent alerts', 'seo-suite' ), 'daily' => __( 'Daily', 'seo-suite' ), 'weekly' => __( 'Weekly', 'seo-suite' ) ) ) ),
			self::f( 'insights', 'report_weekly', 'toggle', __( 'Weekly results report', 'seo-suite' ), __( 'Made from stored figures, without AI. Also sent by e-mail when an address is entered above.', 'seo-suite' ) ),
			self::f( 'insights', 'report_monthly', 'toggle', __( 'Monthly strategy report', 'seo-suite' ) ),
			self::f( 'insights', 'report_ai', 'toggle', __( 'Let the AI write a summary of the monthly report', 'seo-suite' ), __( 'One request a month. It may only use the figures of the report.', 'seo-suite' ) ),
			self::f( 'insights', 'analyse_per_day', 'number', __( 'Competitor changes explained by AI per day', 'seo-suite' ), __( 'Only changes rated high or critical, each once, and only the changed text is sent. 0 = only when you press the button.', 'seo-suite' ), array( 'min' => 0, 'max' => 50 ) ),
			self::f( 'insights', 'track_links', 'toggle', __( 'Count clicks on links', 'seo-suite' ), __( 'A small script counts clicks on links in your pages, per day and link. No cookies and nothing about the visitor is stored. Editors and browsers that ask not to be tracked are not counted.', 'seo-suite' ) ),
			self::f( 'insights', 'ga4_property', 'text', __( 'Google Analytics property ID', 'seo-suite' ), __( 'Optional. Digits only, for example 123456789. Add the service account below as a Viewer of that property.', 'seo-suite' ) ),
			self::f( 'insights', 'visibility_weekly', 'toggle', __( 'Check AI search every week', 'seo-suite' ), __( 'Asks your AI provider up to 10 of your questions with web search and notes whether your site was cited. Costs requests and search fees.', 'seo-suite' ) ),
			self::f( 'insights', 'kd_location', 'text', __( 'Keyword service: location code', 'seo-suite' ), __( 'For DataForSEO, for example 2840 (United States) or 2050 (Bangladesh).', 'seo-suite' ) ),
			self::f( 'insights', 'kd_language', 'text', __( 'Keyword service: language code', 'seo-suite' ), __( 'For example en or bn.', 'seo-suite' ) ),
			self::f( 'insights', 'kd_reserve', 'text', __( 'Keyword service: amount to reserve per request', 'seo-suite' ), __( 'In US dollars. Replaced by the real cost that the service reports.', 'seo-suite' ) ),
			self::f( 'insights', 'enable_mcp', 'toggle', __( 'Enable the agent (MCP) endpoint', 'seo-suite' ), __( 'Lets an external AI agent read SEO data and propose changes. Proposals always wait in your review queue. Requires a user with SEO Suite manager rights and a WordPress Application Password.', 'seo-suite' ) ),
		);
	}

	public static function field( $key ) {
		foreach ( self::fields() as $f ) {
			if ( $f['key'] === $key ) {
				return $f;
			}
		}
		return array( 'key' => $key, 'type' => 'text', 'label' => $key, 'help' => '' );
	}

	public static function groups() {
		return array(
			'connection' => array( __( 'Connection', 'seo-suite' ), __( 'Choose an AI provider. Keys are stored encrypted and are never included in settings exports.', 'seo-suite' ) ),
			'automation' => array( __( 'Automation', 'seo-suite' ), '' ),
			'scope'      => array( __( 'What the agent may change', 'seo-suite' ), '' ),
			'voice'      => array( __( 'Brand and language', 'seo-suite' ), '' ),
			'content'    => array( __( 'Content', 'seo-suite' ), __( 'Finding pages with little or no text, and writing drafts for them.', 'seo-suite' ) ),
			'advanced'   => array( __( 'Advanced', 'seo-suite' ), '' ),
			'insights'   => array( __( 'Search Console and external agents', 'seo-suite' ), __( 'Optional. Unlocks opportunity finder, content decay, cannibalization and title tests (Search Console) and the MCP endpoint for external agents.', 'seo-suite' ) ),
		);
	}

	/** For the form: what runs by itself shows as off, and the budget as empty, until a person enters one. */
	public static function form() {
		$s = self::all();
		if ( ! self::budget_confirmed() ) {
			$s = array_merge( $s, self::AUTOMATIC, array( 'daily_budget' => '', 'monthly_budget' => '' ) );
		}
		return $s;
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::KEY, array() );
			$saved       = is_array( $saved ) ? $saved : array();
			self::$cache = array_merge( self::defaults(), array_intersect_key( $saved, self::defaults() ) );
			if ( ! isset( $saved['budget_set'] ) ) { // Saved before 1.2: an amount in there was entered by a person.
				self::$cache['budget_set'] = isset( $saved['monthly_budget'] ) && (float) $saved['monthly_budget'] > 0;
			}
		}
		return self::$cache;
	}

	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	public static function model( $provider = '' ) {
		$provider = '' !== $provider ? $provider : (string) self::get( 'provider' );
		$key      = $provider . '_model';
		$defaults = self::defaults();
		$key      = isset( $defaults[ $key ] ) ? $key : 'anthropic_model';
		$model    = (string) self::get( $key );
		return '' !== $model ? $model : (string) $defaults[ $key ];
	}

	public static function is_configured() {
		return Secrets::has( (string) self::get( 'provider' ) );
	}

	/** Whether the selected provider has a capability (web, vision). */
	public static function supports( $cap ) {
		$all = self::providers();
		$id  = (string) self::get( 'provider' );
		if ( 'web' === $cap && 'gemini' === $id && ! self::get( 'web_uncapped' ) ) {
			return false;
		}
		return ! empty( $all[ $id ][ $cap ] );
	}

	/** Has a person entered a daily or monthly budget? The preset amounts alone do not count. */
	public static function budget_confirmed() {
		return self::has_budget( self::all() );
	}

	private static function has_budget( array $s ) {
		return ! empty( $s['budget_set'] ) && ( (float) $s['daily_budget'] > 0 || (float) $s['monthly_budget'] > 0 );
	}

	/** The value of something that runs by itself, or its "off" value while no budget is set. */
	public static function automatic( $key = 'enabled' ) {
		return self::budget_confirmed() ? self::get( $key ) : self::AUTOMATIC[ $key ];
	}

	/** Would these settings switch automation on without a budget? */
	public static function lacks_budget( array $input ) {
		$next = self::merged( $input );
		if ( self::has_budget( $next ) ) {
			return false;
		}
		foreach ( self::AUTOMATIC as $key => $off ) {
			if ( isset( $input[ $key ] ) && $next[ $key ] ) {
				return true;
			}
		}
		return false;
	}

	/** Post types the agent may touch (intersection with public post types). */
	public static function post_types() {
		return array_values( array_intersect( (array) self::get( 'post_types', array() ), Options::post_types() ) );
	}

	/** The settings after this input, not saved. */
	private static function merged( array $input ) {
		$current  = self::all();
		$defaults = self::defaults();
		foreach ( self::fields() as $field ) {
			$key = $field['key'];
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = Settings_Schema::sanitize_by_field( $field, $input[ $key ], $defaults[ $key ] );
			if ( '_model' === substr( $key, -6 ) ) {
				$value = preg_replace( '/[^A-Za-z0-9._:\/-]/', '', (string) $value );
				$value = '' === $value ? $defaults[ $key ] : $value;
			}
			if ( 'model_simple' === $key ) {
				$value = preg_replace( '/[^A-Za-z0-9._:\/-]/', '', (string) $value );
			}
			if ( 'ga4_property' === $key ) {
				$value = preg_replace( '/\D/', '', (string) $value );
			}
			if ( in_array( $key, self::MONEY, true ) ) {
				$value = str_replace( ',', '.', trim( (string) $value ) );
				$value = is_numeric( $value ) && (float) $value > 0 ? (string) round( (float) $value, 4 ) : '';
				$value = '' === $value && 'kd_reserve' === $key ? $defaults[ $key ] : $value;
				if ( '' === $value && empty( $current['budget_set'] ) && in_array( $key, array( 'daily_budget', 'monthly_budget' ), true ) ) {
					continue; // The form shows these empty until a person enters an amount; the preset stays.
				}
			}
			$current[ $key ] = $value;
		}
		if ( ! isset( self::providers()[ $current['provider'] ] ) ) {
			$current['provider'] = 'anthropic';
		}
		if ( array_key_exists( 'post_types', $input ) ) {
			$types = array();
			foreach ( (array) $input['post_types'] as $slug => $on ) {
				if ( is_int( $slug ) && is_string( $on ) ) {
					$types[] = sanitize_key( $on );
				} elseif ( true === $on || '1' === $on || 1 === $on || 'true' === $on ) {
					$types[] = sanitize_key( $slug );
				}
			}
			$current['post_types'] = array_values( array_intersect( array_unique( $types ), Options::post_types() ) );
		}
		foreach ( array( 'daily_budget', 'monthly_budget' ) as $key ) {
			if ( isset( $input[ $key ] ) && (float) str_replace( ',', '.', trim( (string) $input[ $key ] ) ) > 0 ) {
				$current['budget_set'] = true;
			}
		}
		if ( (float) $current['daily_budget'] <= 0 && (float) $current['monthly_budget'] <= 0 ) {
			$current['budget_set'] = false;
		}
		return $current;
	}

	public static function update( array $input ) {
		$current = self::merged( $input );
		if ( ! self::has_budget( $current ) ) {
			$current = array_merge( $current, self::AUTOMATIC );
		}
		$before = self::all();
		update_option( self::KEY, $current, false );
		self::$cache = null;
		do_action( 'seo_suite_ai_settings_updated', $current, $before );
		return self::all();
	}
}
