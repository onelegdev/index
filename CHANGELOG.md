# Release Notes

## [Unreleased](https://github.com/onelegdev/index/compare/v0.1.0...1.x)

- Render Markdown docs from a path source, with folder navigation, typed frontmatter, `docs.yaml` group labels and pinned links.
- Highlight code with Phiki in light and dark themes, with titles and highlighted lines.
- Add `::: tip` containers, heading anchors, a table of contents and a pager, rendered through the default kit.
- Render inside `layouts::app` or `components.layouts.app` when present, else a standalone layout with a prebuilt stylesheet.
- Register the package's `docs/` folder at `/docs` in the Testbench workbench, with live reload in local development.
- Serve several versions of a project from declared version folders, ordered with `composer/semver`, with latest at unversioned URLs.
- Give versions roles (latest, next, pre-release, maintained, unmaintained) with banners, `noindex` for unmaintained versions, and `latest`, `next` and custom aliases.
- Add a version menu that keeps the reader on the same page, following `redirect_from`.
- Fill `{{version}}` in links, redirect moved pages from `redirect_from` and `docs.yaml` `redirects`, and check a `viewIndex` gate per project and version.
- Run Blade and Livewire examples from a version's `examples/` folder beside their source with `<x-index::example>`, and `blade +live` fences above theirs.
- Render `<x-…>` and `<livewire:…>` tags written in trusted Markdown as Blade, while all other text stays inert. Untrusted projects show examples as source.
- Import snippets and regions of files with `<<< path#region {lines}`, and show a `since` badge from frontmatter or `<x-index::since>`.
- Run the installed version's examples live, matching the project's `package` and its branch aliases. Show other versions as static snapshots stored by `php artisan index:snapshot`.
- Add `php artisan index:check`, which renders every page and example, follows internal links and checks redirects.
- Render every semantic component through the project's kit, after an app override in `views/vendor/index/overrides`, falling back to the default kit.
- Add a Flux kit, using Flux Pro's accordion when it is installed and the default kit for components Flux has no counterpart for.
- Add `php artisan index:kit {name}`, which scaffolds a kit with every component stubbed.
- Add props playgrounds: `<x-index::playground file="button" />` renders a component with controls for the props declared in `examples/button.yaml`, and shows its props and default usage where the version isn't installed.
- Add search with a ⌘K dialog. Each version's pages are split at their headings into an index kept in the cache store, searched by a `local` driver or a `SearchDriver` of your own.
- Add `php artisan index:cache` and `index:clear`, which build and clear search indexes and run with `optimize` and `optimize:clear`.
- Serve a Markdown twin of every page at its URL plus `.md` and for `Accept: text/markdown`, with examples as their source, and `llms.txt` and `llms-full.txt` per version.
- Add page actions to copy a page as Markdown or open it in Claude or ChatGPT.
- Add canonical URLs that point at the latest page, `Link` headers, and a sitemap per project.
- Keep the Flux Pro accordion view out of the `index` view namespace, so `php artisan view:cache` works without Flux Pro.


## [v0.1.0](https://github.com/onelegdev/index/compare/...v0.1.0) - 202x-xx-xx

Initial pre-release.
