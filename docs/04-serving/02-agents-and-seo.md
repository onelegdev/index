---
description: Markdown pages, llms.txt and canonical URLs for agents and search engines.
---

# Agents and SEO

Each page is also available as Markdown, and each version has an `llms.txt`. Agents and LLM tools can then read the docs without parsing HTML. In this Markdown, examples, snippets and playgrounds appear as their source, so nothing runs.

## Markdown pages

Add `.md` to any page URL to get its Markdown. A home page uses `index.md`:

| Page | Markdown |
|---|---|
| `/docs/widgets/components/button` | `/docs/widgets/components/button.md` |
| `/docs/widgets/1.3.x/components/button` | `/docs/widgets/1.3.x/components/button.md` |
| `/docs/widgets` | `/docs/widgets/index.md` |

A page URL requested with `Accept: text/markdown` returns the same Markdown. The page's title becomes its first heading when the page has none, and `{{version}}` links are filled in for the page's version.

## llms.txt

Every version serves two files:

- `llms.txt` lists every page in sidebar order, with its description, linking to its Markdown. It also links to the `llms.txt` of the project's other versions.
- `llms-full.txt` contains every page in one file.

Latest serves both at the project's root, such as `/docs/widgets/llms.txt`. Other versions serve them below their label, such as `/docs/widgets/1.3.x/llms.txt`.

## Page actions

The top of each page has a Copy page button, which copies the page's Markdown, and a menu to view the Markdown or open the page in Claude or ChatGPT.

## Search engines

- **Canonical URLs.** A page in an older or upcoming version names the same page in latest, at its unversioned URL, as its canonical URL. Without such a page in latest, the page is its own canonical URL. The standalone layout adds a `<link rel="canonical">`, and every page also sends it in a `Link` header, so app layouts without a head stack are covered.
- **Sitemaps.** Each project serves `sitemap.xml` below its prefix, listing canonical URLs only. Unmaintained versions are left out.
- **noindex.** Pages, Markdown and `llms.txt` of unmaintained versions are sent with `X-Robots-Tag: noindex`.

Markdown, `llms.txt` and sitemaps ask the [`viewIndex` gate](/docs/getting-started/configuration#access) like pages do.
