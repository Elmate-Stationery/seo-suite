# 1. Getting started

[Documentation index](README.md) · Next: [Search appearance](02-search-appearance.md)

## 1.1 Requirements

| What | Needed |
|---|---|
| WordPress | 6.0 or newer (tested up to 6.8) |
| PHP | 7.4 or newer. On older PHP the plugin shows a notice and does not start |
| Permalinks | Any setting except "Plain" is recommended. Sitemaps, `llms.txt` and the IndexNow key file use readable addresses |
| OpenSSL for PHP | Needed to store API keys and to connect Google. Without it, API keys can only be set in `wp-config.php` |
| WP-Cron or a server cron job | Needed for everything that runs in the background |
| Outgoing HTTPS | Needed for AI, Google, IndexNow and competitor reading. Plain SEO works without it |

No Composer, Node or build step is needed.

Optional plugins the suite works with: WooCommerce, Elementor, WPML and Advanced Custom Fields. Google Site Kit is detected and counts as a verified Search Console connection in the task list; no data is read from it.

## 1.2 Installing

1. Copy the folder `seo-suite` into `wp-content/plugins/`, or upload a ZIP of it under **Plugins › Add New › Upload Plugin**.
2. Activate **SEO Suite** under **Plugins**.
3. Open **SEO Suite › General › First-time configuration** and go through the wizard (see 1.4).
4. If you used another SEO plugin, import its data (see 1.5), check some pages, and then deactivate the old plugin. Two active SEO plugins print two sets of tags.

**What activation does:** creates the database tables (all start with your WordPress prefix and `seo_`), saves default settings, adds the roles and capabilities, adds the rewrite rules, and starts the daily job. Nothing on your pages is changed, and no AI is used.

## 1.3 Updating

1. Make a backup of the database and the plugin folder.
2. Replace the folder `wp-content/plugins/seo-suite`.
3. Open any admin page once. The plugin compares its version with the stored one and upgrades the tables and settings by itself.
4. Read the "What to do after updating" notes for your version in [CHANGELOG.md](../CHANGELOG.md).

If something looks wrong after an update, use **SEO Suite › Tools › Database & cleanup › Check and create missing tables**. It never deletes data.

## 1.4 The setup wizard

**Where:** SEO Suite › General › First-time configuration.

| Step | What you fill in |
|---|---|
| 1. Your site | Site name; whether the site stands for an organization or a person; organization name and logo, or the user |
| 2. Social profiles | Facebook, Instagram, LinkedIn, YouTube, X / Twitter username |
| 3. Search appearance | Title separator; XML sitemap, schema, Open Graph and X card on or off; Google verification code |
| 4. Finish | "Finish and index my content" takes you to the indexing tool |

All of it can be changed later under **SEO Suite › Settings**.

### Indexing your content

"SEO data indexing" (under Tools) fills the plugin's own table with the titles, descriptions, scores, links and words of your existing pages. This is **not** Google indexing. The plugin uses that table for list columns, link suggestions, orphan detection and the AI.

1. Open **SEO Suite › Tools › SEO data indexing**.
2. Start it and leave the page open until it is finished.
3. From then on, every saved page is updated by itself. Run it again only after a large import or if numbers look incomplete.

### The task list

The dashboard shows what is still open: site name and owner, logo or default social image, social profiles, "let search engines index this site", XML sitemap, Search Console verification, and data indexing. It can be switched off with *Task list* under Settings › Site features.

## 1.5 Importing from another SEO plugin

**What it does.** Copies SEO data of posts, pages and products into SEO Suite.

| Source | What is imported |
|---|---|
| Yoast SEO | Title, description, keyphrase, canonical, breadcrumb title, robots, cornerstone, social texts and images, schema types. Yoast Premium redirects as a separate button |
| Rank Math | Title, description, focus keyphrase and up to four more, canonical, breadcrumb title, pillar content, social texts and images, robots |
| All in One SEO | Title, description and keyphrase, when stored in post meta |
| SEOPress | Title, description, keyphrase, canonical, robots, social texts and images |

