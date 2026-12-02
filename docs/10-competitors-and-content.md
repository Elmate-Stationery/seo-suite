# 10. Competitors and content

[Documentation index](README.md) · Previous: [Search Console and results](09-search-console-and-results.md) · Next: [Settings reference](11-settings-reference.md)

## 10.1 Competitor watch

**Where:** AI Agent › Competitors.

**What it does.** Reads public pages of websites you choose, slowly and without AI, and reports real changes: pages, texts, prices, stock, topics.

**What you need to set up**

1. Check that reading the site is allowed by its terms.
2. WP-Cron must run.

**How to use it**

1. **Add a competitor:** domain, name, type (direct, indirect, content, marketplace), priority, category, how often to look for new pages (daily, weekly, monthly; default weekly), sections (one path per line, `-` leaves one out), page limit (default 2,000; 10–20,000), notes.
2. Wait for the first full look. Changes are reported only after it.
3. Read *Changes*; **Watch** important pages (read daily, one level higher).
4. Pause, archive or delete at any time. Deleting removes everything stored about it.

**How it works inside.** Pages are found through sitemaps, feeds, public product feeds and links. Every five minutes a few pages are read as `SEOSuiteBot`, with at least five seconds between requests to the same site. robots.txt and its delay are followed. A refusal leads to longer and longer waits (1 hour, 6 hours, 1 day, 1 week). Unchanged pages are read less often. **A change counts only when a second look confirms it** (after at least 20 minutes). Rotating text, counters and template edits are filtered out. Addresses inside your own network are refused.

**Safety and limits.** No logins, no evasion of blocks, no copying. Pages that need JavaScript are marked so. Your website's address is not sent in the requests.

| Tab | Shows |
|---|---|
| Changes | Before and after; *Explain with AI* (costs a request) |
| Pages | State, words, history; watch, check now |
| Products | Price as shown to an anonymous visitor, sale, stock; match with your own product |
| Phrases | Words used on their pages. **Observed use, not rankings and not search volume** |
| Opportunities | Ideas with evidence: create, improve, merge, monitor, price, link, category, gone |

Opportunities do nothing by themselves: **Approve**, **Make a brief** or **Ignore**.

**AI explanations.** *Competitor changes explained by AI per day* (default 0) only takes changes rated high or critical, each once, and sends only the changed text. Figures that are not in the data are removed.

| Problem | Reason |
|---|---|
| Blocked | The site refuses; it is tried again weekly |
| robots.txt forbids reading | Respected; nothing to do |
| Nothing after a day | WP-Cron, or the first look is not finished |
| "site structure changed" | Their template changed; changes are held back until text can be read |

## 10.2 Figures from outside

**What it does.** Shows search volume, difficulty and positions **only** when a connected service or an imported file delivered them, with source and date. Otherwise "No data".

| Way | Set up |
|---|---|
| DataForSEO | AI Agent › Settings: `login:password`, location code (for example 2840 United States, 2050 Bangladesh), language code. It charges per question and is only asked when you press a button |
| CSV file | Competitors › figures from outside: columns `keyword`, `volume`, `difficulty`, `position`; say where the figures come from and from which day |

A figure is not asked again for 30 days. It is always shown apart from observed phrases and from your own Search Console data.

## 10.3 Keyword research and competitor analysis

**Where:** AI Agent › Keyword research.

- **Keyword ideas:** real Google autocomplete queries plus AI ideas, each marked with its source. No volume, difficulty or ranking is shown, because these sources have none.
- **Competitor analysis:** reads up to three pages and compares title, description, headings, length of the main content and schema with yours. Leave the field empty to let the AI find pages (needs web search).

**Set up.** A provider; *Allow web search* is off by default, *Use Google autocomplete* is on. **Cost:** one request each, plus search fees.

## 10.4 Content list

**Where:** AI Agent › Content › Pages. Uses no AI.

**What it does.** Counts words of every page as visitors see it, and groups: Empty, Short, Needs improvement, Cannot judge, Excluded, OK. It also shows missing SEO fields and one **next step** with its reason.

**Set up.** *Settings › Content*: below how many words a post (300), page (150), product (80) or category (50) counts as short. This only sorts the list; length alone does not make a page good.

**Actions:** suggest SEO fields, leave out, protect or remove that protection (administrators), hide (noindex), merge with a redirect, move to trash, write a text. Merge and trash work on one page at a time; protected pages ask for a reason. Pages with a function (shop, posts page, privacy) cannot be removed here.

## 10.5 Keyword briefs and sets

A **brief** says what a text is for: working title, main keyphrase, up to five secondary phrases, related phrases, what searchers want, structure, instructions, and **facts**. The AI may use only these facts and those known from the page.

Every suggested phrase shows its source: you, Search Console, page text, your categories and products, autocomplete, competitor pages (use only), service, or AI idea (no data). If other pages already aim at the phrase, they are shown first. Chosen phrases can be saved as a **keyword set**.

## 10.6 Drafts

**What it does.** Writes a first text for an empty page, adds sections, or makes a new page.

**Set up.** A provider; `seo_review_content` to approve; *Pages that may receive new text per day* (default 5, 0 = no limit).

**How to use it**

1. Fill in the brief, especially the facts. **Save and start a draft.**
2. If asked, answer the questions only you can answer.
3. Read the draft. Edit sections, or **Let the AI rewrite this section**.
4. **Preview in the theme** and **Compare with the page now**.
5. Look at **Checks**. *Must be fixed* blocks; *Please confirm* needs your confirmation.
6. Approve:

| Button | Result |
|---|---|
| Approve and write to the page | Writes into an empty page or adds sections |
| Approve: create a WordPress draft | New page as a draft; **you** publish it |
| Approve and schedule | New post with **Publish at a set time** ticked: WordPress publishes it at that time |
| Approve for copying | For page builders: copy it yourself |

7. **Take back** restores the page as it was. For a scheduled post it moves the post to the trash, so it is not published.

**Publishing at a set time.** Only for a new page, and only if you may publish that kind of content. The time is site time (Settings › General), at least five minutes and at most a year ahead. You confirm the date before approval; afterwards you can change or cancel it in the WordPress editor until then. *Pages that may receive new text per day* also counts the posts scheduled for the same day. WordPress publishes through WP-Cron, so on a site with few visitors it can happen a little late. Nothing is published without a person approving that draft.

**How it works inside.** Checks, without AI: overuse of the phrase, other pages with the same aim, numbers and claims that are in none of your facts, text shared with your pages (30% and more blocks), other drafts or competitor pages, category claims against real products. They run again before approval.

**Safety and limits.** Existing text is never replaced. If the page changed meanwhile, approval is refused. If another plugin alters the old text on saving, the page is put back. At most 10 drafts can be started at once. Read every text: the checks find patterns, not every error.

## 10.7 Categories

The AI suggests title, description and keyphrase from the real items of a category, always for review. A category is checked again when its items change; texts that no longer fit, or say something no item supports, appear under Opportunities. This check uses no AI.

## 10.8 Internal links

See [Links screen](06-redirects-and-links.md#64-links-screen).
