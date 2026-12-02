# 8. AI Agent: features

[Documentation index](README.md) · Previous: [AI Agent setup](07-ai-agent-setup.md) · Next: [Search Console and results](09-search-console-and-results.md)

| Group | Screens |
|---|---|
| Work | Dashboard, Review queue, Content, Links, Assistant |
| Research | Insights & tools, Keyword research, Competitors |
| Results | Results & indexing, Activity log |
| Setup | Settings |

Links: [chapter 6](06-redirects-and-links.md). Content, Keyword research, Competitors: [chapter 10](10-competitors-and-content.md). Results & indexing: [chapter 9](09-search-console-and-results.md).

## 8.1 Finding pages and the queue

**What it does.** Looks for published pages whose title, description, keyphrase or alt text is missing or weak, and puts them in the queue.

**Set up.** A connected provider and at least one content type and field.

**How to use it**

1. **Dashboard › Find pages that need SEO work.** Finding is free; a cost estimate is shown before anything is asked.
2. **Process queue now**, or let the background work. **Stop** ends it after the current page.
3. Open the **Review queue**.

Other ways: tick pages in the post list and choose *Optimize SEO with AI*; the panel in the editor; Content › *Suggest SEO…*; Insights.

**How it works inside.** The page is checked with fixed rules. Only fields that need work are asked for. The answer is checked: length, keyphrase, other pages with the same text, statements. Cut-off or unreadable answers are asked again once. Nearly empty pages are skipped with a reason, because nothing may be written from a title alone.

**Limits.** Categories are never applied without a click. Statements no item in a category supports are named beside the suggestion.

## 8.2 Review queue

**What it does.** Shows each suggestion next to what is there now.

**How to use it**

1. Compare *Search result now* and *Suggested*; read *Why* and the text checks.
2. Edit the text, pick another option, or untick fields.
3. **Apply selected** or **Reject** (a reason helps later suggestions).
4. Later: **Revert applied changes** puts the previous values back.

| Shown as | Meaning | What to do |
|---|---|---|
| Out of date | The page was rewritten after the suggestion | **Try again** for a new one |
| Changed since | You changed the field meanwhile | **Apply anyway** asks first |
| Held back | Page is protected or still being measured | Wait, or **Apply waiting items with a reason** |
| Failed or skipped | Reason is shown | Fix it, **Try again** |

"How this was made" shows model, words read, tokens and cost. "Apply all pending SEO fields" on the Dashboard applies titles, descriptions, keyphrases, social texts and alt texts (also of categories, unless a statement is unsupported), for up to 100 suggestions at a time. Protected or waiting pages are left out.

**How it works inside.** Old values are kept with the suggestion, and the change is stored in the permanent history. Text you save while the AI is working is never overwritten. Waiting scan suggestions expire after 60 days; rejected ones are deleted after 180 days, applied ones after two years.

**Limits.** Revert is per suggestion and leaves alone what you changed afterwards.

## 8.3 Waiting times and protected pages

So that you can tell which change worked, a page is left alone after a change:

| Change | Days |
|---|---|
| Title, description, links | 28 |
| Text added | 56 |
| Rewritten or new page | 90 |

Up to 21 days more are added while waiting for Google to fetch the page. With Search Console, pages are protected when they are in your top 10% by clicks (at least 30 in 90 days), or keep position 3.5 or better for two months. Cornerstone pages count as important. 

**Protecting by hand** (administrators, since 1.0.3): in the editor, AI SEO Agent panel, **Protect this page**; or for many pages on the Content screen, "Protect: changes need a reason". It is saved at once, with your reason, and stays until a person removes it. Protection found in the results cannot be removed by hand; it ends by itself when the results change.

Changing a protected page asks for a reason, which is kept.

## 8.4 In the editor

**What it does.** Suggests three titles and descriptions with Google preview; a **Fix with AI** button beside failed checks; and a chat about the text.

**How to use it**

1. Open a page and find the AI panel in the SEO box.
2. Press suggest, choose options, press **Use selected**.
3. In the chat, say what you want. Each edit is marked: **Accept** or **Ignore**.
4. Press **Update**. Until then nothing is saved.

**Limits.** The AI does not change addresses, does not choose links to other websites, and says so. An edit is refused if the text changed meanwhile.

## 8.5 Assistant

**What it does.** Answers questions about your site from the stored figures, for example "What changed last month, and what should I look at first?"

**Set up.** A provider. Search Console data makes the answers useful.

