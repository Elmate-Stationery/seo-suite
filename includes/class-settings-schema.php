<?php
/**
 * Settings UI schema: sections, field types, labels and sanitization.
 * Defaults live in config/defaults.php. Call only after "init" (labels are translated).
 *
 * @package SEO_Suite
 */

namespace SEO_Suite;

defined( 'ABSPATH' ) || exit;

final class Settings_Schema {

	/** @var array|null */
	private static $cache = null;

	/** Field builder. */
	private static function f( $key, $type, $label, $help = '', array $extra = array() ) {
		return array_merge(
			array(
				'key'   => $key,
				'type'  => $type,
				'label' => $label,
				'help'  => $help,
			),
			$extra
		);
	}

	public static function sections() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$f = array( __CLASS__, 'f' );

		$separators = array();
		foreach ( array( '-', '–', '—', ':', '·', '•', '*', '|', '~', '«', '»', '<', '>' ) as $s ) {
			$separators[ $s ] = $s;
		}

		$schema_page    = self::page_types();
		$schema_article = self::article_types();

		$toggles = array(
			'enable_seo_analysis'            => array( __( 'SEO analysis', 'seo-suite' ), __( 'Real-time keyphrase and on-page checks with a red/orange/green score.', 'seo-suite' ) ),
			'enable_readability_analysis'    => array( __( 'Readability analysis', 'seo-suite' ), __( 'Checks sentence length, passive voice, transition words and paragraph size.', 'seo-suite' ) ),
			'enable_inclusive_language'      => array( __( 'Inclusive language analysis', 'seo-suite' ), __( 'Flags wording that may exclude or offend parts of your audience.', 'seo-suite' ) ),
			'enable_cornerstone_content'     => array( __( 'Cornerstone content', 'seo-suite' ), __( 'Mark your most important pages and filter them in lists.', 'seo-suite' ) ),
			'enable_text_link_counter'       => array( __( 'Text link counter', 'seo-suite' ), __( 'Counts internal links in and out of every post.', 'seo-suite' ) ),
			'enable_link_suggestions'        => array( __( 'Internal link suggestions', 'seo-suite' ), __( 'Suggests related posts to link to while writing.', 'seo-suite' ) ),
			'enable_metabox_insights'        => array( __( 'Insights', 'seo-suite' ), __( 'Shows prominent words and reading time in the editor.', 'seo-suite' ) ),
			'enable_xml_sitemap'             => array( __( 'XML sitemaps', 'seo-suite' ), __( 'Generates sitemaps for search engines.', 'seo-suite' ) ),
			'enable_opengraph'               => array( __( 'Open Graph data', 'seo-suite' ), __( 'Adds Facebook and other social sharing meta tags.', 'seo-suite' ) ),
			'enable_twitter_card'            => array( __( 'X / Twitter card data', 'seo-suite' ), __( 'Adds card meta tags for X (Twitter).', 'seo-suite' ) ),
			'enable_enhanced_slack_sharing'  => array( __( 'Slack sharing', 'seo-suite' ), __( 'Shows author and reading time when a link is shared in Slack.', 'seo-suite' ) ),
			'enable_schema'                  => array( __( 'Schema.org structured data', 'seo-suite' ), __( 'Outputs a connected JSON-LD graph for every page.', 'seo-suite' ) ),
			'enable_schema_aggregation'      => array( __( 'Schema aggregation endpoint', 'seo-suite' ), __( 'Publishes your combined schema map for AI agents.', 'seo-suite' ) ),
			'enable_llms_txt'                => array( __( 'llms.txt', 'seo-suite' ), __( 'Publishes a file that guides large language models through your site.', 'seo-suite' ) ),
			'enable_index_now'               => array( __( 'IndexNow', 'seo-suite' ), __( 'Pings supporting search engines when content changes.', 'seo-suite' ) ),
			'enable_headless_rest_endpoints' => array( __( 'REST API: head endpoint', 'seo-suite' ), __( 'Exposes SEO head data through the REST API for headless sites.', 'seo-suite' ) ),
			'enable_admin_bar_menu'          => array( __( 'Admin bar menu', 'seo-suite' ), __( 'Adds an SEO menu to the toolbar.', 'seo-suite' ) ),
			'enable_task_list'               => array( __( 'Task list', 'seo-suite' ), __( 'Shows recommended next steps on the dashboard.', 'seo-suite' ) ),
		);
		$feature_fields = array();
		foreach ( $toggles as $key => $meta ) {
			$feature_fields[] = $f( $key, 'toggle', $meta[0], $meta[1] );
		}