**What you need to set up.** Nothing. The old plugin may be active or not; its data only has to be in the database.

**How to use it**

1. Make a database backup.
2. Open **SEO Suite › Tools › Import from other plugins**.
3. Choose the source. Leave "overwrite" off unless you want to replace values already entered in SEO Suite.
4. Start, and wait until it is finished. It works in batches of 40.
5. Open several pages and compare the title, description and robots.
6. Deactivate the old plugin.

**How it works inside.** Values are read from the old plugin's post meta, its variables are converted (for example `%title%` to `%%title%%`), and the result is stored under `_seo_…` meta keys.

**Safety and limits.** The old data is never changed or deleted. Categories, tags, users and general settings are **not** imported; enter those again.

**Checking that it works.** Start "SEO data indexing" and look at the SEO columns in the post list. If nothing was imported, the source plugin may keep its data in its own tables (newer AIOSEO versions do).

## 1.6 Import and export of settings

**Where:** SEO Suite › Tools › Import & export.

- *Export* downloads the plugin settings as JSON. **API keys and AI Agent settings are never included.**
- *Import* checks every value with the same rules as the settings form.

Use it to copy one setup to another site.

## 1.7 Roles and permissions

| Capability | Allows | Administrator | SEO Manager | SEO Editor | SEO Reviewer |
|---|---|:-:|:-:|:-:|:-:|
| `seo_manage_options` | All settings, tools and AI Agent screens | yes | yes | – | – |
| `seo_bulk_edit` | Bulk editor | yes | yes | yes | – |
| `seo_manage_redirects` | Redirects and 404 log | yes | yes | – | – |
| `seo_edit_advanced_meta` | Advanced tab: robots, canonical and similar | yes | yes | yes | – |
| `seo_review_content` | Approving drafts and suggestions | yes | yes | yes | yes |

All three roles also have the normal WordPress capabilities to edit content. A user without `seo_manage_options` sees only Review queue, Content and Links in the AI Agent, and may only act on pages that user may edit.

To give someone a role, use **Users › Edit user › Role**.

**SEO Suite › Help** is open to everyone with one of `seo_manage_options`, `seo_bulk_edit`, `seo_manage_redirects` or `seo_review_content`. The developer reference in it is for administrators only.

## 1.8 Multisite

- Network-activate the plugin, or activate it per site. Every site has its own tables, settings and API keys.
- New sites are set up by themselves when the plugin is network-active.
- **Network Admin › SEO Suite** lists the version per site, 100 sites per page, and has a button "Create or repair tables on all sites".

Known limits on multisite are listed in [Troubleshooting](13-troubleshooting.md#136-known-limits).

## 1.9 Deactivating and uninstalling

| Action | Result |
|---|---|
| Deactivate | Scheduled jobs stop. All data stays |
| Delete, with "Delete all data when the plugin is deleted" **off** (default) | The plugin files are removed. All data stays, and is used again after a new installation |
| Delete, with that option **on** | Removes every `seo_` table, all `_seo_…` post, category and user fields, all settings and keys, cached data, scheduled jobs, roles and capabilities, and the static `llms.txt` if it is still exactly the one the plugin wrote |

The option is under **SEO Suite › Tools › Database & cleanup › Uninstall behavior**. It cannot be undone; make a backup first.

Not removed in any case: your posts and their text (including links, FAQ blocks and drafts that were applied), a `robots.txt` you saved with the file editor, changes in `.htaccess`, and data held by outside services.

## 1.10 First week: a suggested order

1. Wizard and indexing (1.4).
2. Import (1.5), if you have old data.
3. [Titles and descriptions](02-search-appearance.md) per content type.
4. Check `/sitemap_index.xml` and submit it in Google Search Console.
5. Run **Tools › Health check**.
6. Connect [Search Console](09-search-console-and-results.md) so history starts to collect.
7. Then connect an [AI provider](07-ai-agent-setup.md) and start in review mode with a handful of pages.
