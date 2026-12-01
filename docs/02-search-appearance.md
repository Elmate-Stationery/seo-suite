# 2. Search appearance

[Documentation index](README.md) · Previous: [Getting started](01-getting-started.md) · Next: [Editor](03-editor.md)

Everything a search engine or social network reads in the `<head>` of your pages. All settings are under **SEO Suite › Settings**. Defaults are in the [settings reference](11-settings-reference.md).

## 2.1 Titles and meta descriptions

**What it does.** Prints one `<title>` and one meta description on every page. A value entered on the page wins; otherwise a template is used.

**What you need to set up**

1. *Site basics*: site name, separator.
2. *Homepage*, *Content types*, *Categories & tags*, *Author archives*, *Date archives*, *Special pages*: one template each.
3. Keep *Generate a meta description when none is set* on, unless you want pages without a description.

**How to use it**

1. Open **SEO Suite › Settings › Content types** and choose a type.
2. Edit *SEO title template* and *Meta description template*. Variables such as `%%title%%` are replaced per page.
3. Save.
4. For single pages, use the SEO box in the editor instead (see [Editor](03-editor.md)).

**How it works inside.** The order for a single page is:

| | Title | Description |
|---|---|---|
| 1 | SEO title of the page | Meta description of the page |
| 2 | Homepage setting, if it is the static front page | Homepage setting, if it is the static front page |
| 3 | Template of the content type | Template of the content type |
| 4 | – | If generating is on: excerpt, else the start of the text (or of Elementor/ACF text), else the tagline |

Categories use: own value, then template. Authors use: profile value, then template.

**Safety and limits**

- Titles are escaped when printed (since 1.0.2).
- Text of password-protected pages is never used for a description (since 1.0.2).
- Google may show another title or description than the one you set.
- *Force rewrite titles* is only for themes that print their own fixed `<title>`.

**Checking that it works.** Open the page while logged in and use **SEO Suite › Page SEO details** in the admin bar, or view the page source. Two `<title>` tags or two descriptions mean that the theme or another SEO plugin prints its own.

## 2.2 Variables

Type them in templates or in the SEO title and description of a page. Unknown variables become empty, and separators left over are removed.

| Variable | Becomes |
|---|---|
| `%%sitename%%` `%%sitedesc%%` `%%sep%%` | Site name, tagline, title separator |
| `%%title%%` `%%parent_title%%` | Title of the page, of its parent |
| `%%excerpt%%` `%%excerpt_only%%` | Excerpt or start of the text; only a handwritten excerpt |
| `%%category%%` `%%primary_category%%` `%%tag%%` | Categories, primary category, tags |
| `%%date%%` `%%modified%%` `%%post_year%%` `%%post_month%%` `%%post_day%%` | Dates of the page |
| `%%id%%` `%%pt_single%%` `%%pt_plural%%` | ID; name of the content type, singular and plural |
| `%%name%%` `%%userid%%` `%%user_description%%` | Author |
| `%%term_title%%` `%%term_description%%` `%%archive_title%%` | Category or archive |
| `%%searchphrase%%` | What the visitor searched for |
| `%%page%%` `%%pagenumber%%` `%%pagetotal%%` | "Page 2 of 5", the number, the total |
| `%%currentyear%%` `%%currentmonth%%` `%%currentday%%` `%%currentdate%%` `%%currenttime%%` | Today |
| `%%focuskw%%` | Focus keyphrase |
| `%%caption%%` | Caption of an attachment |
| `%%cf_NAME%%` | Custom field NAME |
| `%%ct_TAXONOMY%%` `%%ct_desc_TAXONOMY%%` | Terms of a custom taxonomy; description of the term |

## 2.3 Canonical address

**What it does.** Prints `rel="canonical"` so that search engines know which address counts.

**Set up.** Nothing. **How to use it.** To point to another address, enter it under *Advanced › Canonical URL* of the page, or on the category.

**How it works inside.** A page uses its own permalink without parameters. Later pages of archives, of the posts page and of posts split with `<!--nextpage-->` point to themselves (since 1.0.2). 404 and search pages have none.

