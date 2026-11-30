<?php
/**
 * Default option values. Pure data (no translations) so it is safe to load at any time.
 *
 * @package SEO_Suite
 */

defined( 'ABSPATH' ) || exit;

return array(

	'content_types'      => array(),

	'taxonomies'         => array(),

	'site_features'      => array(
		'enable_seo_analysis'            => true,
		'enable_readability_analysis'    => true,
		'enable_inclusive_language'      => false,
		'enable_cornerstone_content'     => true,
		'enable_text_link_counter'       => true,
		'enable_link_suggestions'        => true,
		'enable_metabox_insights'        => true,
		'enable_xml_sitemap'             => true,
		'enable_opengraph'               => true,
		'enable_twitter_card'            => true,
		'enable_enhanced_slack_sharing'  => true,
		'enable_schema'                  => true,
		'enable_schema_aggregation'      => false,
		'enable_llms_txt'                => true,
		'enable_index_now'               => true,
		'enable_headless_rest_endpoints' => false,
		'enable_admin_bar_menu'          => true,
		'enable_task_list'               => true,
	),

	'site_basics'        => array(
		'site_name'           => '',
		'alternate_site_name' => '',
		'title_separator'     => '-',
		'force_rewrite_title' => false,
		'auto_meta_description' => true,
	),

	'site_representation' => array(
		'company_or_person'    => 'company',
		'company_name'         => '',
		'company_alternate_name' => '',
		'company_logo'         => '',
		'person_user_id'       => 0,
		'org_description'      => '',
		'org_email'            => '',
		'org_phone'            => '',
		'org_legal_name'       => '',
		'org_founding_date'    => '',
		'org_number_employees' => '',
		'org_vat_id'           => '',
		'org_tax_id'           => '',
		'org_iso'              => '',
		'org_duns'             => '',
		'org_leicode'          => '',
		'org_naics'            => '',
		'og_default_image'     => '',
		'twitter_card_type'    => 'summary_large_image',
		'twitter_site'         => '',
		'facebook_url'         => '',
		'instagram_url'        => '',
		'linkedin_url'         => '',
		'youtube_url'          => '',
		'pinterest_url'        => '',
		'wikipedia_url'        => '',
		'mastodon_url'         => '',
		'other_social_urls'    => '',
	),

	'site_connections'   => array(
		'google_verify'    => '',
		'bing_verify'      => '',
		'yandex_verify'    => '',
		'baidu_verify'     => '',
		'pinterest_verify' => '',
		'ahrefs_verify'    => '',
	),

	'homepage'           => array(
		'home_title'       => '%%sitename%% %%page%% %%sep%% %%sitedesc%%',
		'home_description' => '',
		'home_og_title'    => '',
		'home_og_description' => '',
		'home_og_image'    => '',
	),

	'media_pages'        => array(
		'disable_attachment' => true,
	),

	'author_archives'    => array(
		'disable_author'          => false,
		'noindex_author'          => false,
		'noindex_author_noposts'  => true,
		'title_author'            => '%%name%%, Author at %%sitename%% %%page%%',
		'description_author'      => '',
	),

	'date_archives'      => array(
		'disable_date'        => false,
		'noindex_archive'     => true,
		'title_archive'       => '%%date%% %%page%% %%sep%% %%sitename%%',
		'description_archive' => '',
	),

	'format_archives'    => array(
		'disable_post_format' => true,
	),

	'special_pages'      => array(
		'title_search' => 'You searched for %%searchphrase%% %%page%% %%sep%% %%sitename%%',
		'title_404'    => 'Page not found %%sep%% %%sitename%%',
	),

	'breadcrumbs'        => array(
		'enable'          => true,
		'separator'       => '»',
		'home_text'       => 'Home',
		'prefix'          => '',
		'archive_prefix'  => 'Archives for',
		'search_prefix'   => 'You searched for',
		'crumb_404'       => 'Error 404: Page not found',
		'bold_last'       => false,
		'display_blog_page' => true,
	),

	'rss'                => array(
		'rss_before' => '',
		'rss_after'  => 'The post %%POSTLINK%% appeared first on %%BLOGLINK%%.',
	),

	'crawl_optimization' => array(
		'remove_shortlinks'              => false,
		'remove_rest_api_links'          => false,
		'remove_rsd_wlw_links'           => false,
		'remove_oembed_links'            => false,
		'remove_generator'               => false,
		'remove_emoji_scripts'           => false,
		'remove_powered_by_header'       => false,
		'remove_pingback_header'         => false,
		'remove_feed_global'             => false,
		'remove_feed_global_comments'    => false,
		'remove_feed_post_comments'      => false,
		'remove_feed_authors'            => false,
		'remove_feed_categories'         => false,
		'remove_feed_tags'               => false,
		'remove_feed_custom_taxonomies'  => false,
		'remove_feed_post_types'         => false,
		'remove_feed_search'             => false,
		'remove_atom_rdf_feeds'          => false,
		'clean_campaign_tracking_urls'   => false,
		'clean_permalinks'               => false,
		'search_cleanup'                 => false,
		'search_cleanup_emoji'           => false,
		'search_cleanup_patterns'        => false,
		'search_character_limit'         => 50,
		'redirect_search_pretty_urls'    => false,
		'deny_search_crawling'           => false,
		'deny_wp_json_crawling'          => false,
		'deny_adsbot_crawling'           => false,
		'deny_ccbot_crawling'            => false,
		'deny_google_extended_crawling'  => false,
		'deny_gptbot_crawling'           => false,
	),

	'schema_framework'   => array(
		'default_page_type'    => 'WebPage',
		'default_article_type' => 'Article',
	),

	'llms_txt'           => array(
		'selection_mode'        => 'auto',
		'static_file'           => false,
		'about_us_page'         => 0,
		'contact_page'          => 0,
		'terms_page'            => 0,
		'privacy_policy_page'   => 0,
		'shop_page'             => 0,
		'other_included_pages'  => '',
	),

	'sitemaps'           => array(
		'max_entries'     => 1000,
		'include_images'  => true,
		'include_authors' => false,
		'exclude_post_ids' => '',
		'exclude_term_ids' => '',
	),

	'redirects'          => array(
		'auto_slug_redirect' => true,
		'log_404'            => true,
		'log_retention_days' => 30,
		'default_type'       => '301',
	),

	'integrations'       => array(
		'elementor' => true,
		'woocommerce' => true,
		'wpml'     => true,
		'acf'      => true,
	),

	'tools'              => array(
		'delete_data_on_uninstall' => false,
		'wizard_completed'         => false,
	),
);
