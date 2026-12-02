# Changelog

All versions of SEO Suite, newest first. The short version is in `readme.txt`; the manual is in [docs](docs/README.md).

**How to read it**

- *Added*, *Changed*, *Fixed*, *Security*, and *After updating* where you have something to do.
- Dates are the **dates of the Git commits**, not proven release dates. Git begins with 0.8.0; older versions come from `readme.txt` only and have no date.
- Versions not listed (for example 0.9.2, or 0.2 to 0.5) have no record; nothing was guessed. Versions without a commit of their own are named in the next one that has one.

## 1.3.0 – not committed yet

One switch for the whole AI Agent, and AI texts for images. Tests: 126, with 846 checks.

### Added

1. **The AI Agent On/Off switch** (AI Agent › Settings, at the top; also on the Dashboard). *Off* stops every AI request at once and all AI background work: the queue, new pages going into the queue, the site scan, the page list, category checks, link suggestions, competitor checks and their explanations, and external agents (MCP). Work in the queue is kept and continues when it is switched on. *On* does not lift a pause; each AI feature keeps its own switch. Who switched it and why is shown and kept in the audit log.
2. **AI image texts** (AI Agent › Settings › What the agent may change › *AI image texts*, off by default). The AI looks at an image and suggests a **title, alt text, caption and description**.
   - On the image's edit screen, the box *AI image texts* shows the current text and the suggestion side by side. Each suggestion can be edited, then **accepted** or **rejected**; or **Accept all** / **Reject all**. **Take back** brings back the earlier texts.
   - In the media window: **Suggest SEO texts**. In the Media Library list view: the bulk action **Suggest AI image texts (add to queue)**.
   - Suggestions also appear in the Review queue.
3. **Kept answers.** The answer for an image is stored with a fingerprint of the file and of the settings it depends on. Asking again for the same file shows it again at no cost. A replaced file or changed brand settings mean a new request. **Ask the AI again** sends a paid request on purpose, after a confirmation.
4. **How images are sent** (setting): a resized copy of at most 1024 pixels, read from the uploads folder (default; works on sites that are not public), or a link to the image.

### Safety

- Image texts are **never** saved by themselves, in any mode, and never by the background worker, *Apply safe changes* or a batch. A text someone changed after the suggestion is not overwritten unless they press **Accept anyway**.
- The AI is told to describe only what is visible, never to name or identify people, and to treat words in the image as content, not as instructions. A provider that cannot see images is refused instead of guessing from the file name.
- Images use the existing provider, budget, limits, queue and one-task-at-a-time rule. Every request is in the activity log; every suggestion request and every bulk order is in the audit log.
- Only people with AI rights (manage, review or bulk edit) who may edit the image see the box; only reviewers and managers can accept.

### Changed

- The old **Stop all AI requests** button is now the On/Off switch, with the same effect. Its messages now say "The AI Agent is switched off".

## 1.2.0 – not committed yet

AI credits are protected before a request is sent. Tests: 119, with 787 checks.

### Added

1. **Stop all AI requests** (AI Agent › Dashboard; since 1.3.0 the AI Agent On/Off switch). Checked right before every request, also repeats, batches and connection tests. Work in progress stops before its next request.
2. **Pause background work.** Saving settings does not lift it; only the button does.
3. **Cancel** for waiting pages, waiting drafts and an open batch.
4. **Running now** shows the task at work, since when, and for whom.
5. **Limits in US dollars** per day, per month and per task. The highest possible cost is reserved before sending and replaced by the real cost afterwards. Web search fees, batches and keyword figures count. Warning at 80%.
6. **An estimate** before a queue run, a bulk order and a draft.
7. Activity log: each attempt has its own line, with the state, the searches and the task. Database version 10.
8. **Publish at a set time** when approving a new post. The draft becomes a WordPress scheduled post. Only for a new page, only for someone who may publish it, 5 minutes to 1 year ahead in site time; the daily limit for new text also counts the posts scheduled for that day. **Take back** moves it to the trash before it is published.

### Fixed

- On sites with plain permalinks (`?p=123`), lists on the AI Agent screens, the review queue, redirects, the bulk editor and the editor box asked for broken addresses and stayed empty. Headless schema links on such sites are fixed too.

### Changed

