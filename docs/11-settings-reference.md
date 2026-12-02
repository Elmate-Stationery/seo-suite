# 11. Settings reference

[Documentation index](README.md) · Previous: [Competitors and content](10-competitors-and-content.md) · Next: [Developer reference](12-developer-reference.md) · Plain guide: [User guide: Settings](USER-GUIDE-SETTINGS.md)

Every setting with its default in version 1.2.0, taken from the plugin code. Press **Save changes** after editing. Variables for templates are listed in [Search appearance](02-search-appearance.md).

## 11.1 SEO Suite › Settings

### Site features

Turn tools on or off. Disabled features add no code to your site.

**When to change:** Leave on, unless another plugin does the same job or you do not need the feature.

| Setting | Default | Effect |
|---|---|---|
| SEO analysis | On | Real-time keyphrase and on-page checks with a red/orange/green score. |
| Readability analysis | On | Checks sentence length, passive voice, transition words and paragraph size. |
| Inclusive language analysis | Off | Flags wording that may exclude or offend parts of your audience. |
| Cornerstone content | On | Mark your most important pages and filter them in lists. |
| Text link counter | On | Counts internal links in and out of every post. |
| Internal link suggestions | On | Suggests related posts to link to while writing. |
| Insights | On | Shows prominent words and reading time in the editor. |
| XML sitemaps | On | Generates sitemaps for search engines. |
| Open Graph data | On | Adds Facebook and other social sharing meta tags. |
| X / Twitter card data | On | Adds card meta tags for X (Twitter). |
| Slack sharing | On | Shows author and reading time when a link is shared in Slack. |
| Schema.org structured data | On | Outputs a connected JSON-LD graph for every page. |
| Schema aggregation endpoint | Off | Publishes your combined schema map for AI agents. |
| llms.txt | On | Publishes a file that guides large language models through your site. |
| IndexNow | On | Pings supporting search engines when content changes. |
| REST API: head endpoint | Off | Exposes SEO head data through the REST API for headless sites. |
| Admin bar menu | On | Adds an SEO menu to the toolbar. |
| Task list | On | Shows recommended next steps on the dashboard. |

### Site basics

The basics search engines use to name and describe your site.

**When to change:** Once after installation. The separator changes every title, so choose it early.

| Setting | Default | Effect |
|---|---|---|
| Site name | (empty) | Leave empty to use the WordPress site title. |
| Alternate site name | (empty) | A shorter name or abbreviation people also use. |
| Title separator | - | Used between parts of the page title. |
| Generate a meta description when none is set | On | Uses the tagline, excerpt or the start of the content so every page has a description. |
| Force rewrite titles | Off | Only enable this if your theme does not support dynamic titles. |

### Site representation

Tell search engines who is behind this site. Used for schema and social sharing.

**When to change:** Once after installation, and when company details change. Fill in only what is true.

| Setting | Default | Effect |
|---|---|---|
| This site represents | An organization | Decides whether schema names an organization or a person as owner. |
| Organization name | (empty) | Used in schema. Needed for an organization. |
| Organization alternate name | (empty) | Printed in organization schema when filled in. |
| Organization logo URL | (empty) | Square image, at least 112 x 112 px. |
| Person (user ID) | 0 (none) | Used when the site represents a person. |
| Description | (empty) | Printed in organization schema when filled in. |
| Email | (empty) | Printed in organization schema when filled in. |
| Phone | (empty) | Printed in organization schema when filled in. |
| Legal name | (empty) | Printed in organization schema when filled in. |
| Founding date | (empty) | YYYY-MM-DD |
| Number of employees | (empty) | Printed in organization schema when filled in. |
| VAT ID | (empty) | Printed in organization schema when filled in. |
| Tax ID | (empty) | Printed in organization schema when filled in. |
| ISO 6523 code | (empty) | Printed in organization schema when filled in. |
| DUNS number | (empty) | Printed in organization schema when filled in. |
| LEI code | (empty) | Printed in organization schema when filled in. |
| NAICS code | (empty) | Printed in organization schema when filled in. |
| Default social image URL | (empty) | Used when a page has no image of its own. |
| X / Twitter card type | Summary with large image | Large image or small summary card. |
| X / Twitter username | (empty) | Without the @. |
| Facebook | (empty) | Profile address, used in schema. |
| Instagram | (empty) | Profile address, used in schema. |
| LinkedIn | (empty) | Profile address, used in schema. |
| YouTube | (empty) | Profile address, used in schema. |
| Pinterest | (empty) | Profile address, used in schema. |
| Wikipedia | (empty) | Profile address, used in schema. |
| Mastodon | (empty) | Profile address, used in schema. |
| Other profiles | (empty) | One URL per line. |

