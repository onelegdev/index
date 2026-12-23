---
title: Introduction
description: Rubric renders Markdown documentation inside your Laravel app.
---

# Rubric

Rubric is a documentation engine for Laravel. It renders Markdown docs inside a real Laravel app, in that app's own layout, with Livewire wherever a page needs to be interactive.

Write Markdown files in a folder, point Rubric at the folder, and every file becomes a page with a generated sidebar, a table of contents and highlighted code.

## What you get

- **Pages from files.** Folders become sidebar groups. Numeric prefixes such as `01-` set the order and never reach URLs.
- **Your layout.** Pages render inside your app's `layouts::app` when it exists, so the header, footer and signed-in state match the rest of the site. Without one, Rubric uses its own standalone layout.
- **Highlighted code.** Code blocks are highlighted on the server with [Phiki](https://phiki.dev), in a light and a dark theme.
- **Containers.** `::: tip` blocks render as callouts.
- **Versions.** Serve `0.x`, `1.3.x`, `2.x` and `3.0.0-beta.2` side by side, ordered as Composer orders them, with banners and a version menu that keeps the reader on the same page.
- **Live code.** Blade and Livewire examples run beside their source, props playgrounds let readers try a component, and older versions show static snapshots.
- **Kits.** Every component renders through a kit: the default Tailwind kit, Flux, or one of your own.
- **Search.** A ⌘K dialog searches the reader's version, with no service to run.
- **Agents.** Every page has a Markdown twin, every version an `llms.txt`, and an optional MCP server searches and reads them.
- **Many projects.** One docs site can serve many packages, published from their own repositories or pulled from git.
- **Live reload.** In local development a page reloads itself when you save a docs file.

## Next steps

Start with [installation](/docs/getting-started/installation), then read how [pages and navigation](/docs/writing-docs/pages-and-navigation) are generated. Package authors can [preview their docs in the workbench](/docs/getting-started/workbench-preview) and [deliver them to a docs site](/docs/serving/delivering-docs). Every command is listed under [commands](/docs/reference/commands).
