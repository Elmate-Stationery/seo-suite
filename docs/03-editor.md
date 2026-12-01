# 3. Editor

[Documentation index](README.md) · Previous: [Search appearance](02-search-appearance.md) · Next: [Schema](04-schema.md)

## 3.1 The SEO box

**What it does.** Adds a box to the editor of posts, pages, products and other public content types. It works in the block editor and the classic editor.

**What you need to set up.** *Settings › Content types › Show SEO controls in the editor* (on by default). Turn checks on or off under *Settings › Site features*.

| Tab | Fields |
|---|---|
| **SEO** | Focus keyphrase, synonyms, up to four related keyphrases, preview (mobile/desktop), SEO title, meta description, cornerstone content. Below: SEO analysis, Readability, Inclusive language, Insights |
| **Advanced** | Show in search results, exclude from sitemap, nofollow, noarchive, noimageindex, nosnippet, breadcrumbs title, canonical URL, primary category. Needs `seo_edit_advanced_meta` |
| **Schema** | Page type and article type of this page |
| **Social** | Title, description and image for Facebook/Open Graph and for X |

With an AI provider connected there is also the AI panel, described in [AI features](08-ai-agent-features.md).

**How to use it**

1. Enter the **focus keyphrase**: the words people would search to find this page. One phrase per page, and a different one for each page.
2. Write the **SEO title** (the bar shows whether it fits) and the **meta description** (up to 156 characters). Empty fields use the template.
3. Look at the **preview**. It includes the featured or product image.
4. Work through the red and orange points in the analysis.
5. Press **Update** or **Publish**. Nothing is stored before that.

**How it works inside.** The analysis runs in your browser and uses no AI. Scores and fields are stored with the page (`_seo_…`) and copied into the plugin's index table when the page is saved.

**Safety and limits.** The score says whether the text follows rules. It does not measure quality and does not predict rankings. The text of Elementor and ACF fields is included while their integration is on; other page builders may be read incompletely.

**Problem:** no box appears → the content type is switched off, or your role may not edit the page.

## 3.2 SEO checks

| Check | Looks for |
|---|---|
| Keyphrase set, and its length | One phrase, up to four words |
| Keyphrase in introduction, title, description, address, subheadings | It is present where readers expect it |
| Keyphrase density | Neither missing nor repeated too often |
| Previously used keyphrase | No other page has the same one |
| Text length | Enough text |
| Meta description length, SEO title width | Fits the search result |
| Internal and outbound links | At least one that works for readers |
| Single title | Only one H1 |
| Images | Keyphrase in alt text; featured, product and gallery images count too |

**Cornerstone content** marks your most important pages. You can filter by it, and the AI Agent treats these pages as important.

**Related keyphrases** show a green check for an exact match in the text and an orange mark otherwise. Since 1.0.2, phrases in other scripts (for example Bengali) and with quotes are stored correctly; phrases damaged earlier must be typed in again.

## 3.3 Readability

Sentence length (more than 20 words in at most 25% of sentences), paragraph length, subheadings (about every 300 words), passive voice (at most 10%), transition words, sentences that start alike, and Flesch reading ease. Language-dependent checks are most reliable for English.

**Inclusive language** is off by default (*Site features*). It points out wording that may exclude people and suggests alternatives.

**Insights** shows prominent words and reading time.

## 3.4 Link suggestions while writing

*Internal link suggestions* lists related pages while you write, by comparing prominent words. Run "SEO data indexing" once so that older pages are known. Broader link work is on the AI Agent [Links screen](06-redirects-and-links.md).

## 3.5 Categories, tags and users

- **Categories, tags, custom taxonomies:** open *Edit*. Fields: keyphrase, SEO title, description, breadcrumbs title, show in search, canonical, exclude from sitemap, social title, description and image. Switched per taxonomy with *Show SEO controls on the term screen*.
- **Users:** in the profile. Fields: SEO title and description of the author archive, show in search, social profiles (used in schema).

## 3.6 Post list: columns and filters

The lists of posts, pages and products have columns for SEO score, readability, inclusive language, SEO title, meta description, keyphrase and links (out / in). Filters: score, cornerstone, orphaned (no page links to it). Show or hide columns under *Screen Options*.

Link counts need *Text link counter* (on by default) and a finished indexing run.

## 3.7 Bulk editor

**What it does.** Edit SEO titles, descriptions and keyphrases of many pages in one table.

**Set up.** A role with `seo_bulk_edit`.

**How to use it**

1. Open **SEO Suite › Bulk editor**.
2. Choose the content type and search.
3. Type the new values. **The row saves itself** shortly after you stop typing: ✓ means saved, ! means not saved (point at it for the reason).

**Limits.** Each row is checked: you can only change pages you may edit. There is no undo here; changed values are part of the normal page fields.

## 3.8 Blocks

All are in the block category *SEO Suite*.

| Block | Purpose | Schema |
|---|---|---|
| FAQ (`seo-suite/faq-block`) | Questions and answers | `FAQPage` |
| How-to (`seo-suite/how-to-block`) | Steps with optional time needed | `HowTo` |
| Breadcrumbs (`seo-suite/breadcrumbs`) | Navigation trail | from the graph |
| Siblings (`seo-suite/siblings`) | Pages with the same parent | – |
| Subpages (`seo-suite/subpages`) | Child pages | – |

In the classic editor use the shortcode `[seo_suite_breadcrumbs]`. If the plugin is removed, these dynamic blocks no longer show anything.

## 3.9 Admin bar

*SEO Suite* in the toolbar links to the settings. On a public page it also shows **Page SEO details** (title, description, robots, canonical as printed) and **Analyze this page** (Rich Results Test, PageSpeed, Schema Validator, Facebook debugger). Switch off with *Admin bar menu* under Site features.
