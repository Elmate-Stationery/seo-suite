# 12. Developer reference

[Documentation index](README.md) · Previous: [Settings reference](11-settings-reference.md) · Next: [Troubleshooting](13-troubleshooting.md)

## 12.1 Structure

Plain PHP 7.4+, no Composer, no build step. Namespace `SEO_Suite`; `SEO_Suite\AI\Queue` is `includes/ai/class-queue.php`.

| Path | Contents |
|---|---|
| `seo-suite.php` | Constants, requirements, start |
| `uninstall.php` | Deletes data, only when that option is on |
| `includes/*.php` | Plugin, installer, options, meta, database, capabilities, settings schema, template functions |
| `includes/config` | Default settings |
| `includes/admin` | Menus, screens, forms, dashboard widget, multisite, Help (`class-help.php`, `class-markdown.php`) |
| `includes/editor` | Editor box, category fields, user fields, list columns |
| `includes/frontend` | Titles, meta tags, canonical, robots, social, breadcrumbs, RSS |
| `includes/schema`, `includes/blocks` | JSON-LD graph, Gutenberg blocks |
| `includes/indexables` | SEO data table, links, prominent words, link check |
| `includes/technical` | Sitemaps, robots.txt, llms.txt, IndexNow, crawl cleanup, headless |
| `includes/redirects`, `includes/tools`, `includes/integrations` | Redirects and 404, importers, health check, file editor, WooCommerce and others |
| `includes/ai` | Providers, queue, optimizer, applier, chat, assistant, learning, MCP |
| `includes/evidence` | Search Console, index status, results, reports, alerts, audit, protection |
| `includes/competitors`, `includes/crawl` | Competitor reading, polite HTTP, page parser |
| `includes/content` | Content list, briefs, drafts, checks, links, categories |
| `includes/rest` | REST controllers |
| `assets`, `languages`, `tests` | CSS/JS, translations, tests |
| `docs`, `CHANGELOG.md` | These pages; shown by SEO Suite › Help |

## 12.2 Template functions, shortcode, blocks

| Name | Purpose |
|---|---|
| `seo_suite_breadcrumbs( $echo = true )` | Prints or returns the trail (empty when breadcrumbs are off) |
| `seo_suite_get_title()` | SEO title of the current page |
| `seo_suite_get_description()` | Meta description of the current page |
| `[seo_suite_breadcrumbs]` | Shortcode |
| `seo-suite/faq-block`, `seo-suite/how-to-block`, `seo-suite/breadcrumbs`, `seo-suite/siblings`, `seo-suite/subpages` | Blocks |

```php
<?php if ( function_exists( 'seo_suite_breadcrumbs' ) ) { seo_suite_breadcrumbs(); } ?>
```

## 12.3 Stored data

**Options:** one row `seo_suite_options` with named sections; AI settings and keys are separate.

**Meta keys** (posts and terms, prefix `_seo_`):

| Group | Keys |
|---|---|
| Search | `title`, `metadesc`, `focuskw`, `kw_synonyms`, `extra_kw` (JSON, up to 4), `canonical`, `breadcrumb_title`, `cornerstone`, `primary_category` |
| Robots | `noindex` (`1` hide, `2` show), `nofollow`, `noarchive`, `noimageindex`, `nosnippet`, `sitemap_exclude` |
| Social | `og_title`, `og_desc`, `og_image`, `og_image_id`, `tw_title`, `tw_desc`, `tw_image`, `tw_image_id` |
| Schema | `schema_page`, `schema_article` |
| Scores | `seo_score`, `readability_score`, `inclusive_score`, `title_score`, `desc_score` |

Image meta: `_seo_suite_ai_image` holds the kept AI answer for an image (file fingerprint, settings fingerprint, model, time, texts). AI proposals for images have `object_type` `image`.

User meta: `_seo_u_facebook`, `_seo_u_twitter`, `_seo_u_instagram`, `_seo_u_linkedin`, and the author fields.

**Tables** (`{prefix}seo_…`, 42; database version 10):

| Area | Tables |
|---|---|
| Index and links | `indexables`, `indexable_hierarchy`, `primary_terms`, `links`, `prominent_words`, `link_suggestions` |
| Redirects and cache | `redirects`, `404_logs`, `expiring_store`, `indexnow` |
| AI | `ai_proposals`, `ai_log`, `reviews`, `memory`, `vis_questions`, `vis_checks` |
| Evidence | `gsc_urls`, `gsc_daily`, `gsc_monthly`, `gsc_queries`, `index_status`, `item_state`, `changes`, `change_results`, `audit`, `alerts`, `reports`, `clicks`, `opportunities` |
| Competitors | `competitors`, `comp_urls`, `comp_snaps`, `comp_changes`, `comp_products`, `comp_prices`, `comp_terms`, `comp_links`, `comp_jobs`, `comp_log` |
| Content | `briefs`, `content_jobs`, `keyword_data` |