### Site connections

Verify your site with webmaster tools. Paste only the verification code, not the full tag.

**When to change:** When you verify the site with a service.

| Setting | Default | Effect |
|---|---|---|
| Google Search Console | (empty) | Verification code only. |
| Bing Webmaster Tools | (empty) | Verification code only. |
| Yandex Webmaster | (empty) | Verification code only. |
| Baidu Webmaster Tools | (empty) | Verification code only. |
| Pinterest | (empty) | Verification code only. |
| Ahrefs | (empty) | Verification code only. |

### Homepage

How your homepage appears in search and when shared.

**When to change:** When the homepage shows your latest posts. A static front page has its own SEO box.

| Setting | Default | Effect |
|---|---|---|
| SEO title | `%%sitename%% %%page%% %%sep%% %%sitedesc%%` | Variables such as %%sitename%%, %%sep%% and %%sitedesc%% are allowed. |
| Meta description | (empty) | Description of the homepage in search. |
| Social title | (empty) | Only for sharing; empty uses the SEO title. |
| Social description | (empty) | Only for sharing; empty uses the meta description. |
| Social image URL | (empty) | Empty uses the default social image. |

### Media pages

Attachment pages rarely have useful content of their own.

**When to change:** Leave on, unless attachment pages have real content.

| Setting | Default | Effect |
|---|---|---|
| Redirect attachment pages | On | Sends attachment pages to their parent page when it is published, otherwise to the file. |

### Author archives

Control the pages that list every post by an author.

**When to change:** Single-author sites can disable them; magazines keep them and fill the templates.

| Setting | Default | Effect |
|---|---|---|
| Disable author archives | Off | Recommended for single-author sites. |
| Hide author archives from search results | Off | Search engines will be told not to show this in results. |
| Hide authors without posts | On | Search engines will be told not to show this in results. |
| SEO title | `%%name%%, Author at %%sitename%% %%page%%` | Template for author pages. |
| Meta description | (empty) | Template for author pages. |

### Date archives

Control the pages that list posts by date.

**When to change:** Most sites leave them hidden.

| Setting | Default | Effect |
|---|---|---|
| Disable date archives | Off | Sends date archives to the homepage. |
| Hide date archives from search results | On | Search engines will be told not to show this in results. |
| SEO title | `%%date%% %%page%% %%sep%% %%sitename%%` | Template. |
| Meta description | (empty) | Template. |

### Format archives

Post format archives are usually duplicates of other pages.

**When to change:** Leave on unless your theme uses post formats.

| Setting | Default | Effect |
|---|---|---|
| Disable format archives | On | Sends format archives to the homepage. |

### Special pages

Titles for search results and 404 pages. These pages are never indexed.

**When to change:** Rarely.

| Setting | Default | Effect |
|---|---|---|
| Search page title | `You searched for %%searchphrase%% %%page%% %%sep%% %%sitename%%` | Template. |
| 404 page title | `Page not found %%sep%% %%sitename%%` | Template. |

### Breadcrumbs

Navigation trail shown to visitors and search engines.

**When to change:** When your theme shows the trail.

| Setting | Default | Effect |
|---|---|---|
| Enable breadcrumbs | On | Must be on for the breadcrumbs to appear. |
| Separator | » | Between two steps. |
| Anchor text for the homepage | Home | First step. |
| Prefix for the breadcrumb path | (empty) | Text before the trail. |
| Prefix for archive breadcrumbs | Archives for | Text shown in the trail. |
| Prefix for search page breadcrumbs | You searched for | Text shown in the trail. |
| Breadcrumb for 404 pages | Error 404: Page not found | Text shown in the trail. |
| Bold the last page | Off | Last step in bold. |
| Show the blog page in the trail | On | For blog posts, when a posts page is set. |