		$crawl_toggles = array(
			'remove_shortlinks'             => __( 'Remove shortlinks', 'seo-suite' ),
			'remove_rest_api_links'         => __( 'Remove REST API links from head', 'seo-suite' ),
			'remove_rsd_wlw_links'          => __( 'Remove RSD / WLW links', 'seo-suite' ),
			'remove_oembed_links'           => __( 'Remove oEmbed links', 'seo-suite' ),
			'remove_generator'              => __( 'Remove WordPress generator tag', 'seo-suite' ),
			'remove_emoji_scripts'          => __( 'Remove emoji scripts', 'seo-suite' ),
			'remove_powered_by_header'      => __( 'Remove X-Powered-By header', 'seo-suite' ),
			'remove_pingback_header'        => __( 'Remove pingback HTTP header', 'seo-suite' ),
			'remove_feed_global'            => __( 'Disable global post feed', 'seo-suite' ),
			'remove_feed_global_comments'   => __( 'Disable global comment feed', 'seo-suite' ),
			'remove_feed_post_comments'     => __( 'Disable per-post comment feeds', 'seo-suite' ),
			'remove_feed_authors'           => __( 'Disable author feeds', 'seo-suite' ),
			'remove_feed_categories'        => __( 'Disable category feeds', 'seo-suite' ),
			'remove_feed_tags'              => __( 'Disable tag feeds', 'seo-suite' ),
			'remove_feed_custom_taxonomies' => __( 'Disable custom taxonomy feeds', 'seo-suite' ),
			'remove_feed_post_types'        => __( 'Disable post type feeds', 'seo-suite' ),
			'remove_feed_search'            => __( 'Disable search result feeds', 'seo-suite' ),
			'remove_atom_rdf_feeds'         => __( 'Disable Atom / RDF feeds', 'seo-suite' ),
			'clean_campaign_tracking_urls'  => __( 'Redirect utm_* tracking URLs to clean URLs', 'seo-suite' ),
			'clean_permalinks'              => __( 'Remove unregistered URL parameters', 'seo-suite' ),
			'search_cleanup'                => __( 'Filter internal search queries', 'seo-suite' ),
			'search_cleanup_emoji'          => __( 'Filter search queries containing emoji', 'seo-suite' ),
			'search_cleanup_patterns'       => __( 'Filter search queries matching spam patterns', 'seo-suite' ),
			'redirect_search_pretty_urls'   => __( 'Redirect pretty search URLs (/search/term) to ?s=', 'seo-suite' ),
			'deny_search_crawling'          => __( 'Block internal search pages in robots.txt', 'seo-suite' ),
			'deny_wp_json_crawling'         => __( 'Block /wp-json/ in robots.txt', 'seo-suite' ),
			'deny_adsbot_crawling'          => __( 'Block Google AdsBot', 'seo-suite' ),
			'deny_ccbot_crawling'           => __( 'Block CCBot', 'seo-suite' ),
			'deny_google_extended_crawling' => __( 'Block Google-Extended (AI training)', 'seo-suite' ),
			'deny_gptbot_crawling'          => __( 'Block GPTBot (AI training)', 'seo-suite' ),
		);
		$crawl_fields = array();
		foreach ( $crawl_toggles as $key => $label ) {
			$crawl_fields[] = $f( $key, 'toggle', $label );
		}
		$crawl_fields[] = $f( 'search_character_limit', 'number', __( 'Maximum search query length', 'seo-suite' ), __( 'Longer search queries are cut or redirected.', 'seo-suite' ), array( 'min' => 10, 'max' => 500 ) );

