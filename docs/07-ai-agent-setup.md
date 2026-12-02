# 7. AI Agent: setup

[Documentation index](README.md) · Previous: [Redirects and links](06-redirects-and-links.md) · Next: [AI Agent features](08-ai-agent-features.md) · Plain guide: [User guide: AI Agent](USER-GUIDE-AI-AGENT.md)

## 7.1 What the AI Agent is

A part of SEO Suite that finds pages needing work, asks an AI service for suggestions, checks the answers, and shows them to you. **Nothing is published without approval**, except the SEO fields you explicitly allow in automatic mode (7.5).

Rules built into it:

- No invented search volume, keyword difficulty, rankings or Search Console figures. Missing data is shown as "No data".
- Fixed rules come first; AI is only asked where it is needed.
- Sending an address to IndexNow or opening Search Console is never called "indexed".
- Every applied change can be undone and is recorded.

**Without an AI key** you can still use: content list, briefs, link suggestions and link checks, competitor reading, Search Console results, index status, alerts, reports, 404 log.

## 7.2 Choosing a provider

| Provider | Default model | Web search | Looks at images | Key from |
|---|---|:-:|:-:|---|
| Anthropic (Claude) | `claude-sonnet-5-5` | yes | yes | Anthropic console |
| OpenAI (ChatGPT) | `gpt-5-mini` | yes | yes | OpenAI platform |
| Google (Gemini) | `gemini-2.5-flash` | yes | no | Google AI Studio |
| DeepSeek | `deepseek-chat` | no | no | DeepSeek platform |
| Mistral | `mistral-large-latest` | no | no | Mistral console |
| xAI (Grok) | `grok-4` | no | no | xAI console |
| OpenRouter | `openai/gpt-4o-mini` | no | no | openrouter.ai |

Model names change. If the service says a model does not exist, enter a current one. Chat subscriptions are not enough; you need an API account with credit.

Web search is needed for AI search checks, sourced news in keyword research, and letting the AI find competitor pages. Image viewing is needed for alt text from the picture itself.

## 7.3 Connecting it

1. Create an API key at the provider and set a spending limit there.
2. Open **SEO Suite › AI Agent › Settings › Connection**.
3. Choose the provider, paste the key, check the model.
4. Press **Save and test connection**.
5. Under *What the agent may change*, choose content types and fields.
6. Under *Brand and language*, describe the business in one or two true sentences.

### Keys in wp-config.php (recommended)

```php
define( 'SEO_SUITE_ANTHROPIC_KEY', '...' );
define( 'SEO_SUITE_OPENAI_KEY', '...' );
define( 'SEO_SUITE_GEMINI_KEY', '...' );
define( 'SEO_SUITE_DEEPSEEK_KEY', '...' );
define( 'SEO_SUITE_MISTRAL_KEY', '...' );
define( 'SEO_SUITE_XAI_KEY', '...' );
define( 'SEO_SUITE_OPENROUTER_KEY', '...' );
define( 'SEO_SUITE_GSC_KEY', '...' );        // service account JSON
define( 'SEO_SUITE_DATAFORSEO_KEY', 'login:password' );
```

A constant wins over a saved key. Saved keys are encrypted, never shown again, and never exported. Without OpenSSL a key is refused rather than stored in plain text. If the WordPress salts change, saved keys can no longer be read: enter them again.

## 7.4 What is sent to the provider

| Work | Sent |
|---|---|
| Suggestions | Page title, address, SEO fields, up to 6000 characters of text (adjustable), image names and alt texts, product or category facts, your brand settings and active notes, recent review examples when learning is on |
| Alt text with image viewing on | Image addresses |
| Image texts (Media Library) | A resized copy of the image (at most 1024 pixels), or its address if you choose that; the file name, its current texts, site name, business, audience, and the title and keyphrase of the published page it belongs to |
| Editor chat | The text in the editor and your message |
| Drafts | The brief, its facts, and facts of the page |
| Assistant | Your question and the stored figures needed for it |
| Competitor explanation | Only the changed text |
| AI search check | Only your question |

Not sent: visitors' data, orders, users, passwords, API keys of others. Only use content types you are allowed to share, and read the provider's terms. With a *Second provider* set, the text may go there too.

## 7.5 How much is automatic

| Setting | Meaning |
|---|---|
| *Run the agent automatically in the background* off (default) | Only what you start by hand. To switch it on, a budget per day or month must be saved |
| …on, mode **Review first** (default) | Suggestions are made in the background and all wait for you |
| …on, mode **Auto-apply SEO fields** | Title, description, keyphrase and alt text are applied when the field is empty or still holds the agent's own text. Everything else waits |
| *Queue new content when it is published* (off) | Adds it to the queue, if the background is on |
| *Scan the whole site regularly* (off) | A full pass at most once a week |
| *Existing SEO text* | Only empty; also too short or too long (default); rewrite everything |

