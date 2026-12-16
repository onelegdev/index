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


## [v0.1.0](https://github.com/onelegdev/index/compare/...v0.1.0) - 202x-xx-xx

Initial pre-release.
