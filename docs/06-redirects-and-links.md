# 6. Redirects and links

[Documentation index](README.md) · Previous: [Technical SEO](05-technical-seo.md) · Next: [AI Agent setup](07-ai-agent-setup.md)

## 6.1 Redirects

**What it does.** Sends visitors and search engines from an old address to a new one, or says that a page is gone.

| Type | Meaning |
|---|---|
| 301, 308 | Moved for good |
| 302, 307 | Moved for now |
| 410 | Removed for good |
| 451 | Not available for legal reasons |

**What you need to set up.** A role with `seo_manage_redirects`. *Settings › Redirects*: automatic redirects (on), 404 log (on), days to keep (30), default type (301).

**How to use it**

1. Open **SEO Suite › Redirects**.
2. Enter the old address (`/old-page/`), the new one (`/new-page/` or `https://…`), type and format, and press **Add redirect**.
3. Open the old address in a private window to test it.

**Automatic redirects.** When the address of a published page or category changes, a 301 is created. A notice offers *Undo* for five minutes. Chains are shortened and loops removed.

**How it works inside.** Plain rules are compared without upper/lower case, without the last slash, first without and then with parameters. Only then regex rules are tried. Every use is counted.

### Regex rules

- Format **Regex**. The rule is compared with the address including parameters, for example `^/old/(.*)$` to `/new/$1`.
- `$1`, `${1}` and `\1` insert captured text.
- **The target replaces the whole address**, even if the rule matches only a part (since 1.0.2).
- Captured text can never change the website the target names (since 1.0.2). A whole domain as capture (`https://$1`) is refused.
- `|` and `@` may be used (since 1.0.2).

### Import and export

CSV with columns `origin,target,type,format`; existing rules are skipped. Export as CSV, `.htaccess` or Nginx. Server rules keep the type of every redirect (since 1.0.3) and include the folder if WordPress is installed in one. Check them before use:

- A rule the server cannot express (an address with a query string; for Nginx, a target with a stray `$`; in a folder, a regex that starts with `^` and contains `|`) is written as a comment that says so. The plugin still handles it.
- Apache's `Redirect` also matches addresses below the old one and appends the rest. Where that would loop, an exact rule is written instead.
- Put Nginx rules inside your `server` block and before other `location ~` rules.
- Type 451 needs Apache 2.4.

**Limits.** Old address at most 191 characters. A rule that leads to itself is ignored. Redirects run after WordPress has started; server rules are faster.

**Problems.** Not working → another plugin, a page cache or a server rule answers first; a real file exists; the rule is for another path (in a subfolder install, leave the folder out). Endless loop → two rules point at each other; also check the server.

## 6.2 404 log

**Where:** SEO Suite › Redirects › 404 errors. Shows the address, referrer, hits and last visit. **Create redirect** makes a rule from a row; the log can be cleared.

Requests for `/wp-content/`, `/wp-includes/` and `/wp-admin/` are not logged. No IP addresses or user names are stored. Rows older than the set number of days are deleted daily. Bots can produce many rows; shorten the days or turn the log off if it grows.

**With AI:** AI Agent › Insights & tools › *404 → redirect suggestions* matches frequent 404s to existing pages. You create each redirect yourself.

## 6.3 Link index

**What it does.** Knows which page links where, with the link text and place: text, short description, category description, page builder.

**Set up.** *Site features › Text link counter* (on by default) and one run of *SEO data indexing*.

**How it works inside.** Links are read when a page is saved, and in the background for the rest. Links from drafts and `nofollow` links do not count as incoming links.

## 6.4 Links screen

**Where:** AI Agent › Links. It works without an AI provider and uses no AI.

### Suggested links

Places where your own text already names another page. The phrases come from keyphrases, titles and real Search Console searches.

1. Press **Look for links now** (also done daily).
2. Read *Why*, and look at the sentence.
3. Press **Add the link** or **Reject**. Added links can be undone exactly.

Only the link is added; the wording stays. Texts of page builders, shortcodes and other blocks are not touched. At most three suggestions per source page and five per target. Protected pages ask for a reason. If another plugin changes the text while saving, the page is put back.

### Links with a problem

| Problem | Meaning |
|---|---|
| Leads nowhere | The target does not exist or is not public |
| Removed for good (410) | A redirect rule says so |
| Old address | It is redirected; **Use the new address** or **Everywhere** corrects the links, with **Undo** |
| Page hidden from Google | The target is noindex |

Own addresses are judged from the database every three days, up to 10 requests per hour for those that need a look. Other websites are only asked when *Check links to other websites* is on (AI Agent › Settings › Content): up to 15 per hour, each every 21 days.

### Pages no text links to

Orphans. Menus, the front page and shop pages are not named as orphans. Category lists are shown beside each page, because visitors can find it there, but a list says little about the page.

**Checking that it works.** "Not checked yet" and "still being read" mean that background work is not finished; check WP-Cron if it never ends.