Never automatic, in any mode: texts written by a person, social texts (since 1.0.3), page titles, excerpts, product descriptions, FAQs, categories, links, drafts, redirects, noindex, protected pages, and pages whose last change is still being measured.

## 7.6 Cost control

| Control | Where | Default |
|---|---|---|
| The AI Agent On/Off switch | Settings (top), also on the Dashboard | On |
| Pause background work | Dashboard | not pressed |
| AI tasks at the same time | Automation | 1 (at most 3) |
| AI requests per day | Automation | 20 (every attempt counts) |
| Budget per day | Automation | $1 |
| Budget per month | Automation | $10 |
| Limit per task | Automation | $0.25 |
| Connection tests | fixed | 10 a day |
| Model prices, web search fee | Automation | known for current Claude models; enter others yourself |
| Cheaper model for simple fields | Automation | empty |
| Batch (Claude only, half price, up to 24 hours) | Automation | off |
| Web search | Advanced | off; Gemini has its own switch |
| Competitor explanations per day | Search Console and external agents | 0 |
| AI summary of the monthly report | same | off |
| Weekly AI search checks | same | off |

- **Before** a request is sent, its highest possible cost is reserved. If it does not fit into the task, the day or the month, it is not sent. Afterwards the real cost replaces it. So a page is sometimes refused although it would have cost less.
- As long as any of these amounts is set, a model or web search without a known price is refused.
- At 80% of a limit you get a warning and background work stops; the rest is kept for people. Scans may use 40% of the daily requests, competitors 20%, reports 20%, AI search 10%.
- **Stop** works on everything before the next request. A request that has already been sent cannot be called back. It may take a few seconds to see that a task has ended.
- **Pause** holds only background work. Saving settings does not lift it.
- Waiting pages, waiting drafts and an open batch can be cancelled. Pages of a batch that are already finished are still delivered and charged.
- After a timeout or a server error nothing is repeated by itself. The reserved amount stays counted, because it may have been charged.
- Before a queue run, a bulk order and a draft, an estimate is shown. After enough earlier requests it also names the usual cost.
- Keyword figures (DataForSEO) count toward the budgets.
- All times are UTC.

Amounts are calculated from list prices. Your provider's bill decides, so also set a hard limit in your provider account.

**Switching the AI Agent off** stops every AI request at once, and all AI background work: the queue, the site scan, the page list, category checks, link suggestions and competitor checks. Work in the queue is kept and continues when it is switched on. Switching it on does not lift *Pause background work*.

## 7.7 Second provider (fallback)

*Automation › Second provider* is asked once when the first is down, out of credit or refuses the key. It needs its own saved key. Off by default.

## 7.8 The background worker

Runs every five minutes through WP-Cron while the agent is on, with *Pages per background run* (1) each. Key, billing, model or outage errors pause the queue instead of failing every page; outages are tried again later by themselves, for the rest fix the cause and press **Resume now**. A request that timed out is never repeated by itself, because it may already have been charged: the page is marked and waits for you.

If `DISABLE_WP_CRON` is set, or the site has few visitors, let the server call WordPress every five minutes:

```
*/5 * * * * wget -q -O - "https://example.com/wp-cron.php?doing_wp_cron" >/dev/null 2>&1
```

Only one request is made per page and reason. After a result a page rests: 30 days after applied, rejected or skipped, 7 after a failure, 90 after being taken back. A real rewrite of the page ends the wait.

## 7.9 Brand, notes and learning

*Brand and language*: output language (empty = language of the page), business, audience, voice, words to avoid. Notes and learning are described in [AI features](08-ai-agent-features.md#86-notes-and-learning).

## 7.10 Checking that it works

| Sign | Meaning |
|---|---|
| "Save and test connection" succeeds | Key and model are fine |
| Dashboard shows *Next run* | WP-Cron has a run planned |
| Activity log has rows | Requests are made; shows model, tokens and result |

| Problem | What to do |
|---|---|
| Key refused | Copy it again; check that the account has credit |
| Model not found | Enter a current model name |
| "The daily AI request limit … has been reached" | Wait, or raise it |
| "The price of the model … is not known" | Add a line under *Model prices* |
| Queue does not move | WP-Cron, or the queue is paused |
| Key is not saved | OpenSSL missing: use a constant |
| A page is never suggested | noindex, protected, resting, nearly empty, type not chosen, or the field is switched off |
