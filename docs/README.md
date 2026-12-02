# SEO Suite documentation

Version 1.3.0 · WordPress 6.0+ · PHP 7.4+

SEO Suite is a WordPress plugin for titles, descriptions, schema, sitemaps, redirects and content checks, with an AI Agent that suggests improvements and waits for approval. It never invents search volume, difficulty, rankings or Google figures; where there is no reliable data it says so.

In WordPress you find all of this under **SEO Suite › Help**, with a search.

## Start here

| You are… | Read |
|---|---|
| using the plugin | [User guide: Settings](USER-GUIDE-SETTINGS.md) |
| using the AI | [User guide: AI Agent](USER-GUIDE-AI-AGENT.md) |
| installing it | [1. Getting started](01-getting-started.md) |
| a developer | [12. Developer reference](12-developer-reference.md) |
| looking for what changed | [CHANGELOG](../CHANGELOG.md) |
| stuck | [13. Troubleshooting](13-troubleshooting.md) |

## All chapters

| Chapter | Contents |
|---|---|
| [1. Getting started](01-getting-started.md) | Requirements, installing, updating, wizard, import, roles, multisite, uninstall |
| [2. Search appearance](02-search-appearance.md) | Titles, descriptions, variables, canonical, robots, social, breadcrumbs |
| [3. Editor](03-editor.md) | SEO box, analysis, categories, users, bulk editor |
| [4. Schema](04-schema.md) | Structured data, blocks, WooCommerce |
| [5. Technical SEO](05-technical-seo.md) | Sitemaps, robots.txt, llms.txt, IndexNow, crawl optimization, headless, health check |
| [6. Redirects and links](06-redirects-and-links.md) | Redirects, 404 log, link counts, Links screen |
| [7. AI Agent: setup](07-ai-agent-setup.md) | Providers, keys, automation, cost, privacy |
| [8. AI Agent: features](08-ai-agent-features.md) | Suggestions, review, chat, assistant, learning, AI search, MCP |
| [9. Search Console and results](09-search-console-and-results.md) | Google connection, results, indexing, alerts, reports |
| [10. Competitors and content](10-competitors-and-content.md) | Competitor watch, research, content list, briefs, drafts, categories |
| [11. Settings reference](11-settings-reference.md) | Every setting with default and effect |
| [12. Developer reference](12-developer-reference.md) | Structure, data, REST, hooks, jobs, tests |
| [13. Troubleshooting](13-troubleshooting.md) | Problems, messages, known limits |

## What works out of the box, and what needs setting up

| Feature | Default | Needs |
|---|---|---|
| Titles, meta tags, canonical, Open Graph, schema | On | Site representation filled in |
| SEO and readability analysis | On | – |
| Sitemaps, llms.txt | On | Readable permalinks |
| IndexNow | On | Public production site, WP-Cron |
| Redirects for changed addresses, 404 log | On | – |
| Breadcrumbs | On | Placing them in the theme |
| Crawl optimization, headless, schema aggregation | Off | Switching on and testing |
| Content list, links, briefs | Available | Roles; "Read more pages now" for counts |
| Search Console, results, index status | Off | Google service account |
| Google Analytics 4, link clicks | Off | Property ID / a switch |
| AI suggestions, assistant, drafts | Off | API key |
| AI in the background | Off | A switch, WP-Cron |
| Automatic mode for SEO fields | Off | Explicit choice |
| Competitor watch | Empty | Adding websites, WP-Cron |
| Search volume and difficulty | None | DataForSEO or a CSV file |
| E-mails | Off | An address |
| MCP endpoint | Off | A switch, Application Password |

## About these pages

They describe the code of 1.3.0. Names of buttons and settings are written as on screen. Update them together with the code ([12.9](12-developer-reference.md#129-releasing-a-version)).
