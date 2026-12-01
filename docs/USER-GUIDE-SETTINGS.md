# User guide: plugin settings

For people who use SEO Suite. No technical knowledge needed. Every setting with its default is in the [Settings reference](11-settings-reference.md). For the AI see [User guide: AI Agent](USER-GUIDE-AI-AGENT.md).

## Before you start

- Open **SEO Suite** in the left WordPress menu.
- In Settings, a change counts only after **Save changes**.
- **Help for this screen**, at the top of every screen, opens the matching page of the help.
- If you are unsure, leave the default. The defaults suit most sites.
- After a change, look at your site in a private window. If you have a cache plugin, clear the cache.

## Where is what?

| Menu | What for |
|---|---|
| General | Overview, task list, first-time configuration |
| Settings | How your site appears in Google and when shared |
| Integrations | WooCommerce, Elementor, WPML, Advanced Custom Fields |
| Tools | Import, export, indexing, health check, files |
| Bulk editor | Many titles and descriptions in one table |
| Redirects | Sending old addresses to new ones, 404 log |
| AI Agent | Suggestions by AI |
| Support | System information for a report |
| Help | These pages, with a search |

## The 15-minute setup

1. **General › First-time configuration**: site name, organization or person, logo, social profiles. Finish with "Finish and index my content".
2. **Settings › Site basics**: choose the title separator (the sign between page title and site name).
3. **Settings › Site representation**: check name, logo, default social image.
4. **Settings › Site connections**: paste the code from Google Search Console, if you verify that way.
5. **Tools › Health check**: everything should be fine.
6. Open `your-site/sitemap_index.xml` and submit this address in Google Search Console.

Done. The rest is optional.

## The settings, one by one

| Section | In one sentence | What should I do? |
|---|---|---|
| Site features | Switches for whole functions | Leave as they are |
| Site basics | Site name, separator, automatic description | Choose the separator once |
| Site representation | Who is behind the site | Fill in what is true; leave the rest empty |
| Site connections | Codes that prove the site is yours | Paste only the code, not the whole tag |
| Homepage | Title and description of the homepage | Only needed if it shows the latest posts; otherwise edit the page itself |
| Content types | Patterns for posts, pages, products | Leave, or add a word that fits all of them |
| Categories & tags | Patterns for categories | Hide tags if you hardly use them |
| Media pages | Pages WordPress makes for every picture | Leave on |
| Author archives | Pages per author | Disable if only one person writes |
| Date archives | Pages per month or year | Leave hidden |
| Format archives | Pages for post formats | Leave on |
| Special pages | Titles for search and "not found" | Leave |
| Breadcrumbs | The trail "Home › Shop › Shoes" | Your theme must show it: use the block or `[seo_suite_breadcrumbs]` |
| RSS | Text in your feed | Leave |
| Crawl optimization | Removes things few sites need | **Leave off** unless an expert advises it |
| Schema framework | What kind of pages you have | Leave |
| llms.txt | A list of your pages for AI services | Leave on automatic |
| XML sitemaps | The list of your pages for search engines | Leave |
| Redirects | What happens when an address changes | Leave on |

### What the signs like `%%title%%` mean

They are placeholders: `%%title%%` becomes the page title, `%%sep%%` the separator, `%%sitename%%` the site name. Do not delete the percent signs. The whole list is in [Search appearance](02-search-appearance.md).

## Editing one page

Open the page and find the **SEO Suite** box.

1. **Focus keyphrase:** the words people would type to find this page. One idea per page.
2. **SEO title:** the blue line in Google. Clear and short enough not to be cut.
3. **Meta description:** one or two sentences telling what the visitor gets.
4. Look at the preview and the green, orange and red points. Orange is fine; never write worse text just for a green point.
5. **Update.**

| I want to… | Do this |
|---|---|
| hide a page from Google | Advanced › show in search results: No |
| use another picture when shared | Social tab |
| change many titles at once | Bulk editor (each row saves itself, there is no undo) |
| see which pages are weak | Columns in the post list |

## Common tasks

**I changed the address of a page.** A redirect is made by itself. Check it under Redirects.

**I deleted a page.** Add a redirect to the closest page: Redirects › old address › new address › 301. If nothing fits, use 410 (gone).

**I switch from another SEO plugin.** Make a backup, then Tools › Import from other plugins, compare some pages, then deactivate the old plugin. [Details](01-getting-started.md#15-importing-from-another-seo-plugin).

**I want the same settings on another site.** Tools › Import & export. Keys are not included.

**My colleague should only edit SEO texts.** Users › role "SEO Editor". Only approve: "SEO Reviewer".

## Settings to be careful with

| Setting | Why |
|---|---|
| Hide from search results (content type) | Takes **all** pages of that kind out of Google |
| WordPress › Settings › Reading › discourage search engines | Takes the whole site out |
| Crawl optimization › Remove unregistered URL parameters | Can break forms or a shop |
| Crawl optimization › feeds | Newsletters and apps may use feeds |
| Force rewrite titles | Only for old themes |
| File editor | A mistake in `.htaccess` can take the site offline |
| Delete all data when the plugin is deleted | Cannot be undone |

## Questions

**When will Google show my change?** Days to weeks. Saving does not inform Google; IndexNow informs Bing and others.

**Google shows another text.** Google may choose its own. Make yours fit the page.

**Is a green score a ranking?** No. It only says that the rules are followed.

**Something looks broken.** Undo your last change, clear the cache, then see [Troubleshooting](13-troubleshooting.md).