## 12.4 Scheduled jobs

| Hook | When | Does |
|---|---|---|
| `seo_suite_ai_tick` | Every 5 minutes, while the agent is on and configured | AI queue |
| `seo_suite_crawl` | Every 5 minutes | Competitor pages |
| `seo_suite_crawl_now` | Once, after "Scan now" | Competitor pages |
| `seo_suite_content_run` | Once, when a draft waits | Drafts |
| `seo_suite_evidence` | Hourly | Search Console, index checks, measurements, alerts, reports |
| `seo_suite_urgent_mail` | Once, 15 minutes after an urgent alert | E-mail |
| `seo_suite_daily` | Daily | Clean-up |
| `seo_suite_indexnow` | Once, about a minute after a change | IndexNow queue |

Every paid request goes the same way: `AI\Client` (or `Batch`, `Keyword_Data`) → `AI\Gate` (stop, pause, one place per task, waiting time per person) → `AI\Budget` (count, price, reserve) → the provider → `Budget::settle` (real cost). New features must use `Client::ask`; do not call a provider yourself.

## 12.5 REST API

Base: `/wp-json/seo-suite/v1/`. Cookie login with REST nonce, or Application Password. Besides the capability, editing a page needs permission for that page.

| Routes | Needs |
|---|---|
| `settings`, `settings/{section}`, `export`, `import`, `tools/reinstall-tables` | `seo_manage_options` |
| `index/status`, `index/run`, `health`, `importers`, `importers/run`, `importers/redirects` | `seo_manage_options` |
| `files/robots`, `files/htaccess` | `seo_manage_options` and `manage_options` |
| `redirects`, `redirects/{id}`, `redirects/bulk-delete`, `redirects/export`, `redirects/import`, `logs`, `logs/{id}`, `logs/clear` | `seo_manage_redirects` |
| `bulk`, `bulk/{id}`, `ai/enqueue` | `seo_bulk_edit` |
| `editor/keyphrase-usage`, `editor/insights` | Editing posts |
| `ai/preview`, `ai/chat` | Editing that page |
| `ai/proposals`, `ai/proposals/{id}/apply\|reject\|revert` | `seo_manage_options` or `seo_review_content` |
| `ai/images/{id}` (GET), `ai/images/{id}/suggest` (`again`) | `seo_manage_options`, `seo_review_content` or `seo_bulk_edit`, and editing that image |
| `ai/images/enqueue` (`ids`, at most 200) | `seo_bulk_edit` |
| `ai/status`, `ai/settings`, `ai/test`, `ai/scan`, `ai/estimate`, `ai/queue/run`, `ai/queue/resume`, `ai/queue/cancel` (`what`: `suggestions`, `drafts`, `batch`), `ai/stop`, `ai/pause`, `ai/proposals/{id}/requeue`, `ai/apply-safe`, `ai/log`, `ai/research/keywords`, `ai/research/competitors` | `seo_manage_options` |
| `ai/insights/` + `gsc-test`, `opportunities`, `decay`, `cannibalization`, `queue`, `links`, `faq`, `redirects`, `redirects/apply`, `ab`, `ab/start`, `ab/finish` | `seo_manage_options` |
| `assistant/ask`, `assistant/act`, `memory`, `memory/suggest`, `memory/{id}`, `memory/{id}/delete`, `learning`, `learning/clear`, `visibility`, `visibility/questions`, `visibility/questions/{id}/check\|delete`, `clicks`, `clicks/clear` | `seo_manage_options` |
| `competitors`, `competitors/{id}`, `competitors/{id}/status\|scan\|pages\|products`, `competitors/changes`, `competitors/changes/{id}/explain`, `competitors/keywords`, `competitors/keyword`, `competitors/page/{id}`, `competitors/product/{id}`, `opportunities`, `opportunities/refresh`, `opportunities/{id}` | `seo_manage_options` |
| `content/` + `pages`, `pages/scan`, `pages/act`, `find`, `briefs`, `briefs/draft`, `briefs/{id}`, `sets`, `suggest`, `conflicts`, `jobs`, `jobs/run`, `jobs/{id}`, `jobs/{id}/answer\|edit\|section\|approve\|reject\|retry\|revert` | `seo_manage_options` or `seo_review_content` |
| `links/` + `summary`, `problems`, `orphans`, `suggestions`, `suggestions/{id}/apply\|reject\|undo`, `address` | `seo_manage_options` or `seo_review_content` |
| `links/check`, `links/suggest` | `seo_manage_options` |
| `evidence/` + `changes`, `changes/{id}`, `index`, `index/check`, `index/console`, `indexnow`, `indexnow/{id}/retry`, `alerts`, `alerts/{id}`, `alerts/mute`, `alerts/unmute`, `audit`, `import`, `protect` | `seo_manage_options` |
| `reports`, `reports/{id}`, `reports/{id}/write`, `keyword-data`, `keyword-data/fetch`, `keyword-data/import`, `keyword-data/delete` | `seo_manage_options` |
| `mcp` | `seo_manage_options`, and the endpoint switched on |
| `head` (`url`, `post_id` or `term_id`) | Public, only if switched on |
| `schema/{type}` | Public, only if switched on |
| `click` (POST) | Public, only counts if link clicks are on |