9. **One AI task at a time**, for the whole site. *Before:* background work, buttons and drafts could run side by side. Up to three can be allowed.
10. **Automation needs a saved budget.** Until an administrator saves a budget per day or per month, nothing runs in the background.
11. **Defaults:** 20 requests a day (before 100), one page per run (before 3), *Queue new content when it is published* off, web search off. 0 requests a day no longer means "no limit"; it means 20.
12. **No repeat after a timeout or a server error.** The service may already have worked and charged. Only answers that certainly cost nothing (busy, 429, 503, 529) are repeated, once. A lost request is marked and waits for a person; its reserved amount stays counted.
13. **Drafts** use the same pause as the queue and at most three tries.
14. **A batch without a clear answer** is not sent again by itself.
15. **Connection tests** count, at most ten a day and one every 30 seconds.
16. **Weekly AI search checks and competitor explanations** pause the queue after service errors; the monthly report obeys the pause.
17. **Unknown prices are refused** when any limit in dollars is set. This also applies to the web search fee.
18. Requests above 150,000 bytes are refused, and no request follows a redirect.
19. Gemini web search has its own switch, off, because Gemini cannot be given a maximum number of searches.

### After updating

- Open AI Agent › Settings › Automation, check the limits and press **Save changes**. If the background agent was on without a monthly budget, it waits until you do.
- With OpenAI, Gemini, DeepSeek, Mistral, xAI or OpenRouter, enter the price of your model under *Model prices*. For web search also enter its fee.
- A saved daily request limit stays as it is; a saved 0 becomes 20.
- A long draft with a large model may need a higher *Limit per task*, for example 0.50.
- Switch web search on again if you use it and it was never saved as on.

## 1.1.0 – not committed yet

The documentation can be read inside WordPress. Tests: 85, with 561 checks; four tests are new.

### Added

1. **SEO Suite › Help.** Shows both user guides, all chapters and this changelog, with "On this page", previous and next, and a search over all sections. It reads the files in `docs`, so there is one text only, and it works without internet. Nothing is stored or sent.
2. **For everyone who can use SEO Suite**, also SEO Editors and Reviewers. The developer reference is for administrators (`manage_options`) and is left out of the menu, links and search for others.
3. **Help for this screen.** A link at the top of every SEO Suite and AI Agent screen opens the matching chapter.
4. Links to Help on the Support screen and beside the plugin on the Plugins screen.

### After updating

- Keep the `docs` folder and `CHANGELOG.md` when you pack the plugin as a ZIP. Without them Help says that the page is not installed.

## 1.0.3 – 2026-12-01

Eight corrections found while writing the documentation. Tests: 81, with 455 checks; three tests are new.

### Added

1. **Protect a page by hand.** *Before:* only through the REST API. *Now:* a button in the editor's AI panel and an action on the Content screen, for administrators. The list shows why a page is protected.

### Changed

2. **Social texts wait for approval.** *Before:* automatic mode also applied them when that field was on. *Now:* never without a person; the mode's text says so.
3. **Attachment pages.** The setting is now called "Redirect attachment pages" and says where visitors go. What it does is the same.

### Fixed

4. **Redirect export.** *Before:* `.htaccess` turned regex 451 into 410; Nginx turned 307 into 302 and 308 into 301; a folder was left out. *Now:* types are kept and the folder is included. Nginx rules also match with a trailing slash and other upper or lower case, line breaks are removed, and rules the server cannot express become comments.
5. **Seller in Product schema.** *Before:* always the organization. *Now:* the organization or person the site represents.
6. **Help at the Search Console key.** Now says that index checks need Full permission.
7. **readme.txt.** No longer mentions a local model.
8. **Network overview.** *Before:* at most 200 sites. *Now:* all, 100 per page.

### After updating

- If you use exported server rules with 307, 308 or 451, or in a subfolder, export them again.
- If you relied on social texts being applied by themselves: they are in the Review queue now.

## 1.0.2 – 2026-12-01

Sixteen fixes from a check of the whole plugin. Tests: 78, with 422 checks; five tests are new.

### Security

1. **Titles are escaped.** *Before:* the page title was printed without escaping, so a user with the Author role could put a script into it (high severity). *Now:* it is printed as text.
2. **Pages with a password stay private.** *Before:* their text could appear in descriptions, social tags, FAQ and Product schema and `llms.txt`. *Now:* it is not used.
3. **Headless endpoint shows only public content.** *Before:* `head?url=…?p=ID` could describe drafts, and answers of `/wp/v2/posts` could contain text of protected pages. *Now:* only what any visitor may open.
4. **Regex redirects cannot leave the site by accident.** *Before:* a rule such as `^/old/(.*)` to `/$1` could be used to send visitors to another website. *Now:* the visitor's address cannot change the target site.

### Fixed

