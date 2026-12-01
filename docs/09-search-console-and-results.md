# 9. Search Console, results and reports

[Documentation index](README.md) · Previous: [AI Agent features](08-ai-agent-features.md) · Next: [Competitors and content](10-competitors-and-content.md)

None of this needs AI. Only the optional explanation of reports does.

## 9.1 Connecting Google Search Console

**What it does.** Reads clicks, impressions, click-through rate and position, and asks Google what it stores about your pages. Read-only; there is no Google login on your site.

**What you need to set up**

1. Your site is a verified property in [Google Search Console](https://search.google.com/search-console).
2. In the [Google Cloud console](https://console.cloud.google.com/) create a project and enable the **Google Search Console API**.
3. Under *IAM & Admin › Service accounts* create a service account. It needs no project role.
4. Under *Keys* create a key of type **JSON** and keep the file private.
5. In Search Console › *Settings › Users and permissions*, add the `client_email` from the file. **Full** is needed for index checks; **Restricted** is enough for figures only.
6. Open **AI Agent › Settings › Search Console and external agents**. Paste the whole JSON, and enter the property exactly as shown there: `sc-domain:example.com` or `https://www.example.com/`.
7. Save, then press **Insights & tools › Test Search Console connection**.

The JSON can also be put in `wp-config.php` as `SEO_SUITE_GSC_KEY`.

**How it works inside.** Once a day the new days are imported; older days up to 16 months are filled in step by step. Address variants are assigned to the right page or category. The expected click rate comes from your own pages, never from outside tables.

**Limits.** Google publishes the last days late, leaves out rare searches, and allows 2,000 index checks per property and day (setting *Index checks per day*, default 200).

| Problem | Reason |
|---|---|
| "service account JSON missing or OpenSSL unavailable" | Paste the complete file; enable OpenSSL |
| "Google refused the service account" | Deleted key, or wrong server time |
| No permission | `client_email` not added to this property, or another spelling of the property |
| Figures but no index status | The user is only Restricted: make it Full |
| No data | New property, or the import has not run yet: Results & indexing › **Import now** |

## 9.2 Connecting Google Analytics 4 (optional)

1. Enable the **Google Analytics Data API** in the same Cloud project.
2. In Analytics, add the same `client_email` as **Viewer** of the property.
3. Enter the **property ID** (digits only) in the same settings group.

Shows sessions, engaged sessions and key events from organic search in reports and under *Link clicks*. Nothing is added to your pages.

## 9.3 Results: did a change help?

**Where:** AI Agent › Results & indexing › Results.

**What it does.** Compares each applied change after 7, 14, 28, 56 and 90 days with the 28 and 56 days before, and with similar pages that were not changed.

**How to use it.** Nothing to start. Open a row for the numbers and the confidence. If a page did worse, an alert offers to look at it, and you can restore the old values.

| Verdict | Meaning |
|---|---|
| Improved / Declined | Clearly different from comparable unchanged pages |
| No clear change | Inside normal ups and downs |
| Insufficient data | Fewer than 100 clicks or 1,000 impressions, or no data stored |
| Inconclusive | Too few comparable pages (20 are needed), or something else changed too |

The final verdict is given at 56 days. A Google ranking update in the period lowers the confidence and is named.

**Limits.** This is evidence, not proof of cause. "Insufficient data" is the normal answer for pages with few visits.

## 9.4 Why clicks were lost

For pages with at least 20 clicks before and a drop of 30% or more: not indexed any more; the whole site lost; same fall a year ago; lower position; fewer searches at the same position; fewer clicks at the same position; or several small causes. Known changes and Google updates are listed beside it. Without last year's data, a seasonal fall cannot be ruled out, and this is said.

**Next step** on the Content screen uses fixed rules in a fixed order (index problem, wrong statements, wait, merge, refresh, title, watch, expand, write, links, fill, leave alone) and shows its reason.

## 9.5 Index status

**Where:** Results & indexing › Indexing; also in the editor and the dashboard widget.

**What it does.** Shows what Google reports: Indexed; Indexed under another address; Discovered, not indexed; Crawled, not indexed; Excluded by noindex; Blocked by robots.txt; Soft 404; Not found; Server or access error; Redirect; Duplicate; Unknown.

After a change the page is checked again after about 2, 5, 10 and 21 days, until Google has fetched it. Alerts: blocked though it should be indexable, dropped out in two checks in a row, important page not indexed for 21 days, canonical changed by Google.

**Limits.** Google describes its stored version, not the live page. **Opening Search Console or submitting an address is recorded as exactly that and is never proof of indexing.** The plugin cannot request indexing for you.

## 9.6 Alerts

**Where:** Results & indexing › Alerts. Sources: index, results, competitors, links, content. **Watch**, **Dismiss**, or **Mute this kind for 30 days**. Enter e-mail addresses under *E-mail address for alerts* and choose daily, weekly or only urgent. Urgent ones are collected for 15 minutes into one e-mail. No address means no e-mail.

## 9.7 Reports

A weekly results report and a monthly strategy report, made from stored figures after each week and month, both on by default. **Make last week / Make last month** makes them now. *Let the AI write a summary* (off) asks once a month; sentences with figures that are not in the report are removed.

## 9.8 Link clicks (off by default)

*Count clicks on links* adds a small script. It counts per day, page and target; no cookies, no IP address, nothing about the visitor. Editors, visitors who object to tracking, and visitors without JavaScript are not counted, so numbers are approximate. At most 2,000 new page/target pairs a day. "Delete all counts" removes them. Ask your data protection adviser whether your privacy notice should mention it.

## 9.9 History

- **Audit log:** who changed settings, keys, approvals and reverts. Kept for two years; keys themselves are not logged.
- **Google ranking updates:** dates from Google's public status page.
- **IndexNow log:** kept for 90 days.
- **Search Console data:** 16 months.