		$noindex_help = __( 'Search engines will be told not to show this in results.', 'seo-suite' );

		self::$cache = array(
			'site_features'       => array(
				'title'  => __( 'Site features', 'seo-suite' ),
				'desc'   => __( 'Turn tools on or off. Disabled features add no code to your site.', 'seo-suite' ),
				'fields' => $feature_fields,
			),
			'site_basics'         => array(
				'title'  => __( 'Site basics', 'seo-suite' ),
				'desc'   => __( 'The basics search engines use to name and describe your site.', 'seo-suite' ),
				'fields' => array(
					$f( 'site_name', 'text', __( 'Site name', 'seo-suite' ), __( 'Leave empty to use the WordPress site title.', 'seo-suite' ) ),
					$f( 'alternate_site_name', 'text', __( 'Alternate site name', 'seo-suite' ), __( 'A shorter name or abbreviation people also use.', 'seo-suite' ) ),
					$f( 'title_separator', 'select', __( 'Title separator', 'seo-suite' ), __( 'Used between parts of the page title.', 'seo-suite' ), array( 'options' => $separators ) ),
					$f( 'auto_meta_description', 'toggle', __( 'Generate a meta description when none is set', 'seo-suite' ), __( 'Uses the tagline, excerpt or the start of the content so every page has a description.', 'seo-suite' ) ),
					$f( 'force_rewrite_title', 'toggle', __( 'Force rewrite titles', 'seo-suite' ), __( 'Only enable this if your theme does not support dynamic titles.', 'seo-suite' ) ),
				),
			),
			'site_representation' => array(
				'title'  => __( 'Site representation', 'seo-suite' ),
				'desc'   => __( 'Tell search engines who is behind this site. Used for schema and social sharing.', 'seo-suite' ),
				'fields' => array(
					$f( 'company_or_person', 'select', __( 'This site represents', 'seo-suite' ), '', array( 'options' => array( 'company' => __( 'An organization', 'seo-suite' ), 'person' => __( 'A person', 'seo-suite' ) ) ) ),
					$f( 'company_name', 'text', __( 'Organization name', 'seo-suite' ) ),
					$f( 'company_alternate_name', 'text', __( 'Organization alternate name', 'seo-suite' ) ),
					$f( 'company_logo', 'url', __( 'Organization logo URL', 'seo-suite' ), __( 'Square image, at least 112 x 112 px.', 'seo-suite' ) ),
					$f( 'person_user_id', 'number', __( 'Person (user ID)', 'seo-suite' ), __( 'Used when the site represents a person.', 'seo-suite' ), array( 'min' => 0, 'max' => 999999999 ) ),
					$f( 'org_description', 'textarea', __( 'Description', 'seo-suite' ) ),
					$f( 'org_email', 'email', __( 'Email', 'seo-suite' ) ),
					$f( 'org_phone', 'text', __( 'Phone', 'seo-suite' ) ),
					$f( 'org_legal_name', 'text', __( 'Legal name', 'seo-suite' ) ),
					$f( 'org_founding_date', 'text', __( 'Founding date', 'seo-suite' ), __( 'YYYY-MM-DD', 'seo-suite' ) ),
					$f( 'org_number_employees', 'text', __( 'Number of employees', 'seo-suite' ) ),
					$f( 'org_vat_id', 'text', __( 'VAT ID', 'seo-suite' ) ),
					$f( 'org_tax_id', 'text', __( 'Tax ID', 'seo-suite' ) ),
					$f( 'org_iso', 'text', __( 'ISO 6523 code', 'seo-suite' ) ),
					$f( 'org_duns', 'text', __( 'DUNS number', 'seo-suite' ) ),
					$f( 'org_leicode', 'text', __( 'LEI code', 'seo-suite' ) ),
					$f( 'org_naics', 'text', __( 'NAICS code', 'seo-suite' ) ),
					$f( 'og_default_image', 'url', __( 'Default social image URL', 'seo-suite' ), __( 'Used when a page has no image of its own.', 'seo-suite' ) ),
					$f( 'twitter_card_type', 'select', __( 'X / Twitter card type', 'seo-suite' ), '', array( 'options' => array( 'summary_large_image' => __( 'Summary with large image', 'seo-suite' ), 'summary' => __( 'Summary', 'seo-suite' ) ) ) ),
					$f( 'twitter_site', 'text', __( 'X / Twitter username', 'seo-suite' ), __( 'Without the @.', 'seo-suite' ) ),
					$f( 'facebook_url', 'url', __( 'Facebook', 'seo-suite' ) ),
					$f( 'instagram_url', 'url', __( 'Instagram', 'seo-suite' ) ),
					$f( 'linkedin_url', 'url', __( 'LinkedIn', 'seo-suite' ) ),
					$f( 'youtube_url', 'url', __( 'YouTube', 'seo-suite' ) ),
					$f( 'pinterest_url', 'url', __( 'Pinterest', 'seo-suite' ) ),
					$f( 'wikipedia_url', 'url', __( 'Wikipedia', 'seo-suite' ) ),
					$f( 'mastodon_url', 'url', __( 'Mastodon', 'seo-suite' ) ),
					$f( 'other_social_urls', 'textarea', __( 'Other profiles', 'seo-suite' ), __( 'One URL per line.', 'seo-suite' ) ),
				),
			),
			'site_connections'    => array(
				'title'  => __( 'Site connections', 'seo-suite' ),
				'desc'   => __( 'Verify your site with webmaster tools. Paste only the verification code, not the full tag.', 'seo-suite' ),
				'fields' => array(
					$f( 'google_verify', 'text', __( 'Google Search Console', 'seo-suite' ) ),
					$f( 'bing_verify', 'text', __( 'Bing Webmaster Tools', 'seo-suite' ) ),
					$f( 'yandex_verify', 'text', __( 'Yandex Webmaster', 'seo-suite' ) ),
					$f( 'baidu_verify', 'text', __( 'Baidu Webmaster Tools', 'seo-suite' ) ),
					$f( 'pinterest_verify', 'text', __( 'Pinterest', 'seo-suite' ) ),
					$f( 'ahrefs_verify', 'text', __( 'Ahrefs', 'seo-suite' ) ),
				),
			),
			'homepage'            => array(
				'title'  => __( 'Homepage', 'seo-suite' ),
				'desc'   => __( 'How your homepage appears in search and when shared.', 'seo-suite' ),
				'fields' => array(
					$f( 'home_title', 'template', __( 'SEO title', 'seo-suite' ), __( 'Variables such as %%sitename%%, %%sep%% and %%sitedesc%% are allowed.', 'seo-suite' ) ),
					$f( 'home_description', 'template_area', __( 'Meta description', 'seo-suite' ) ),
					$f( 'home_og_title', 'template', __( 'Social title', 'seo-suite' ) ),
					$f( 'home_og_description', 'template_area', __( 'Social description', 'seo-suite' ) ),
					$f( 'home_og_image', 'url', __( 'Social image URL', 'seo-suite' ) ),
				),
			),
			'media_pages'         => array(
				'title'  => __( 'Media pages', 'seo-suite' ),
				'desc'   => __( 'Attachment pages rarely have useful content of their own.', 'seo-suite' ),
				'fields' => array(
					$f( 'disable_attachment', 'toggle', __( 'Redirect attachment pages', 'seo-suite' ), __( 'Recommended. Avoids thin pages in search results. Visitors go to the page the file belongs to when it is published, otherwise to the file.', 'seo-suite' ) ),
				),
			),
			'author_archives'     => array(
				'title'  => __( 'Author archives', 'seo-suite' ),
				'desc'   => __( 'Control the pages that list every post by an author.', 'seo-suite' ),
				'fields' => array(
					$f( 'disable_author', 'toggle', __( 'Disable author archives', 'seo-suite' ), __( 'Recommended for single-author sites.', 'seo-suite' ) ),
					$f( 'noindex_author', 'toggle', __( 'Hide author archives from search results', 'seo-suite' ), $noindex_help ),
					$f( 'noindex_author_noposts', 'toggle', __( 'Hide authors without posts', 'seo-suite' ), $noindex_help ),
					$f( 'title_author', 'template', __( 'SEO title', 'seo-suite' ) ),
					$f( 'description_author', 'template_area', __( 'Meta description', 'seo-suite' ) ),
				),
			),
			'date_archives'       => array(
				'title'  => __( 'Date archives', 'seo-suite' ),
				'desc'   => __( 'Control the pages that list posts by date.', 'seo-suite' ),
				'fields' => array(
					$f( 'disable_date', 'toggle', __( 'Disable date archives', 'seo-suite' ) ),
					$f( 'noindex_archive', 'toggle', __( 'Hide date archives from search results', 'seo-suite' ), $noindex_help ),
					$f( 'title_archive', 'template', __( 'SEO title', 'seo-suite' ) ),
					$f( 'description_archive', 'template_area', __( 'Meta description', 'seo-suite' ) ),
				),
			),
			'format_archives'     => array(
				'title'  => __( 'Format archives', 'seo-suite' ),
				'desc'   => __( 'Post format archives are usually duplicates of other pages.', 'seo-suite' ),
				'fields' => array(
					$f( 'disable_post_format', 'toggle', __( 'Disable format archives', 'seo-suite' ) ),
				),
			),
			'special_pages'       => array(
				'title'  => __( 'Special pages', 'seo-suite' ),
				'desc'   => __( 'Titles for search results and 404 pages. These pages are never indexed.', 'seo-suite' ),
				'fields' => array(
					$f( 'title_search', 'template', __( 'Search page title', 'seo-suite' ) ),
					$f( 'title_404', 'template', __( '404 page title', 'seo-suite' ) ),
				),
			),
			'breadcrumbs'         => array(
				'title'  => __( 'Breadcrumbs', 'seo-suite' ),
				'desc'   => __( 'Navigation trail shown to visitors and search engines.', 'seo-suite' ),
				'fields' => array(
					$f( 'enable', 'toggle', __( 'Enable breadcrumbs', 'seo-suite' ) ),
					$f( 'separator', 'text', __( 'Separator', 'seo-suite' ) ),
					$f( 'home_text', 'text', __( 'Anchor text for the homepage', 'seo-suite' ) ),
					$f( 'prefix', 'text', __( 'Prefix for the breadcrumb path', 'seo-suite' ) ),
					$f( 'archive_prefix', 'text', __( 'Prefix for archive breadcrumbs', 'seo-suite' ) ),
					$f( 'search_prefix', 'text', __( 'Prefix for search page breadcrumbs', 'seo-suite' ) ),
					$f( 'crumb_404', 'text', __( 'Breadcrumb for 404 pages', 'seo-suite' ) ),
					$f( 'bold_last', 'toggle', __( 'Bold the last page', 'seo-suite' ) ),
					$f( 'display_blog_page', 'toggle', __( 'Show the blog page in the trail', 'seo-suite' ) ),
				),
			),
			'rss'                 => array(
				'title'  => __( 'RSS', 'seo-suite' ),
				'desc'   => __( 'Content added before or after every post in your feed. Helps credit you when content is scraped.', 'seo-suite' ),
				'fields' => array(
					$f( 'rss_before', 'template_area', __( 'Content before each post', 'seo-suite' ) ),
					$f( 'rss_after', 'template_area', __( 'Content after each post', 'seo-suite' ), __( 'Variables: %%POSTLINK%%, %%BLOGLINK%%, %%BLOGDESCLINK%%, %%AUTHORLINK%%.', 'seo-suite' ) ),
				),
			),
			'crawl_optimization'  => array(
				'title'  => __( 'Crawl optimization', 'seo-suite' ),
				'desc'   => __( 'Remove clutter so crawlers spend their time on content that matters.', 'seo-suite' ),
				'fields' => $crawl_fields,
			),
			'schema_framework'    => array(
				'title'  => __( 'Schema framework', 'seo-suite' ),
				'desc'   => __( 'Default structured data types. Each page can override these in the editor.', 'seo-suite' ),
				'fields' => array(
					$f( 'default_page_type', 'select', __( 'Default page type', 'seo-suite' ), '', array( 'options' => $schema_page ) ),
					$f( 'default_article_type', 'select', __( 'Default article type', 'seo-suite' ), '', array( 'options' => $schema_article ) ),
				),
			),
			'llms_txt'            => array(
				'title'  => __( 'llms.txt', 'seo-suite' ),
				'desc'   => __( 'Guide large language models to the pages that describe your site best. Enable the file under Site features.', 'seo-suite' ),
				'fields' => array(
					$f( 'static_file', 'toggle', __( 'Write llms.txt as a static file', 'seo-suite' ), __( 'The web server then serves the file without starting WordPress. Fastest option; the file is refreshed whenever content or these settings change.', 'seo-suite' ) ),
					$f( 'selection_mode', 'select', __( 'Page selection', 'seo-suite' ), '', array( 'options' => array( 'auto' => __( 'Automatic', 'seo-suite' ), 'manual' => __( 'Manual', 'seo-suite' ) ) ) ),
					$f( 'about_us_page', 'number', __( 'About us page ID', 'seo-suite' ), '', array( 'min' => 0, 'max' => 999999999 ) ),
					$f( 'contact_page', 'number', __( 'Contact page ID', 'seo-suite' ), '', array( 'min' => 0, 'max' => 999999999 ) ),
					$f( 'terms_page', 'number', __( 'Terms page ID', 'seo-suite' ), '', array( 'min' => 0, 'max' => 999999999 ) ),
					$f( 'privacy_policy_page', 'number', __( 'Privacy policy page ID', 'seo-suite' ), '', array( 'min' => 0, 'max' => 999999999 ) ),
					$f( 'shop_page', 'number', __( 'Shop page ID', 'seo-suite' ), '', array( 'min' => 0, 'max' => 999999999 ) ),
					$f( 'other_included_pages', 'textarea', __( 'Other pages to include', 'seo-suite' ), __( 'Page IDs, one per line.', 'seo-suite' ) ),
				),
			),
			'sitemaps'            => array(
				'title'  => __( 'XML sitemaps', 'seo-suite' ),
				'desc'   => __( 'Options for the sitemap at /sitemap_index.xml. Enable or disable it under Site features.', 'seo-suite' ),
				'fields' => array(
					$f( 'max_entries', 'number', __( 'Maximum URLs per sitemap', 'seo-suite' ), __( 'Search engines accept up to 50,000. Lower values load faster.', 'seo-suite' ), array( 'min' => 50, 'max' => 5000 ) ),
					$f( 'include_images', 'toggle', __( 'Include images', 'seo-suite' ), __( 'Adds featured and in-content images to each URL.', 'seo-suite' ) ),
					$f( 'include_authors', 'toggle', __( 'Include author pages', 'seo-suite' ), __( 'Only authors with published posts are listed.', 'seo-suite' ) ),
					$f( 'exclude_post_ids', 'ids', __( 'Exclude posts by ID', 'seo-suite' ), __( 'Comma-separated post or page IDs to keep out of the sitemap, for example 12, 48, 105.', 'seo-suite' ) ),
					$f( 'exclude_term_ids', 'ids', __( 'Exclude terms by ID', 'seo-suite' ), __( 'Comma-separated category, tag or custom term IDs to keep out of the sitemap.', 'seo-suite' ) ),
				),
			),
			'redirects'           => array(
				'title'  => __( 'Redirects', 'seo-suite' ),
				'desc'   => __( 'Behavior of the redirect manager and the 404 log.', 'seo-suite' ),
				'fields' => array(
					$f( 'auto_slug_redirect', 'toggle', __( 'Create a redirect when a URL changes', 'seo-suite' ), __( 'Applies to posts, pages and terms that are already public.', 'seo-suite' ) ),
					$f( 'log_404', 'toggle', __( 'Log 404 errors', 'seo-suite' ) ),
					$f( 'log_retention_days', 'number', __( 'Keep 404 logs for (days)', 'seo-suite' ), '', array( 'min' => 1, 'max' => 365 ) ),
					$f( 'default_type', 'select', __( 'Default redirect type', 'seo-suite' ), '', array( 'options' => array( '301' => __( '301 Moved permanently', 'seo-suite' ), '302' => __( '302 Found', 'seo-suite' ), '307' => __( '307 Temporary redirect', 'seo-suite' ) ) ) ),
				),
			),
			// Hidden sections: rendered by their own pages, not in the Settings sidebar.
			'integrations'        => array(
				'hidden' => true,
				'title'  => __( 'Integrations', 'seo-suite' ),
				'fields' => array(
					$f( 'elementor', 'toggle', __( 'Elementor', 'seo-suite' ) ),
					$f( 'woocommerce', 'toggle', __( 'WooCommerce', 'seo-suite' ) ),
					$f( 'wpml', 'toggle', __( 'WPML', 'seo-suite' ) ),
					$f( 'acf', 'toggle', __( 'Advanced Custom Fields', 'seo-suite' ) ),
				),
			),
			'tools'               => array(
				'hidden' => true,
				'title'  => __( 'Tools', 'seo-suite' ),
				'fields' => array(
					$f( 'delete_data_on_uninstall', 'toggle', __( 'Delete all data when the plugin is deleted', 'seo-suite' ), __( 'Removes settings, roles and every seo_ table on uninstall. Cannot be undone.', 'seo-suite' ) ),
				),
			),
		);