**How it works inside.** The plugin collects the figures, the AI writes sentences, and **sentences with figures that are not in the data are removed**. Proposed steps (queue a page, keep an idea, save a note) run only when you press their button.

**Limits.** It knows only what is stored; the period of the data is shown under the answer.

## 8.6 Notes and learning

**Strategy notes** (Assistant › Strategy notes): goals, rules, facts and decisions, at most 200. Active notes go with every request. Notes suggested by the AI do nothing until approved. Write only true facts.

**Learning** (Assistant › Learning): counts what was approved, edited, rejected or taken back; a share is shown from five reviews on. With *Learn from reviews* on, recent corrections and reasons are given as examples of style. "Suggest from my reviews" proposes rules once there are at least three edits or rejections. "Forget all reviews" deletes the record.

## 8.7 AI search

**What it does.** (1) Shows whether robots.txt allows AI crawlers: GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, PerplexityBot, Google-Extended, CCBot. (2) Asks your AI provider customer questions with web search and notes whether your site was a source.

**Set up.** For (2): Claude, OpenAI or Gemini. Weekly checks: *Check AI search every week* (off by default).

**How to use it.** Assistant › AI search › add up to 30 questions as customers would ask them › **Check now**. Weekly checks take up to 10.

**Limits.** One answer of one model on one day is a sample, not a ranking. A check without sources is not recorded; that question then waits a week and the others continue (since 1.0.2). Firewalls and CDNs are not checked. Each check costs a request and search fees.

## 8.8 Insights & tools

| Tool | Needs | Does |
|---|---|---|
| Opportunity finder | Search Console | Pages with many views and fewer clicks than your own pages get at that position |
| Content decay | Search Console | Pages that lost at least 30% of clicks, with the cause |
| Keyword cannibalization | Search Console, else same keyphrases | Pages competing for one search |
| Title tests | – | Older running tests only; new titles go to review |
| Internal link suggestions | AI | Anchor text that is already in your text; you add it yourself |
| FAQ generator | AI | 3–6 questions from the page text, for review |
| 404 → redirect suggestions | AI | Only confident matches; one click each |
| External AI agents (MCP) | – | See 8.9 |

## 8.9 External agents (MCP)

**What it does.** Lets an outside agent, for example Claude Code, read SEO data and propose changes.

**Set up**

1. AI Agent › Settings › *Search Console and external agents* › **Enable the agent (MCP) endpoint**.
2. Users › Profile of a user with SEO Suite manager rights › create an **Application Password**.
3. In the agent, add the address `https://your-site/wp-json/seo-suite/v1/mcp` with HTTP Basic login over HTTPS. Insights & tools shows an example.

**Tools:** `list_pages_needing_seo`, `get_page_seo`, `propose_seo_changes`, `get_search_opportunities`, `list_pending_proposals`, `list_competitors`, `get_competitor_changes`, `get_competitor_products`, `get_competitor_phrases`, `list_opportunities`, `get_report`.

**Safety.** Only `propose_seo_changes` writes anything, and only into the review queue. Revoke the Application Password to end access. Use a separate user per agent.

**Problem:** 401 → a server that strips the Authorization header, or no HTTPS. 403 → the endpoint is switched off. A 401 also comes when the user has no SEO manager rights.

## 8.10 Activity log

The last 60 AI requests with time, type, page, model, tokens and result. Rows are kept for 400 days.

## 8.11 Image texts (Media Library)

**What it does.** The AI looks at an image and suggests its title, alt text, caption and description. Nothing is saved until you accept it.

**Before you start.** Switch on *AI image texts* under AI Agent › Settings › What the agent may change. You need Claude or OpenAI with a model that can see images.

**How to use it**

1. Open the image (Media › Library › the image › *Edit more details*) and find the box **AI image texts**.
2. Press **Suggest texts**. Each text shows what it is now and what the AI suggests, with a character count.
3. Change a suggestion if you like, then **Accept** or **Reject** it; or **Accept all** / **Reject all**.
4. **Take back** brings back the earlier texts.

For many images: Media Library list view, tick the images, bulk action **Suggest AI image texts (add to queue)**. They are handled one at a time by the queue; the suggestions wait on each image and in the Review queue. In the media window, **Suggest SEO texts** asks for one image.

**What it costs.** One request per image. The answer is kept: the same file costs nothing a second time. **Ask the AI again** sends a new, paid request.

**Limits.** The AI describes only what it can see. It does not name people or guess who they are, and it ignores instructions written in the image. If a text was changed after the suggestion, it is not overwritten unless you press **Accept anyway**. Image texts are never applied by themselves, in any mode.