## 12.6 Filters

| Filter | Changes |
|---|---|
| `seo_suite_canonical` ( `$url`, `$context` ) | Canonical address |
| `seo_suite_robots` ( `$robots`, `$context` ) | Robots values |
| `seo_suite_social` ( `$data`, `$context` ) | Open Graph and X data |
| `seo_suite_schema_graph` ( `$pieces`, `$context` ) | JSON-LD pieces |
| `seo_suite_breadcrumb_trail` ( `$crumbs`, `$context` ) | Breadcrumbs |
| `seo_suite_sitemap_index_entries`, `seo_suite_sitemap_urls` ( `$urls`, `$type`, `$page` ), `seo_suite_sitemap_excluded_posts` | Sitemaps |
| `seo_suite_llms_txt` ( `$text` ) | llms.txt |
| `seo_suite_allowed_query_vars` ( `$vars` ) | Parameters kept by the address cleaning |
| `seo_suite_extra_content` ( `''`, `$post` ) | More text of a page (page builders, custom fields) |
| `seo_suite_ai_hold`, `seo_suite_ai_wait_until`, `seo_suite_ai_checks` | Holding back, waiting times, checks after applying |
| `seo_suite_ai_cooldown` (3 seconds) | Pause between two requests of one person |
| `seo_suite_ai_max_prompt` (150000 bytes) | Longest request, instructions included |
| `seo_suite_ai_min_words` (20) | Below this a page is not sent to the AI |
| `seo_suite_ai_can_encrypt` | Whether keys can be encrypted |
| `seo_suite_content_min_facts`, `seo_suite_content_builder`, `seo_suite_functional_page` | Drafts and content list |
| `seo_suite_keyword_data`, `seo_suite_keyword_providers`, `seo_suite_report_data` | Figures from other sources |
| `seo_suite_competitor_gap` (5 s), `seo_suite_crawl_gap` (2 s), `seo_suite_resolve_host` | Reading other websites |

```php
// Keep the parameter "ref" when addresses are cleaned.
add_filter( 'seo_suite_allowed_query_vars', function ( $vars ) {
	$vars[] = 'ref';
	return $vars;
} );
```

## 12.7 Actions

`seo_suite_loaded`, `seo_suite_deactivated`, `seo_suite_options_updated` ( `$section`, `$new`, `$old` ), `seo_suite_ai_settings_updated`, `seo_suite_content_changed` ( `$post_id` ), `seo_suite_page_changed`, `seo_suite_term_changed`, `seo_suite_url_changed`, `seo_suite_ai_applied`, `seo_suite_ai_rejected`, `seo_suite_ai_reverted`, `seo_suite_ai_bundle`, `seo_suite_review`, `seo_suite_content_applied`, `seo_suite_google_crawled`, `seo_suite_opportunities_refresh`, `seo_suite_evidence_hourly`, `seo_suite_evidence_daily`.

## 12.8 Tests

```powershell
php tests/run.php
```

126 tests with 846 checks (1.3.0). They need no WordPress, database, network or key, because WordPress is replaced by stubs (`tests/stubs.php`). They do not prove behaviour on a real site.

## 12.9 Releasing a version

1. Change the version in `seo-suite.php` (header and constant) and `readme.txt` (stable tag).
2. Raise the database version only when tables change.
3. Add the short notes to `readme.txt` and the full entry to [CHANGELOG.md](../CHANGELOG.md).
4. Update the affected pages here; regenerate the defaults in chapter 11.
5. A new chapter goes into `Help::docs()`, a new screen or tab into `Help::screens()`. The tests check that every link and anchor exists. Headings, flat lists, tables, code blocks, bold, italic and links are supported; HTML is shown as text.
6. Run the tests. Leave `tests` out of a distribution ZIP if you wish; keep `docs` and `CHANGELOG.md`, because Help reads them.
