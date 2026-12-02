# 13. Troubleshooting

[Documentation index](README.md) · Previous: [Developer reference](12-developer-reference.md)

## 13.1 First steps

1. **SEO Suite › Tools › Health check.**
2. Clear page cache and CDN, and look again while logged out.
3. Deactivate other SEO plugins: two print two sets of tags.
4. **Tools › Database & cleanup › Check and create missing tables** (deletes nothing).
5. Set `WP_DEBUG_LOG` and read the log if something fails without a message.

## 13.2 Search appearance

| Problem | Reason and answer |
|---|---|
| Google shows another title or description | Google may choose its own. Check the page source first |
| Two descriptions or canonicals | A second SEO plugin or the theme |
| The title does not change | Theme without dynamic titles: *Site basics › Force rewrite titles*; or cache |
| A page has noindex | Editor › Advanced; content type; archive setting; WordPress *Settings › Reading*; or another plugin (kept since 1.0.2) |
| Schema warnings | Fill in *Site representation*; recommended fields are optional |
| Wrong image when shared | The network has the old one cached; use its debugger |

## 13.3 Technical

| Problem | Reason and answer |
|---|---|
| Sitemap or `llms.txt` gives 404 | Feature off; save permalinks once; `llms.txt` also when the site is discouraged from indexing |
| robots.txt does not change | A real file exists |
| Redirect does not work | Cache; another rule wins; the address starts with the subfolder; regex does not match |
| Redirect goes to the wrong place after 1.0.2 | Regex targets replace the whole address now: [CHANGELOG](../CHANGELOG.md) |
| Shop or form broke | Turn off *Remove unregistered URL parameters* |
| IndexNow sends nothing | Not `production`, site hidden, WP-Cron, or key file blocked |

## 13.4 Background work

| Problem | Answer |
|---|---|
| Nothing happens by itself | WP-Cron is off or the site has no visitors: use a server cron job ([7.8](07-ai-agent-setup.md#78-the-background-worker)) |
| Queue paused | Read the notice, fix the cause, **Resume now** |
| The agent is on but does nothing | No budget was saved yet: Settings › Automation, enter it, **Save changes** |
| A row stays "processing" | Released after 30 minutes |
| No reports or e-mails | No address entered, or WordPress cannot send mail |

## 13.5 Messages of the AI Agent

| Message | Meaning |
|---|---|
| "Connect an AI provider first (AI Agent > Settings)." | No key for the selected provider |
| "The daily AI request limit (…) has been reached…" | Wait until tomorrow or raise it |
| "The rest of today's AI requests is kept for manual work." | Background stopped at 80%; normal |
| "Today's share for background work has been used." | That kind of work has used its part |
| "The price of the model … is not known, so the budget could not be kept…" | Enter the price under *Model prices* |
| "The price of a web search is not known…" | Enter the fee, or switch web search off |
| "The daily / monthly AI budget ($…) has no room for this request…" | The highest possible cost does not fit. Wait or raise it |
| "The rest of the AI budget is kept for manual work." | Background stopped at 80%; normal |
| "This task could cost $…, more than its limit…" | Raise *Limit per task* or use a cheaper model |
| "The AI Agent is switched off…" | An administrator switched it off: AI Agent › Settings › **Switch the AI Agent on** |
| "The chosen AI provider cannot look at images…" | For image texts choose Claude or OpenAI with a model that can see images |
| "This server cannot make a smaller copy of the image…" | Choose *Send a link to the image*, or ask your host for the GD or Imagick extension |
| "AI image texts are switched off…" | AI Agent › Settings › What the agent may change › *AI image texts* |
| "Background AI work is paused by an administrator." | Dashboard; only the button lifts it |
| "Another AI task is running…" | One task at a time. If a process crashed, the place is free again after a few minutes |
| "That was very quick…" | A few seconds between two requests of one person |
| "The answer got lost, but the service may have charged for it…" | Nothing is repeated by itself. Queue the page again if you want |
| "At most 10 connection tests a day…" | Tests are paid requests |
| "The AI answer could not be read. Try again." | Cut off or invalid, also after one repair |
| "The selected AI provider has no web search. Choose Claude, OpenAI or Gemini." | Change provider for this feature |
| "Search Console is not set up (service account JSON missing or OpenSSL unavailable)." | [9.1](09-search-console-and-results.md#91-connecting-google-search-console) |
| "The service account private key could not be used." | Incomplete or damaged JSON |
| "Google refused the service account." | Deleted key or wrong server clock |
| "Search Console is not connected." | Property or key missing |
| "The daily limit of index checks is used up." | Continues tomorrow |

"No data", "Insufficient data", "Cannot judge" and "Unknown" are not errors: the plugin has no reliable figure and does not invent one.

## 13.6 Known limits

Documented so that you can judge them. They are open in 1.2.0.

**Security and privacy, lower risk**

- The link check treats an address as your own by host name only, so a link with another port on the same host could be requested.
- Applying AI alt text does not check permission for that single image.
- Keyphrase check, bulk editor and AI review list can show titles of other people's drafts or private posts to some lower roles.
- Redirects exported as CSV are not cleaned of spreadsheet formulas. Do not open exports of foreign data blindly.
- The short-lived Google access token (up to an hour) is stored unencrypted.
- The 404 log is on by default and has no row limit; it is cleaned by age.

**Behaviour**

- If saving a page throws an error, the AI's apply step stays busy for the rest of that request.
- Undoing a merge is incomplete if unpublishing failed.
- A failed autocomplete request counts as "no results" for a day.
- On a site in `/blog`, an address such as `/bloggers` is treated as a path of the site.
- Categories can be protected by hand on the Content screen only.
- Editing a redirect can create a duplicate of another rule.
- Exported server rules do not match in every detail what the plugin does: see [Redirects](06-redirects-and-links.md).

**Multisite**

- Uninstalling with data deletion can remove user SEO fields that other sites use.
- Network deactivation clears scheduled jobs on one site only.

**Not tested:** real multisite networks, a site in a subfolder, and live requests to Google and the AI services. Those parts were checked in code and with stubs.

## 13.7 What the plugin cannot do

- Guarantee rankings or indexing, or request indexing at Google.
- Know search volume or difficulty without a connected source.
- Read pages that need JavaScript or a login.
- Write page-builder content (it can only be copied).
- Replace legal advice about cookies, competitors or AI texts.

## 13.8 Asking for help

Copy the system information from **SEO Suite › Support**. Note: plugin, WordPress and PHP version; the exact message; the address; what you did; whether it also happens with other plugins off. **Never send API keys or the service account file.**
