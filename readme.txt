=== SEO Suite ===
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.3.0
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
* AI agent (Claude, ChatGPT, Gemini, DeepSeek, Mistral, Grok or OpenRouter): SEO titles, descriptions, keyphrases, social text, alt text, excerpts, product descriptions and FAQs, with review, approval and revert
* Google Search Console: clicks, impressions, click-through rate and position per page, with insights for near-page-one, low click-through, declining and competing pages
* Keyword ideas from real autocomplete queries and competitor page analysis. No invented search volume, difficulty or rankings
* Competitors: watched pages, confirmed product changes and opportunities, from your own crawl
* Content drafts, category texts and internal links, always for approval and with undo
* Assistant for questions about your own figures, chat in the editor, notes, and checks of AI search answers
* MCP server, so an AI assistant can read SEO data and propose changes for approval

== Changelog ==

= 1.3.0 =
* New: one On/Off switch for the whole AI Agent (AI Agent > Settings, top). Off stops every AI request and all AI background work; queued work waits. When it is on, each AI feature keeps its own switch.
* New: AI image texts. The AI looks at an image in the Media Library and suggests its title, alt text, caption and description. You edit, accept or reject each one on the image, or accept all. Nothing is saved without you, and nothing is ever applied by itself.
* The answer for an image is kept, so asking again for the same file costs nothing. Images go through the same queue, limits, budget and one-task-at-a-time rule as pages.

= 1.2.0 =
* New: spending limits that hold before a request is sent: $1 a day, $10 a month and $0.25 per task by default, plus 20 requests a day. The highest possible cost is reserved first and replaced by the real one.
* New: Stop all AI requests, Pause background work, and cancel for queued pages, drafts and batches.
* New: one AI task at a time for the whole site. Background automation needs a budget that an administrator saved.
* New: when approving a new post, choose a publishing time and WordPress schedules it. A person still approves every draft.
* Fixed: AI Agent lists, the review queue, redirects and the bulk editor stayed empty on sites with plain permalinks.
* Changed: after a timeout nothing is sent again by itself. Every attempt counts. Unknown prices are refused. Web search is off until you allow it.

= 1.1.0 =
* New: SEO Suite > Help shows the guides, all chapters and the changelog inside WordPress, with search. Every SEO Suite and AI Agent screen links to its chapter. For everyone who can use SEO Suite.

= 1.0.3 =
* New: protect a page by hand, in the editor and on the Content screen.
* Automatic mode no longer applies social texts; they wait for approval.
* Redirect export to .htaccess and Nginx keeps every type (307, 308, 451) and the folder of the site. Rules a server cannot express become comments.
* Product schema names the person or organization the site represents as seller. The network overview lists all sites. Clearer texts for attachment pages and the Search Console key.

= 1.0.2 =
* Security: titles are escaped in the page title; text of pages with a password no longer appears in descriptions, schema, social tags or llms.txt; the headless endpoint shows only what any visitor may open; a regex redirect can no longer be led to another site.
* Regex redirects: the target now replaces the whole address, also when the rule matches only a part of it, as in the .htaccess export. Patterns with | or @ work.
* Robots rules of WordPress and other plugins are kept. Canonicals of split pages and of later pages of the posts page point to themselves. Titles with $ are printed in full.
* Keyphrases with other scripts or quotes, and very long titles, are stored correctly. Keyphrases that were already damaged must be entered again.
* Crawl optimization: searches with an apostrophe no longer loop, folders are not doubled, and parameters of shops and ads are kept.
* Sitemaps follow the same index rules as the robots tag; all pages of the author sitemap are listed. IndexNow sends every queued address. One failed AI search question no longer stops the others.

= 1.0.1 =
* AI Agent: new design of its screens. Suggestions show the search result now and as suggested, grouped menu, clearer dashboard, settings by section, and better use on phones and with a keyboard. Nothing else changed.

= 1.0.0 =
* Editor: three title and description options with a Google preview and checks, "Fix with AI" beside failed checks, and a chat that proposes marked changes to accept or ignore. Nothing is saved without you.
* Assistant: answers from your stored figures only. Figures that are not in the data are removed. Steps wait for a click.
* Notes (goals, rules, facts) for every AI text. Edits and rejections, with a reason, are counted and given as examples; rules the AI suggests wait for approval.
* Cost: batch service for background pages (half price), a cheaper model for simple tasks, and another provider when the first fails. All off until chosen.
* Link clicks without cookies or personal data, and Google Analytics (GA4) sessions from search in reports. Both off until chosen.
* AI search: which AI crawlers robots.txt blocks, and whether answers with web search name your site, as single samples with date.
* Deleting the plugin with its data also removes stored access tokens.

= 0.12.0 =
* Competitor changes can be explained by AI: only meaningful ones, each once, only the changed text, and no figures that are not in the data. Ideas wait as opportunities.
* Weekly results report and monthly strategy report from stored figures, with e-mail. An AI summary is optional.
* Search volume, difficulty and positions from a connected service (DataForSEO) or an imported file, always with source and date. Otherwise: "No data".
* Agent (MCP) endpoint: read-only tools for competitors, opportunities and reports.

= 0.11.0 =
* Links: links in categories, short descriptions and page builders are read too, with their text and place. Drafts and nofollow links no longer count.
* Pages without links: menus, front page and shop pages are no longer named as orphans; category lists are shown beside each page.
* Suggested links with their reason, from keyphrases, titles and real searches (no AI). Added to the text only after approval, taken back exactly.
* Broken, removed, redirected and hidden link targets are found from the database; checking other websites is optional.
* After a page moved, old links can be pointed to the new address, one by one or everywhere, with undo.