### RSS

Content added before or after every post in your feed. Helps credit you when content is scraped.

**When to change:** When you want a different credit line in feeds.

| Setting | Default | Effect |
|---|---|---|
| Content before each post | (empty) | Same variables as below. |
| Content after each post | `The post %%POSTLINK%% appeared first on %%BLOGLINK%%.` | Variables: %%POSTLINK%%, %%BLOGLINK%%, %%BLOGDESCLINK%%, %%AUTHORLINK%%. |

### Crawl optimization

Remove clutter so crawlers spend their time on content that matters.

**When to change:** Only with a reason, one group at a time. See [Technical SEO](05-technical-seo.md#55-crawl-optimization-all-off-by-default).

| Setting | Default | Effect |
|---|---|---|
| Remove shortlinks | Off | Does what its name says. |
| Remove REST API links from head | Off | Only the links in the head; the REST API keeps working. |
| Remove RSD / WLW links | Off | Does what its name says. |
| Remove oEmbed links | Off | Does what its name says. |
| Remove WordPress generator tag | Off | Does what its name says. |
| Remove emoji scripts | Off | Does what its name says. |
| Remove X-Powered-By header | Off | Does what its name says. |
| Remove pingback HTTP header | Off | Does what its name says. |
| Disable global post feed | Off | Does what its name says. |
| Disable global comment feed | Off | Does what its name says. |
| Disable per-post comment feeds | Off | Does what its name says. |
| Disable author feeds | Off | Does what its name says. |
| Disable category feeds | Off | Does what its name says. |
| Disable tag feeds | Off | Does what its name says. |
| Disable custom taxonomy feeds | Off | Does what its name says. |
| Disable post type feeds | Off | Does what its name says. |
| Disable search result feeds | Off | Does what its name says. |
| Disable Atom / RDF feeds | Off | Does what its name says. |
| Redirect utm_* tracking URLs to clean URLs | Off | `utm_` values move behind `#`. Leave off if your analytics cannot read them there. |
| Remove unregistered URL parameters | Off | Test shop, forms and newsletter links afterwards. |
| Filter internal search queries | Off | Switch for the search filters below. |
| Filter search queries containing emoji | Off | Does what its name says. |
| Filter search queries matching spam patterns | Off | Does what its name says. |
| Redirect pretty search URLs (/search/term) to ?s= | Off | Does what its name says. |
| Block internal search pages in robots.txt | Off | Does what its name says. |
| Block /wp-json/ in robots.txt | Off | May affect pages that load content through the REST API. |
| Block Google AdsBot | Off | Leave off if you use Google Ads. |
| Block CCBot | Off | Common Crawl, used for many AI trainings. |
| Block Google-Extended (AI training) | Off | Does not affect Google Search. |
| Block GPTBot (AI training) | Off | Training crawler; ChatGPT search uses OAI-SearchBot. |
| Maximum search query length | 50 | Longer search queries are cut or redirected. Allowed: 10–500. |

### Schema framework

Default structured data types. Each page can override these in the editor.

**When to change:** When most pages are of a special kind, for example news.

| Setting | Default | Effect |
|---|---|---|
| Default page type | WebPage | For pages without their own choice. |
| Default article type | Article | For posts without their own choice. |

### llms.txt

Guide large language models to the pages that describe your site best. Enable the file under Site features.

**When to change:** When you want to choose the pages yourself.

| Setting | Default | Effect |
|---|---|---|
| Write llms.txt as a static file | Off | The web server then serves the file without starting WordPress. Fastest option; the file is refreshed whenever content or these settings change. |
| Page selection | Automatic | Automatic, or only the pages below. |
| About us page ID | 0 (none) | Page number (ID) named in llms.txt. |
| Contact page ID | 0 (none) | Page number (ID) named in llms.txt. |
| Terms page ID | 0 (none) | Page number (ID) named in llms.txt. |
| Privacy policy page ID | 0 (none) | Page number (ID) named in llms.txt. |
| Shop page ID | 0 (none) | Page number (ID) named in llms.txt. |
| Other pages to include | (empty) | Page IDs, one per line. |

### XML sitemaps

Options for the sitemap at /sitemap_index.xml. Enable or disable it under Site features.

**When to change:** When files load slowly (lower the number) or something must be left out.

| Setting | Default | Effect |
|---|---|---|
| Maximum URLs per sitemap | 1000 | Search engines accept up to 50,000. Lower values load faster. Allowed: 50–5000. |
| Include images | On | Adds featured and in-content images to each URL. |
| Include author pages | Off | Only authors with published posts are listed. |
| Exclude posts by ID | (empty) | Comma-separated post or page IDs to keep out of the sitemap, for example 12, 48, 105. |
| Exclude terms by ID | (empty) | Comma-separated category, tag or custom term IDs to keep out of the sitemap. |

### Redirects

Behavior of the redirect manager and the 404 log.

**When to change:** Rarely. See [Redirects and links](06-redirects-and-links.md).

| Setting | Default | Effect |
|---|---|---|
| Create a redirect when a URL changes | On | Applies to posts, pages and terms that are already public. |
| Log 404 errors | On | Turn off on sites with very many 404s. |
| Keep 404 logs for (days) | 30 | Older rows are deleted daily. Allowed: 1–365. |
| Default redirect type | 301 Moved permanently | Preselected for new redirects. |

### Content types (each one)

**When to change:** set the template once; a value in the editor wins for that page.

| Setting | Default | Effect |
|---|---|---|
| SEO title template | `%%title%% %%page%% %%sep%% %%sitename%%` | Used when a page has no own value. |
| Meta description template | (empty) | Used when a page has no own value. |
| Hide from search results | Off | Also removes the content type from the XML sitemap. |
| Include in the XML sitemap | On | Turn off to keep this content type out of the sitemap while search engines may still index it. |
| Show SEO controls in the editor | On | Shows the SEO box. |
| Default page type | Default | Used when a page has no own value. |
| Default article type | Article (posts), None (others) | Used when a page has no own value. |
| Archive SEO title | `%%pt_plural%% Archive %%page%% %%sep%% %%sitename%%` | Only for types with an archive. |
| Archive meta description | (empty) | Only for types with an archive. |
| Hide the archive from search results | Off | Only for types with an archive. |

### Categories & tags (each taxonomy)

| Setting | Default | Effect |
|---|---|---|
| SEO title template | `%%term_title%% Archives %%page%% %%sep%% %%sitename%%` | Used when a term has no own value. |
| Meta description template | (empty) | Used when a term has no own value. |
| Hide from search results | Off (on for post formats) | Also removes the archives from the XML sitemap. |
| Include in the XML sitemap | On | Turn off to keep these archives out of the sitemap while search engines may still index them. |
| Show SEO controls on the term screen | On | Shows the SEO fields. |

### Integrations and tools (other screens)

| Setting | Where | Default |
|---|---|---|
| Elementor | SEO Suite › Integrations | On |
| WooCommerce | SEO Suite › Integrations | On |
| WPML | SEO Suite › Integrations | On |
| Advanced Custom Fields | SEO Suite › Integrations | On |
| Delete all data when the plugin is deleted | SEO Suite › Tools › Database & cleanup | Off |

## 11.2 AI Agent › Settings

Kept apart from the settings above and never part of exports. API keys: see [AI Agent setup](07-ai-agent-setup.md#73-connecting-it).

### Connection

Choose an AI provider. Keys are stored encrypted and are never included in settings exports.

**When to change:** When you change the AI service.

| Setting | Default | Effect |
|---|---|---|
| AI provider | Anthropic (Claude) | Which service writes the SEO text. Only the settings for the provider you pick are shown. |
| Model (Anthropic (Claude)) | claude-sonnet-5-5 | claude-sonnet-5-5 (best quality) or claude-haiku-5-5 (cheapest, good for bulk). |
| Model (OpenAI (ChatGPT)) | gpt-5-mini | A model ID from your OpenAI account, for example gpt-5-mini. |
| Model (Google (Gemini)) | gemini-2.5-flash | gemini-2.5-flash (fast, cheap) or gemini-2.5-pro (best quality). Key from aistudio.google.com. |
| Model (DeepSeek) | deepseek-chat | For example deepseek-chat. Very low cost. No web search. |
| Model (Mistral) | mistral-large-latest | For example mistral-large-latest. No web search. |
| Model (xAI (Grok)) | grok-4 | A Grok model ID from your xAI console. No web search here. |
| Model (OpenRouter (hundreds of models)) | openai/gpt-4o-mini | Any model ID from openrouter.ai/models, for example meta-llama/llama-3.3-70b-instruct. No web search here. |

### Automation

**When to change:** After some weeks of reviewing by hand.

| Setting | Default | Effect |
|---|---|---|
| Second provider | None | Asked once when the first one is down, out of credit or refuses the key. It needs its own saved key. Page text is then sent to that service too. |
| Cheaper model for simple fields | (empty) | A model of the selected provider for requests that only ask for alt text, social text or an excerpt, for example claude-haiku-5-5. Empty = the normal model. |
| Send background pages as a batch (Claude only) | Off | Half the price. Pages found by the site scan or sent together are answered within 24 hours instead of at once. Needs the background agent. |
| Run the agent automatically in the background | Off | Uses WP-Cron to work through the queue every few minutes. Off = only manual runs. Needs a daily or monthly budget below, saved by an administrator. |
| What happens with the AI results | Review first (recommended) | Review: you approve everything. Auto: SEO titles, descriptions, keyphrases and image alt text are applied by themselves when the field is empty or was written by the agent. Text written by a person, social texts, page titles, excerpts, product descriptions and FAQs always wait for your approval. You can always revert. |
| Queue new content when it is published | Off | Only works while the background agent is on. |
| Scan the whole site regularly for weak SEO | Off | Finds existing content that needs work and adds it to the queue (a full pass at most once a week). |
| Pages per background run | 1 | One after the other, in one run. Allowed: 1–10. |
| AI tasks at the same time | 1 | For the whole site: background work, buttons, drafts and chat together. 1 is recommended. Allowed: 1–3. |
| AI requests per day | 20 | Every attempt counts, also repeated ones. Background work stops at 80%. Days start at 00:00 UTC. Allowed: 1–5000; 0 counts as 20. |
| Budget per day in US dollars | 1 | The most a request may cost is reserved before it is sent. What does not fit is not sent. Empty = no daily budget. |
| Budget per month in US dollars | 10 | Counts AI requests, web search fees and keyword figures. Warning at 80%. Empty = no monthly budget. |
| Limit per task in US dollars | 0.25 | One page, one draft or one question. The highest possible cost counts, which is usually more than the real cost. Empty = no limit per task. |
| Web search fee in US dollars per 1,000 searches | (empty) | Only needed for other providers than Claude, whose fee is known. |
| Model prices | (empty) | Only needed for models the plugin does not know. One per line: model input output, in dollars per million tokens, for example: gpt-5-mini 0.25/2 |

### What the agent may change

**When to change:** Before the first scan.

| Setting | Default | Effect |
|---|---|---|
| Existing SEO text | Fill empty fields and fix ones that are too short / too long | Only empty fields; also too short or too long; or everything. |
| SEO title | On | May be suggested. |
| Meta description | On | May be suggested. |
| Focus keyphrase | On | May be suggested. |
| Social title and description (Open Graph) | Off | May be suggested. Always waits for approval, also in automatic mode. |
| Image alt text (featured, gallery and in-content images) | On | May be suggested. |
| Page / product title (H1) | Off | Changes what visitors see. Keep this on review. |
| Excerpt / product short description | Off | May be suggested; always reviewed. |
| AI image texts (Media Library) | Off | The AI looks at an image and suggests its title, alt text, caption and description. Nothing is saved until you accept it on the image. Needs a provider that can see images (Claude or OpenAI). |
| How images are sent for image texts | Send a resized copy (recommended) | A copy of at most 1024 pixels is read from this site and sent with the request; works on sites that are not public and costs fewer tokens. A link lets the provider download the image itself, so the site must be publicly reachable. |
| Product description (WooCommerce, classic editor content only) | Off | Block-editor, page-builder and shortcode content is never rewritten. |
| Content types the agent may work on | post, page, product | Only these types are scanned or queued. |

### Brand and language

**When to change:** Before the first scan, and when the business changes.

| Setting | Default | Effect |
|---|---|---|
| Output language | (empty) | Leave empty to write in the language of each page. Or type one, for example Bengali or English. |
| About the business | (empty) | One or two sentences. Helps the AI use the right vocabulary. |
| Target audience | (empty) | Who the texts are for. |
| Brand voice | (empty) | For example: friendly, professional, concise. |
| Words to avoid | (empty) | Comma-separated. |
| Learn from reviews | On | Shows the AI your latest corrections and reasons for rejecting as examples of style. |

### Content

Finding pages with little or no text, and writing drafts for them.

**When to change:** When the list marks too many or too few pages.

| Setting | Default | Effect |
|---|---|---|
| A post is short below this number of words | 300 | Only used to sort the list. Length alone does not make a page good. Allowed: 20–3000. |
| A page is short below | 150 | Allowed: 20–3000. |
| A product description is short below | 80 | Allowed: 20–3000. |
| A category description is short below | 50 | Allowed: 10–3000. |
| Pages that may receive new text per day | 5 | Publishing many AI-assisted texts at once can hurt a site. 0 = no limit. Allowed: 0–100. |
| Check links to other websites | Off | Asks a few linked websites per hour whether the page still exists. Off = only your own links are checked. |

### Advanced

**When to change:** Rarely.

| Setting | Default | Effect |
|---|---|---|
| Add the site name to SEO titles when it fits | On | Only when the title stays short enough. |
| Skip content that is set to noindex | On | Hidden pages are not sent to the AI. |
| Let the AI look at the images for alt text | Off | Sends image URLs to the provider. Needs a publicly reachable site and uses more tokens. |
| Allow web search in keyword research and competitor discovery | Off | Uses the provider's built-in web search tool. Each search costs a fee and makes the request longer. |
| Allow web search with Gemini | Off | Gemini can't be told a maximum number of searches. Ten are reserved per request, but more are possible. |
| Use Google autocomplete suggestions in keyword research | On | Calls Google's public suggestion endpoint from your server. |
| Maximum page text sent to the AI (characters) | 6000 | More text costs more tokens. Allowed: 1000–20000. |

### Search Console and external agents

Optional. Unlocks opportunity finder, content decay, cannibalization and title tests (Search Console) and the MCP endpoint for external agents.

**When to change:** When you connect Google or want e-mails, reports or outside agents.

| Setting | Default | Effect |
|---|---|---|
| Search Console property | (empty) | Exactly as shown in Search Console, for example sc-domain:example.com or https://www.example.com/. Add the service account e-mail below as a user with "Full" permission on that property (Restricted is enough for search figures, but not for index checks). |
| Index checks per day | 200 | Asks Google what it stores about your pages. Google allows 2,000 a day per property. 0 = off. Allowed: 0–1000. |
| E-mail address for alerts | (empty) | Leave empty for no e-mails. Separate several addresses with commas. |
| Alert summary | Weekly | Off (only urgent ones), daily or weekly. Needs an e-mail address. |
| Weekly results report | On | Made from stored figures, without AI. Also sent by e-mail when an address is entered above. |
| Monthly strategy report | On | Made from stored figures after each month. |
| Let the AI write a summary of the monthly report | Off | One request a month. It may only use the figures of the report. |
| Competitor changes explained by AI per day | 0 | Only changes rated high or critical, each once, and only the changed text is sent. 0 = only when you press the button. Allowed: 0–50. |
| Count clicks on links | Off | A small script counts clicks on links in your pages, per day and link. No cookies and nothing about the visitor is stored. Editors and browsers that ask not to be tracked are not counted. |
| Google Analytics property ID | (empty) | Optional. Digits only, for example 123456789. Add the service account below as a Viewer of that property. |
| Check AI search every week | Off | Asks your AI provider up to 10 of your questions with web search and notes whether your site was cited. Costs requests and search fees. |
| Keyword service: location code | (empty) | For DataForSEO, for example 2840 (United States) or 2050 (Bangladesh). |
| Keyword service: language code | (empty) | For example en or bn. |
| Keyword service: amount to reserve per request | 0.10 | In US dollars. Replaced by the real cost that the service reports. |
| Enable the agent (MCP) endpoint | Off | Lets an external AI agent read SEO data and propose changes. Proposals always wait in your review queue. Requires a user with SEO Suite manager rights and a WordPress Application Password. |