5. **Robots rules of others are kept.** *Before:* a noindex set by WordPress or another plugin was removed. *Now:* it stays.
6. **Keyphrases in other scripts.** *Before:* keyphrases in Bengali and other scripts, or with quotes, were damaged, and backslashes were lost. *Now:* stored as entered.
7. **Very long titles and keyphrases.** *Before:* over 400 or 191 characters stopped the record in the index table. *Now:* only the copy in that table is shortened.
8. **Search with an apostrophe.** *Before:* endless redirect with search cleaning on. *Now:* works.
9. **WordPress in a subfolder.** *Before:* address cleaning doubled the folder (`/blog/blog/`). *Now:* it does not. (Checked in code and by unit test, not on a real subfolder site.)
10. **Remove unregistered URL parameters.** *Before:* also removed `add-to-cart`, `gclid`, the order key and others. *Now:* shop and ad parameters stay.
11. **Canonicals of later pages.** *Before:* pages of split posts and of the posts page pointed to page 1. *Now:* to themselves.
12. **Titles with `$`.** *Before:* with forced titles, `$10` was lost. *Now:* printed in full.
13. **Regex redirect targets.** *Before:* with a pattern not bound to the start, the rest of the address was kept, and patterns with `|` or `@` did not work. *Now:* the target replaces the whole address, as in the `.htaccess` export, and these patterns work. The link check uses the same rules.
14. **IndexNow.** *Before:* retries could stall and part of the queue was not sent. *Now:* the whole queue, at the planned time.
15. **AI search.** *Before:* one failing question stopped the others. *Now:* the others go on, and the failing one waits a week.
16. **Sitemaps.** *Before:* listed archives set to noindex, only the first author sitemap, and left out terms set to "index". *Now:* the same rules as the robots tag.

### After updating

- Open any admin page once (versions and caches are renewed).
- **Check regex redirects** whose pattern does not cover the whole address (13).
- Enter damaged keyphrases again (6).
- Clear page cache and CDN.

## 1.0.1 – 2026-12-01

### Changed

- New design of the AI Agent screens: search result now and as suggested, grouped menu, clearer dashboard, settings by section, better on phones and with a keyboard. Nothing else changed.

## 1.0.0 – 2026-12-01

### Added

- Editor: three title and description options with Google preview and checks; "Fix with AI"; a chat with changes to accept or ignore. Nothing is saved without you.
- Assistant: answers from stored figures only; figures not in the data are removed; steps wait for a click.
- Strategy notes for every AI text; learning from edits and rejections; suggested rules wait for approval.
- Batch service (half price), cheaper model for simple tasks, second provider. All off until chosen.
- Link clicks without cookies or personal data, and Google Analytics 4 sessions in reports. Off until chosen.
- AI search: which AI crawlers are blocked, and whether answers name your site, as dated single samples.

### Fixed

- Deleting the plugin with its data also removes stored access tokens.

## 0.12.0 – 2026-11-30

### Added

- Competitor changes explained by AI: only meaningful ones, each once, only the changed text, no figures that are not in the data.
- Weekly results report and monthly strategy report from stored figures, with e-mail; AI summary optional.
- Search volume, difficulty and positions from DataForSEO or an imported file, always with source and date, otherwise "No data".
- MCP: read-only tools for competitors, opportunities and reports.

## 0.11.0 – 2026-11-30

### Added

- Links screen: suggested links with reasons, without AI, added after approval and taken back exactly.
- Broken, removed, redirected and hidden link targets; checking other websites optional.
- Old links can be pointed to a new address after a page moved, with undo.

### Changed

- Links in categories, short descriptions and page builders are read too. Drafts and nofollow links no longer count.
- Menus, front page and shop pages are no longer named as orphans.

### After updating

- Links are read again in the background; counts may change for some time.

## 0.10.0 – 2026-11-30

### Added

- AI suggestions for categories from their real items, always for review; statements no item supports are named.
- Categories are checked again when their items change, without AI.
- The cause of lost clicks; harmful and harmless competition between pages told apart.
- One next step per page with its reason.

## 0.9.9 – 2026-11-30

Contains 0.9.7 and 0.9.8 in the same commit.

### Added

- Drafts from a brief: checked, shown as difference and preview, written only after approval, with undo. Existing text is never replaced; new pages are drafts.
- Checks before approval: same aim, overuse, numbers and claims without a fact, shared text, category claims.
- Role "SEO Reviewer".

## 0.9.8

### Added

- Keyword briefs with a source beside every suggestion, saved research and keyword sets, conflict check.

## 0.9.7

### Added

- Content list: word counts, empty, short and can't-be-judged pages, missing SEO fields, alternatives to writing. Counting never uses AI.

## 0.9.6 – 2026-11-30

Contains 0.9.4 and 0.9.5 in the same commit.

### Added

- Competitor products with confirmed price, sale and stock history; topics and phrases seen on pages (never search volume); internal links; shared list of opportunities.

