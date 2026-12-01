# 4. Schema (structured data)

[Documentation index](README.md) · Previous: [Editor](03-editor.md) · Next: [Technical SEO](05-technical-seo.md)

## 4.1 What it does

Prints one JSON-LD graph per page. The parts refer to each other, so search engines see who publishes the site, which page this is, and what is on it.

| Part | When |
|---|---|
| `WebSite` with `SearchAction` | Every page |
| `Organization` or `Person` | Every page, from Site representation |
| `WebPage`, or the chosen page type | Every page. Lists and archives: `CollectionPage`; author: `ProfilePage`; search: `SearchResultsPage` |
| `ImageObject` | When the page has an image |
| `BreadcrumbList` | When a trail exists |
| `Article`, or the chosen article type, with author `Person` | Posts by default; other types when chosen |
| `FAQPage`, `HowTo` | When the plugin's FAQ or How-to block is on the page |
| `Product` with `Offer` and `AggregateRating` | WooCommerce products |

## 4.2 What you need to set up

1. *Settings › Site features › Schema.org structured data* (on by default).
2. *Settings › Site representation*: organization or person, name, logo (square, at least 112 × 112 px), social profiles, and any identification numbers that apply.
3. *Settings › Schema framework*: default page type and article type.
4. *Settings › Content types*: types per content type, where they differ.

## 4.3 How to use it

1. For one page, choose the types in the *Schema* tab of the editor. "Default" follows the settings.
2. For questions, add the **FAQ** block. For instructions, add the **How-to** block.
3. For products, fill in the WooCommerce fields; price, stock, SKU, image and rating are taken from there.

## 4.4 How it works inside

Order for a page type: value of the page, then of the content type, then of Schema framework. `None` as article type prints no article.

The **WooCommerce** integration adds name, description (short description first), SKU, image, price and currency, stock, and the rating when there are reviews. The seller is the organization or person from *Site representation*; if it is a person and none is chosen, no seller is printed. It also sets `og:type` to `product` with price and availability, and keeps cart, checkout and account pages out of search and the sitemap.

Developers can change the graph with the filter `seo_suite_schema_graph`.

## 4.5 Schema aggregation (off by default)

*Site features › Schema aggregation endpoint* publishes a map at `/schemamap.xml` that lists REST addresses (`/wp-json/seo-suite/v1/schema/{type}?page=1`) with the combined schema of your public content. Only useful for software that reads your whole catalogue. Everything in it is public anyway.

## 4.6 Safety and limits

- Product and FAQ text of password-protected pages is not printed (since 1.0.2).
- Schema makes a page eligible for rich results; Google decides. Google shows FAQ rich results only for a few sites and no longer shows How-to rich results in general.
- Do not choose a type that does not fit the page.
- No ratings, prices or facts are invented: empty fields are left out.
- A second schema plugin, or WooCommerce's own schema, can produce a second `Product`. Check with the Rich Results Test.

## 4.7 Checking that it works

1. Open the page, then admin bar › **Analyze this page › Rich Results Test** or **Schema Validator**.
2. Or look in the page source for `application/ld+json`.

| Problem | Reason |
|---|---|
| No schema | Feature off, or another plugin removed the output |
| Wrong organization | Site representation not filled in |
| Product without price | The product has no price in WooCommerce |
| Two products | Another plugin prints schema too |
