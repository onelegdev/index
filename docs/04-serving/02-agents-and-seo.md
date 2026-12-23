---
description: Markdown pages, llms.txt and canonical URLs for agents and search engines.
---

# Agents and SEO

Each page is also available as Markdown, and each version has an `llms.txt`. Agents and LLM tools can then read the docs without parsing HTML. In this Markdown, examples, snippets and playgrounds appear as their source, so nothing runs.

All of this works without configuration, except the [MCP server](#mcp-server), which you add yourself. Give every page a `description` in its frontmatter: `llms.txt` and search engines show it.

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

## MCP server

With [`laravel/mcp`](https://laravel.com/docs/mcp) installed, Rubric offers an MCP server that agents can connect to. It has two tools:

- `search-docs` searches one version of a project, latest unless the agent names another, and returns each matching section's page, heading, URL and the text around the match.
- `read-page` returns a page's Markdown, as its `.md` URL does, from the page's URL or its path below the project.

Rubric registers no route for it. Add it to `routes/ai.php`, over HTTP, locally for agents on the same machine, or both:

```php
use Laravel\Mcp\Facades\Mcp;
use Onelegdev\Rubric\Mcp\DocsServer;

Mcp::web('mcp/docs', DocsServer::class);
Mcp::local('docs', DocsServer::class);
```

The server's route runs none of the project's `middleware`, so add authentication or `throttle` to it yourself, such as `->middleware('auth:sanctum')`. Every call asks the [`viewRubric` gate](/docs/getting-started/configuration#access), and the tools list only the projects the reader may see. Searches count against the same `rubric-search` rate limiter as the search dialog.

## Search engines

- **Canonical URLs.** A page in an older or upcoming version names the same page in latest, at its unversioned URL, as its canonical URL. Without such a page in latest, the page is its own canonical URL. The standalone layout adds a `<link rel="canonical">`, and every page also sends it in a `Link` header, so app layouts without a head stack are covered.
- **Sitemaps.** Each project serves `sitemap.xml` below its prefix, listing canonical URLs only. Unmaintained versions are left out.
- **noindex.** Pages, Markdown and `llms.txt` of unmaintained versions are sent with `X-Robots-Tag: noindex`.

Markdown, `llms.txt` and sitemaps ask the [`viewRubric` gate](/docs/getting-started/configuration#access) like pages do.

## HTTP caching

Agents and crawlers fetch the same files again and again. Markdown, `llms.txt`, `llms-full.txt` and sitemaps send an `ETag` of their content, and a client that sends it back in `If-None-Match` gets `304 Not Modified` without the body. The gate is asked first, so a reader who has lost access gets `403`, not `304`.

These responses are `private`, unless the project's `middleware` sets other cache headers: `llms.txt` and sitemaps leave out versions the reader may not see, so a shared cache must not hand one reader's file to another. Pages send no `ETag`, because each render gives the page's Livewire components new ids. Livewire also sends every page that holds a component, and every page holds the search dialog, with `Cache-Control: no-store`.

Don't put pages behind a CDN or a `cache.headers:public` middleware. A page carries the reader's CSRF token and whatever the app's layout shows a signed-in reader, and search and playgrounds need the session: Livewire's update requests always run the `web` group and check that token. Pages are cached on the server instead, as described under [commands](/docs/reference/commands).