## 0.9.5

### Added

- Competitor page changes with before and after, confirmed by two looks; filters for rotating text and template edits; alerts with severity and e-mail.

## 0.9.4

### Added

- Competitors: add, pause, archive, delete; sections and limits; a slow crawl that respects robots.txt and uses no AI.

## 0.9.3 – 2026-11-30

Contains 0.9.0 and 0.9.1 in the same commit.

### Added

- Index status from Google (URL Inspection), checked again after changes; alerts when a page drops out; IndexNow log with retry.
- Results: changes compared at 7, 14, 28, 56 and 90 days with unchanged pages; "Insufficient data" when there is too little.

### Changed

- Titles for testing wait in review instead of going live. Opening Search Console is logged as exactly that, never as proof of indexing.

## 0.9.1

### Added

- Protected pages, waiting times after a change, reason for applying anyway.
- Permanent change history, audit log, free checks after a change, one bundle of work per page, monthly budget, cost estimate.

## 0.9.0

### Added

- Daily Search Console import with 16 months of history, address variants and categories mapped, Google update dates.

### Changed

- The click curve comes from your own pages. Nothing is estimated from outside figures.

### After updating

- For index checks, make the service account a **Full** user in Search Console.

## 0.8.2 – 2026-11-30

Two further commits on the same day corrected its new unit tests.

### Security and safety

- Text you save while the AI works is never overwritten. Automatic mode only fills empty fields or replaces the agent's own text.
- Suggestions become out of date when a page is rewritten; cool-down after failures and reverts; never paid twice.
- Nothing is written from a title alone.

### Changed

- "Auto-apply everything" is gone: titles, excerpts, product descriptions and FAQs always wait.
- Research: no AI difficulty, word-count targets or unproven trends; sources shown; main content measured; robots.txt honoured; your website not revealed.
- IndexNow: a queue with retries that reads the answer, tells the real address, covers categories, and stays silent for typos and stock.
- Sitemap: real last-changed dates; cart, checkout, account and pages with another canonical are left out.

### Fixed

- Category SEO fields reach the index on the same save; drafts and trash no longer count as incoming links; word counts for Bengali, Hindi, Arabic, Chinese, Japanese, Thai and others.

### After updating

- Sites in "Auto-apply everything" are moved to "Auto-apply SEO fields".
- Links are refreshed once.

## 0.8.1 – 2026-11-30

### Added

- Automated tests (`php tests/run.php`).

### Security

- Keys are never stored without encryption. Keys stored as plain base64 by 0.8.0 are encrypted on first use.

### Fixed

- "Apply anyway" works on held-back suggestions, and revert restores the overwritten text.
- FAQ suggestions count as page text and are no longer published automatically.
- Alt text is also written to images inside the page when empty or old; hand-written alt text is kept; revert undoes it.
- Images sent to the AI are labelled; alt text is only requested for images the model can see.
- The queue pauses on key, billing, model and outage errors, with a Resume button.
- Two workers can no longer process the same page.
- Output limits match the model; cut-off and unreadable answers are asked again once, each counting toward the daily limit.

## 0.8.0 – 2026-11-30 (first commit, received as it was)

### Added

- AI SEO Agent: titles, descriptions, keyphrases, social text, alt text, excerpts and optional product descriptions.
- Review queue with approve, edit, reject and revert; optional automatic mode.
- Background work: site scan, queue, optimize on publish, daily limit.
- Keyword research and competitor page analysis; editor panel.
- Keys stored encrypted or as constants. (0.8.1 notes that 0.8.0 could store them as plain base64.)

## 0.7.0

### Added

- A meta description for every page when none is set (setting in Site basics).
- Health check; optional static `llms.txt`; one-click static `robots.txt`.

## 0.6.5

### Changed

- `llms.txt` is served early, works without flushing permalinks, returns a fast 404 when off, always starts with an H1, and is on by default.

## 0.6.4

### Changed

- Image analysis counts featured, product and gallery images with alt text. Reliable thumbnail detection in the classic editor and WooCommerce.

## 0.6.3

### Added

- The preview shows the featured image and updates live.

## 0.6.2

### Added

- Related and focus keyphrases show a green check for an exact match and an orange mark otherwise.

## 0.6.1

### Added

- Sitemap control per type, taxonomy, post, term and ID; author profile SEO fields.

### Fixed

- The sitemap cache refreshes when settings change.

## 0.6.0

- "All planned phases implemented." No further details are recorded.

## 0.1.0

- Foundation: installer, `seo_` tables, options, roles, settings UI.

---

**Open points** not fixed in 1.0.2: [Known limits](docs/13-troubleshooting.md#136-known-limits).
