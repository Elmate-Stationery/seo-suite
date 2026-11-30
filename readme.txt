=== SEO Suite ===
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.8.0
License: GPLv2 or later

All-in-one SEO toolkit for WordPress. All data lives in tables prefixed seo_.

== Features ==

* Titles, meta descriptions, canonical, robots, Open Graph, X/Twitter cards, Slack sharing
* Schema.org graph (WebSite, Organization/Person, WebPage, Article, Breadcrumb, Product, FAQ, HowTo)
* XML sitemaps with images, robots.txt rules, llms.txt, IndexNow, schema aggregation endpoint, headless REST
* Crawl cleanup (head clutter, feeds, search, tracking URLs)
* Editor meta box: SEO, readability and inclusive-language analysis, SERP preview, related keyphrases, cornerstone content, internal link suggestions
* Post list columns, filters (score, cornerstone, orphaned), bulk editor
* Redirect manager (301/302/307/308/410/451, plain and regex), automatic redirects on URL change, 404 log, CSV/.htaccess/Nginx export
* Importers for Yoast SEO, Rank Math, All in One SEO and SEOPress
* Blocks: FAQ, How-to, Breadcrumbs, Siblings, Subpages
* Setup wizard, task list, alert center, dashboard widget, admin bar menu, multisite overview

== Changelog ==

= 0.8.0 =
* New: AI SEO Agent (Tools: AI Agent). Claude or ChatGPT writes SEO titles, meta descriptions, focus keyphrases, social text, image alt text, excerpts and (optionally) WooCommerce product descriptions.
* Review queue with per-field approve / edit / reject and one-click revert; optional automatic mode for safe SEO fields.
* Background automation (WP-Cron): site scan, queue worker, auto-optimise on publish, daily request limit.
* Keyword research (autocomplete + AI with web search) and competitor page analysis.
* Editor panel: suggest title / description / keyphrase for the page you are editing.
* API keys are stored encrypted, outside the exported settings, or can be set as constants in wp-config.php.

= 0.8.0 =
* Every page gets a meta description: tagline, excerpt or the start of the content is used when none is set (setting: Site basics).
* Tools > Health check: tests homepage, robots.txt, sitemap and llms.txt for status, speed and content problems.
* Optional static llms.txt file; one-click static robots.txt.

= 0.6.5 =
* llms.txt is served early (before the main query), works without flushing permalinks, returns a fast plain 404 when disabled, always starts with an H1, and is on by default.

= 0.6.4 =
* Image analysis counts the featured/product image and gallery images (with their alt text).
* Search appearance thumbnail: reliable image detection in the classic editor and WooCommerce product screen.

= 0.6.3 =
* Search appearance preview shows the featured (product) image as a thumbnail and updates live.

= 0.6.2 =
* Related keyphrases and the focus keyphrase show a green check for an exact match in the text and an orange mark otherwise.

= 0.6.1 =
* Sitemap control: include/exclude per post type and taxonomy, per-post and per-term exclusion, exclude by ID.
* Author profile SEO fields (title, description, indexing, social profiles).
* Sitemap cache refreshes when settings change.

= 0.6.0 =
* All planned phases implemented.

= 0.1.0 =
* Foundation: installer, seo_ tables, options, roles, settings UI.