= 0.10.0 =
* Categories: the AI suggests SEO title, description and keyphrase from the real items, always for review. Statements no item supports are named beside the suggestion.
* Categories are checked again when their items change; texts that no longer fit, or say something the items do not support, appear under Opportunities. No AI is used for this.
* Lost clicks show their cause (index, whole site, season, position, demand, fewer clicks) instead of only the drop, and pages competing for one search are told apart from harmless ones day by day.
* Content list: one next step per page, decided by fixed rules, with its reason.

= 0.9.9 =
* Content: new pages and additions to existing pages are drafted from a brief, checked, shown as a difference and a preview, and only written after a person approves. Existing text is never replaced. New pages are created as drafts. Every change can be undone.
* Checks before approval: other pages with the same aim, overuse, numbers and claims that are in none of your facts, text shared with other pages, drafts or competitor pages, and category claims against real products.
* Role "SEO reviewer": approves drafts and suggestions without access to the settings.

= 0.9.8 =
* Keyword briefs with a source beside every suggestion, saved research and keyword sets, and a conflict check before anything is written.

= 0.9.7 =
* Content list: word counts, empty, short and can't-be-judged pages, missing SEO fields, and alternatives to writing (merge, redirect, noindex, trash). Counting never uses AI.

= 0.9.6 =
* Competitors: products with confirmed price, sale and stock history, the topics and phrases seen on competitor pages (observed use, never search volume), their internal links, and one shared list of opportunities with the evidence for each.

= 0.9.5 =
* Competitors: page changes with before and after, checked at two looks. Rotating text, counters and template edits are filtered out. Alerts with severity, Act / Watch / Dismiss / Mute, and e-mail.

= 0.9.4 =
* Competitors: add, pause, archive and delete websites; sections and page limits; its own slow crawl that respects robots.txt, waits when a site refuses, and never uses AI.

= 0.9.3 =
* Indexing: what Google reports about each address (URL Inspection), checked again after changes, in the editor, the dashboard widget and a list; alerts when a page drops out. IndexNow log with retry. Opening Search Console is logged as exactly that, never as proof of indexing.
* Results: every applied change is compared with 28 and 56 days before, at 7, 14, 28, 56 and 90 days, against similar unchanged pages. "Insufficient data" when there is too little.
* Titles for testing wait in the review queue instead of going live.

= 0.9.1 =
* Protected pages (strongest pages, stable top positions, or chosen by you) and waiting times after a change; applying anyway needs a reason that is kept.
* Permanent change history, audit log, free checks after a change, one bundle of work per page, monthly cost budget and a cost estimate before scans.

= 0.9.0 =
* Daily Search Console import with 16 months of history, address variants and categories mapped to their pages, Google update dates.
* The click curve comes from your own pages. Nothing is estimated from outside figures. Index checks need the service account as a Full user.

= 0.8.2 =
* Safety: text you save while the AI is working is never overwritten; automatic mode only fills empty fields or replaces the agent's own text. Titles, excerpts, product descriptions and FAQs always wait for approval ("Auto-apply everything" is gone).
* Safety: suggestions are marked out of date when the page is rewritten, reverted or failed pages get a cool-down, and the same page is never paid for twice.
* Safety: nothing is written from a title alone. Nearly empty pages are skipped with a reason.
* Research: no AI "difficulty", word-count targets or unproven trends. Each keyword says where it came from; news needs a source.
* Research: main content is measured (not menus and footers), your page the same way as theirs; robots, product data, broken structured data and JavaScript-only pages are recognised. Competitor requests honour robots.txt and do not reveal your website.
* IndexNow: a queue with retries that reads the answer, tells the real address when a page is unpublished, moved or deleted, covers categories and SEO changes, and stays silent for typos and stock updates.
* XML sitemap: last-changed dates follow real changes and cover categories and authors; cart, checkout, account and pages with another canonical are left out.
* Fix: category SEO fields reach the index on the same save; drafts and trashed pages no longer count as incoming links; word counts for Bengali, Hindi, Arabic, Chinese, Japanese, Thai and others.

= 0.8.1 =
* Fix: "Apply anyway" works on suggestions held back because the page changed, and revert restores the text that was overwritten.
* Fix: FAQ suggestions count as page text, so the automatic "SEO fields" mode and "Apply all pending SEO fields" no longer publish them.
* Fix: applied alt text is also written to images inside the page when their alt is empty or still the old library text. Hand-written alt text is kept, and revert undoes it.
* Fix: images sent to the AI are labelled with their ID, and alt text is only requested for images the model can see.
* Fix: the queue pauses on key, billing, model and outage errors instead of failing every page. Outages are retried automatically; an alert and a Resume button explain the rest.
* Fix: two queue workers can no longer process the same page.
* Fix: output limits match the model, with room for models that think first. A cut-off answer is asked again once with more room, and an unreadable answer gets one repair request. Each counts toward the daily limit.
* Security: API keys are never stored without encryption. Keys saved as plain base64 by 0.8.0 are encrypted on first use; if the server cannot encrypt, use a wp-config.php constant.
* New: automated tests (php tests/run.php).

= 0.8.0 =
* New: AI SEO Agent (Tools: AI Agent). Claude or ChatGPT writes SEO titles, meta descriptions, focus keyphrases, social text, image alt text, excerpts and (optionally) WooCommerce product descriptions.
* Review queue with per-field approve / edit / reject and one-click revert; optional automatic mode for safe SEO fields.
* Background automation (WP-Cron): site scan, queue worker, auto-optimise on publish, daily request limit.
* Keyword research (autocomplete + AI with web search) and competitor page analysis.
* Editor panel: suggest title / description / keyphrase for the page you are editing.
* API keys are stored encrypted, outside the exported settings, or can be set as constants in wp-config.php.

= 0.7.0 =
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