**Limits.** A page with a foreign canonical is left out of the sitemap and of AI work. **Problem:** the wrong canonical usually comes from an old value in the Advanced tab or from a second SEO plugin.

## 2.4 Robots: what may be indexed

**What it does.** Prints the robots meta tag (`index`/`noindex`, `follow`/`nofollow`, `noarchive`, `noimageindex`, `nosnippet`).

**How it is decided**

| Page | Default | Change it with |
|---|---|---|
| Post, page, product | index | Content type › *Hide from search results*; or per page: *Advanced › Show in search results* |
| Category, tag | index; empty ones noindex | *Categories & tags*; or per term |
| Post format archive | noindex, and disabled | *Format archives* |
| Author archive | index; authors without posts noindex | *Author archives*; or per user profile |
| Date archive | noindex | *Date archives* |
| Content type archive | index | Content type › *Hide the archive from search results* |
| Search results, 404 | always noindex | – |
| Not published, or with password | always noindex | – |
| WooCommerce cart, checkout, account | noindex while the WooCommerce integration is on | Integrations |

A page set to "Yes" in *Show in search results* stays indexable even if its type is hidden.

**Rules of others are kept.** A `noindex`, `nofollow` or similar set by WordPress or another plugin is not removed (since 1.0.2).

**Also check** *Settings › Reading › Discourage search engines* in WordPress: while it is on, the whole site is hidden, the sitemap entry in robots.txt, llms.txt and IndexNow are off, and the Alert center warns you.

## 2.5 Social cards (Facebook, X, Slack)

**What it does.** Prints Open Graph and X/Twitter tags, plus author and reading time for Slack.

**What you need to set up**

1. *Site features*: Open Graph data, X / Twitter card data, Slack sharing (all on by default).
2. *Site representation*: default social image (1200 × 630 px recommended), X username, card type.

**How to use it.** In the editor, open the *Social* tab to set another title, description or image for one page. Empty fields use the SEO title, the meta description and the image.

**How the image is chosen.** Page: social image, then featured image, then the default image. For X: X image, then the Facebook image. Categories have their own social fields.

**Checking.** Admin bar › *Analyze this page* opens the Facebook debugger. Networks cache old cards; use their "scrape again" button.

## 2.6 Breadcrumbs

**What it does.** A navigation trail, and `BreadcrumbList` schema.

**Set up:** *Settings › Breadcrumbs* (on by default): separator, homepage text, prefixes, text for 404 pages, bold last item, blog page in the trail.

**How to use it.** Choose one:

- Block **SEO Suite › Breadcrumbs**
- Shortcode `[seo_suite_breadcrumbs]`
- In a theme file: `<?php if ( function_exists( 'seo_suite_breadcrumbs' ) ) { seo_suite_breadcrumbs(); } ?>`

**How it works inside.** Parent pages, or the primary category with its parents, form the trail. Choose the primary category in the Advanced tab; *Breadcrumbs title* shortens one item. Developers can change the trail with the filter `seo_suite_breadcrumb_trail`.

**Problem:** nothing is shown if breadcrumbs are off in the settings, or if the theme does not call them.

## 2.7 Archives and media pages

| Setting | Default | Effect |
|---|---|---|
| Media pages: *Redirect attachment pages to the file* | on | Visitors of an attachment page are sent to the page it was uploaded to, if that is published; otherwise to the file |
| Author archives: *Disable* | off | Author addresses redirect to the homepage. Use on sites with one author |
| Date archives: *Disable* | off | Date addresses redirect to the homepage |
| Format archives: *Disable* | on | Post format addresses redirect to the homepage |

## 2.8 Homepage, site owner and verification

- **Homepage:** title, description and social texts. They also apply to a static front page if that page has no values of its own.
- **Site representation:** organization or person, logo, contact data, identification numbers, profiles. Used in [schema](04-schema.md). Fill in only what is true; everything here is public in the page source.
- **Site connections:** verification codes for Google, Bing, Yandex, Baidu, Pinterest and Ahrefs. Paste only the code. The tag is printed on the homepage. This verifies ownership; the connection for figures is separate, see [Search Console](09-search-console-and-results.md).
