# 5. Technical SEO

[Documentation index](README.md) · Previous: [Schema](04-schema.md) · Next: [Redirects and links](06-redirects-and-links.md)

## 5.1 XML sitemaps

**What it does.** Serves `/sitemap_index.xml` with one sitemap per content type and taxonomy (`/post-sitemap.xml`, `/post-sitemap2.xml`, …) and optionally `/author-sitemap.xml`.

**What you need to set up**

1. *Site features › XML sitemaps* (on by default).
2. *Settings › XML sitemaps*: addresses per file (default 1000), images (on), authors (off), excluded IDs.
3. In Google Search Console, submit `sitemap_index.xml`.

**How to leave something out**

| What | Where |
|---|---|
| One page | Editor › Advanced › exclude from sitemap |
| One category | Edit the category |
| A whole type or taxonomy | Content types / Categories & tags › *Include in the XML sitemap* |
| Several by ID | Settings › XML sitemaps |

**How it works inside.** Listed is what is published, indexable and not canonical to another address. Pages with noindex, password, or a foreign canonical are left out; so are cart, checkout and account. Since 1.0.2 the sitemap follows the same rules as the robots tag: archives set to noindex are left out, a term set to "index" is kept, and all author pages are listed. The "last changed" date follows real changes. The result is cached for up to a day and renewed when content or settings change.

**Limits.** A sitemap is a hint. Being listed does not mean being indexed.

**Problems.** 404 → open *Settings › Permalinks* in WordPress and save once. Old content → a page cache or CDN holds it. Error about XML → another plugin or the theme prints text before the sitemap; see *Tools › Health check*.

## 5.2 robots.txt and .htaccess

**What it does.** Adds lines to WordPress' virtual `robots.txt`: the sitemap address, and the blocks you choose under *Settings › Crawl optimization* (internal search, `/wp-json/`, AdsBot, CCBot, Google-Extended, GPTBot).

**File editor:** *Tools › File editor*. "Use generated file" fills in the current virtual content; saving writes a real `robots.txt`. **Once a real file exists, the settings above no longer change it.** Delete the file to go back.

**Safety.** `.htaccess` can only be edited on Apache, must keep the WordPress block, and is refused when `DISALLOW_FILE_EDIT` or `DISALLOW_FILE_MODS` is set or the file is not writable. Make a copy first: a wrong line can take the site offline.

**Limits.** robots.txt asks crawlers not to fetch; it does not hide pages from search. Use noindex for that, and do not block a page you want crawlers to see the noindex of.

## 5.3 llms.txt

**What it does.** Serves `/llms.txt`: a short text with your site name, description, key pages and latest posts, for language models.

**Set up:** *Site features › llms.txt* (on by default), then *Settings › llms.txt*.

| Selection | Contents |
|---|---|
| Automatic | The pages you name, privacy policy, shop, up to 12 top-level pages, the latest 20 posts |
| Manual | Only the pages you name by ID |

*Write llms.txt as a static file* saves a real file that the web server sends without starting WordPress. The plugin never overwrites a `llms.txt` it did not write.

**How it works inside.** Pages that are unpublished, protected by a password or set to noindex are left out. Cached for 12 hours, renewed on changes. Answers 404 while WordPress discourages search engines.

**Limits.** No AI company promises to read the file.

## 5.4 IndexNow

**What it does.** Tells Bing, Yandex, Seznam, Naver and others which addresses changed. **Google does not take part.**

**Set up.** *Site features › IndexNow* (on by default). Nothing to register: a key is made and served at `/{key}.txt`. It only works on a public site whose WordPress environment type is `production`.

**How it works inside.** A changed, published, moved or removed page goes into a queue and is sent about a minute later, up to 500 addresses at once. Failures are tried again up to five times, after 10 minutes, then three times longer each time, at most a day. An address already sent in the last 10 minutes is not repeated. Typos and stock updates are not sent. The log is kept for 90 days under **AI Agent › Results & indexing › Indexing**.

**Limits.** "Sent" means received, not indexed.

**Problem:** nothing is sent → site discouraged from indexing, environment is not `production`, WP-Cron is not running, or the key file is blocked by a firewall or a static file rule.

## 5.5 Crawl optimization (all off by default)

**What it does.** Removes output that few sites need, so crawlers spend less time on it.

| Group | Options |
|---|---|
| Head and headers | Shortlinks, REST links, RSD/WLW, oEmbed, generator, emoji scripts, X-Powered-By, pingback |
| Feeds | Global posts, comments, per-post comments, authors, categories, tags, custom taxonomies, post types, search, Atom/RDF |
| Addresses | `utm_*` moved behind `#`; unregistered parameters removed; `/search/term` to `?s=` |
| Search | Cut at the maximum length (default 50), remove emoji, remove spam patterns |
| robots.txt | See 5.2 |

**How to use it.** Turn on one group, save, test the site (shop, forms, newsletter links, search), then the next.

**Safety.** Address cleaning only affects visitors who are not logged in and only normal page requests. *Remove unregistered URL parameters* keeps WordPress, shop and ad parameters such as `add-to-cart`, filters, variations, the order `key`, `gclid`, `fbclid` and `utm_*` (since 1.0.2). Other plugins may use their own; allow them with the filter `seo_suite_allowed_query_vars`.

**Problems.** A form or app stopped working → turn off *Remove unregistered URL parameters* or *Block /wp-json/* first. Analytics shows no campaigns → the tool must read `utm_` from the part after `#`; otherwise turn that option off.

## 5.6 RSS

*Settings › RSS* adds text before or after each feed item. Variables: `%%POSTLINK%%`, `%%BLOGLINK%%`, `%%BLOGDESCLINK%%`, `%%AUTHORLINK%%`. By default a line with a link back is added, so copies of your posts name the original.

## 5.7 Headless endpoint (off by default)

**What it does.** `GET /wp-json/seo-suite/v1/head` returns title, description, canonical, robots, social data, schema and finished HTML. Also adds a `seo_suite` field to the normal REST answers of posts.

**Set up.** *Site features › REST API: head endpoint*.

**How to use it.** One of `?post_id=12`, `?term_id=3` or `?url=https://example.com/page/`.

**Safety.** Open without login, therefore it only answers for what any visitor may open; drafts, private posts and private taxonomies give "not found" (since 1.0.2).

## 5.8 Health check

*Tools › Health check* fetches the homepage, `robots.txt`, the sitemap and `llms.txt` and reports status, speed (over 1.5 s: warning, over 3 s: problem) and content: missing title or description, noindex on the homepage, an invalid sitemap, HTML in place of a text file. It changes nothing. If it cannot reach your site, the server may be unable to open its own address; test from outside.