		return self::$cache;
	}

	public static function field( $section, $key ) {
		$sections = self::sections();
		if ( empty( $sections[ $section ]['fields'] ) ) {
			return null;
		}
		foreach ( $sections[ $section ]['fields'] as $field ) {
			if ( $field['key'] === $key ) {
				return $field;
			}
		}
		return null;
	}

	public static function page_types() {
		$a = array( 'WebPage', 'ItemPage', 'AboutPage', 'FAQPage', 'QAPage', 'ProfilePage', 'ContactPage', 'MedicalWebPage', 'CollectionPage', 'CheckoutPage', 'RealEstateListing', 'SearchResultsPage' );
		return array_combine( $a, $a );
	}

	public static function article_types() {
		$a = array( 'Article', 'BlogPosting', 'SocialMediaPosting', 'NewsArticle', 'AdvertiserContentArticle', 'SatiricalArticle', 'ScholarlyArticle', 'TechArticle', 'Report', 'None' );
		return array_combine( $a, $a );
	}

	/** Field definitions for map sections (one entry per post type or taxonomy). */
	public static function map_fields( $section, $slug = '' ) {
		$f    = array( __CLASS__, 'f' );
		$page = array( '' => __( 'Default (from Schema framework)', 'seo-suite' ) ) + self::page_types();
		$art  = array( '' => __( 'Default (from Schema framework)', 'seo-suite' ) ) + self::article_types();

		if ( 'content_types' === $section ) {
			$fields = array(
				$f( 'title', 'template', __( 'SEO title template', 'seo-suite' ) ),
				$f( 'description', 'template_area', __( 'Meta description template', 'seo-suite' ) ),
				$f( 'noindex', 'toggle', __( 'Hide from search results', 'seo-suite' ), __( 'Also removes the content type from the XML sitemap.', 'seo-suite' ) ),
				$f( 'include_in_sitemap', 'toggle', __( 'Include in the XML sitemap', 'seo-suite' ), __( 'Turn off to keep this content type out of the sitemap while search engines may still index it.', 'seo-suite' ) ),
				$f( 'display_metabox', 'toggle', __( 'Show SEO controls in the editor', 'seo-suite' ) ),
				$f( 'schema_page_type', 'select', __( 'Default page type', 'seo-suite' ), '', array( 'options' => $page ) ),
				$f( 'schema_article_type', 'select', __( 'Default article type', 'seo-suite' ), '', array( 'options' => $art ) ),
			);
			if ( '' === $slug || ( post_type_exists( $slug ) && get_post_type_object( $slug )->has_archive ) ) {
				$fields[] = $f( 'archive_title', 'template', __( 'Archive SEO title', 'seo-suite' ) );
				$fields[] = $f( 'archive_description', 'template_area', __( 'Archive meta description', 'seo-suite' ) );
				$fields[] = $f( 'archive_noindex', 'toggle', __( 'Hide the archive from search results', 'seo-suite' ) );
			}
			return $fields;
		}

		return array(
			$f( 'title', 'template', __( 'SEO title template', 'seo-suite' ) ),
			$f( 'description', 'template_area', __( 'Meta description template', 'seo-suite' ) ),
			$f( 'noindex', 'toggle', __( 'Hide from search results', 'seo-suite' ), __( 'Also removes the archives from the XML sitemap.', 'seo-suite' ) ),
			$f( 'include_in_sitemap', 'toggle', __( 'Include in the XML sitemap', 'seo-suite' ), __( 'Turn off to keep these archives out of the sitemap while search engines may still index them.', 'seo-suite' ) ),
			$f( 'display_metabox', 'toggle', __( 'Show SEO controls on the term screen', 'seo-suite' ) ),
		);
	}

	/** Sanitize one post type / taxonomy entry. Unknown keys are dropped. */
	public static function sanitize_entry( $section, $slug, array $entry ) {
		$base = 'content_types' === $section ? Options::post_type_defaults( $slug ) : Options::taxonomy_defaults( $slug );
		$out  = array();
		foreach ( self::map_fields( $section, $slug ) as $field ) {
			$key = $field['key'];
			if ( array_key_exists( $key, $entry ) ) {
				$out[ $key ] = self::sanitize_by_field( $field, $entry[ $key ], isset( $base[ $key ] ) ? $base[ $key ] : '' );
			}
		}
		return $out;
	}

	/** Sanitize a single value according to its field type. */
	public static function sanitize( $section, $key, $value, $default ) {
		$field = self::field( $section, $key );
		if ( ! $field ) {
			$field = array(
				'key'  => $key,
				'type' => is_bool( $default ) ? 'toggle' : ( is_int( $default ) ? 'number' : 'text' ),
			);
		}
		return self::sanitize_by_field( $field, $value, $default );
	}

	public static function sanitize_by_field( array $field, $value, $default ) {
		switch ( $field['type'] ) {
			case 'toggle':
				return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
			case 'number':
				$n   = is_numeric( $value ) ? (int) $value : (int) $default;
				$min = isset( $field['min'] ) ? (int) $field['min'] : 0;
				$max = isset( $field['max'] ) ? (int) $field['max'] : PHP_INT_MAX;
				return max( $min, min( $max, $n ) );
			case 'url':
				return esc_url_raw( trim( (string) $value ) );
			case 'email':
				return sanitize_email( (string) $value );
			case 'ids':
				$ids = array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) $value ) ) ) );
				return implode( ', ', $ids );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'template':
				// sanitize_text_field() would strip "%%da" (octet pattern), so templates use a lighter filter.
				return Text::template( $value );
			case 'template_area':
				return trim( wp_strip_all_tags( (string) $value ) );
			case 'select':
				$options = isset( $field['options'] ) ? array_map( 'strval', array_keys( $field['options'] ) ) : array();
				$value   = (string) $value;
				return in_array( $value, $options, true ) ? $value : $default;
			case 'text':
			default:
				return sanitize_text_field( (string) $value );
		}
	}
}
