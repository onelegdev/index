# Release Notes

## [Unreleased](https://github.com/onelegdev/rubric/compare/v0.2.0...HEAD)

## [v0.2.0](https://github.com/onelegdev/rubric/compare/v0.1.0...v0.2.0) - 2026-12-23

Index is now called Rubric. The package is `onelegdev/rubric` and the namespace is `Onelegdev\Rubric`. This release renames the package and changes nothing else.

```bash
composer remove onelegdev/index
composer require onelegdev/rubric
```
### Breaking Changes

Everything named `index` is now named `rubric`. To upgrade an app from v0.1.0:

- **Config.** Rename `config/index.php` to `config/rubric.php`, and rename the `INDEX_*` env variables to `RUBRIC_*`, such as `RUBRIC_WEBHOOK_SECRET` and `RUBRIC_DISK`.
- **Commands.** Use `rubric:install`, `rubric:check`, `rubric:cache`, `rubric:clear`, `rubric:publish`, `rubric:pull`, `rubric:secret`, `rubric:snapshot` and `rubric:kit`.
- **Classes.** Use the `Rubric` class and facade and `RubricServiceProvider`.
- **Views and published files.** Views use the `rubric::` namespace, `<x-rubric::…>` components and `rubric-*` Livewire components. Translations are in `lang/en/rubric.php`. Republish with the `rubric`, `rubric-config`, `rubric-views`, `rubric-lang` or `rubric-assets` tags. Published files now go to `vendor/rubric`, and the stylesheet is at `vendor/rubric/rubric.css`.
- **Access and routes.** The gate is `viewRubric`, and routes are named `rubric.{project}.*`.
- **Push from CI.** Point CI at the new `/rubric/webhook` URL. The headers are now `X-Rubric-Event` and `X-Rubric-Signature`.
- **Bundles.** New bundles are stored under `rubric/`. Bundles already on a disk are under `index/`, so either move them or set `storage.path` to `index`.
- **Front-end hooks.** Custom CSS and JavaScript should use the `data-rubric-*` attributes, the `--rubric-offset` variable, the `rubric-anchor` class and the `rubric-search` and `rubric-tabs` events.
- **Boost.** The bundled skill is now `rubric-development`.

**Full Changelog**: https://github.com/onelegdev/rubric/compare/v0.1.0...v0.2.0

## [v0.1.0](https://github.com/onelegdev/rubric/compare/bd72bdb09467b8791c17d11c454d4af0d4b39fef...v0.1.0) - 2026-12-22

The first release of Index, a documentation engine for Laravel. It renders Markdown docs inside your Laravel app, in your app's own layout, with live Blade and Livewire examples.

```bash
composer require onelegdev/index
php artisan index:install
```
Index requires PHP 8.3 or later, Laravel 12 or 13 and Livewire 4. PHP 8.6 requires Laravel 13.

Until 1.0, a minor release may contain breaking changes. `^0.1` keeps you on 0.1.x.

### Writing docs

- **Pages from files.** Folders become the sidebar, numeric prefixes set the order, and frontmatter is validated. Group pages under collapsible headings or tabs, and redirect pages that have moved.
- **Markdown.** Code is highlighted on the server in a light and a dark theme. Callouts, collapsible details and code groups are written as `:::` containers, and Blade syntax in your text stays text.
- **Components.** Tabs, cards, link cards, steps, file trees, tables and breadcrumbs.
- **Live code.** Blade and Livewire examples run beside their source, snippets are imported from files, and props playgrounds let readers try a component.
- **Versions.** Serve several versions side by side, in Composer's order, with banners, aliases and a menu that keeps the reader on the same page. Versions that aren't installed show static snapshots of their examples.

### Your app's look

- **Layout.** Pages render inside your app's layout when it has one, or in a standalone layout with a prebuilt stylesheet. `index:install` checks your layout and prints the line your Tailwind build needs.
- **Kits.** Use the default Tailwind kit, the Flux kit, or your own, scaffolded with `index:kit`. You can also override a single component.

### Search, agents and SEO

- **Search.** A ⌘K dialog searches the version the reader is on, with no service to run. You can replace the driver with your own.
- **Agents.** Every page is available as Markdown, and every version has `llms.txt` and `llms-full.txt`. With `laravel/mcp` installed, an optional MCP server lets agents search and read the docs.
- **SEO.** Canonical URLs point at the latest version, each project has a sitemap, and unmaintained versions are marked `noindex`.

### Docs sites

- **Many projects.** One app can serve the docs of many packages, each with its own versions, kit and access rules through a `viewIndex` gate.
- **Push.** `index:publish` sends a package's docs from its CI to a signed webhook or straight into a bucket, one version at a time or every version folder at once.
- **Secrets.** `index:secret` generates the webhook secret, one for the whole site or one per project.
- **Pull.** `index:pull` fetches docs from git, on a schedule or when GitHub reports a push.
- **No deploy.** Delivered docs go live at once, and a `CachesCleared` event tells your app when they change.
- **In step with releases.** The [package workflow](https://github.com/onelegdev/index/blob/v0.1.0/docs/04-serving/04-package-workflow.md) guide shows how to publish docs with each release, so readers see the version they install.

Delivered projects are untrusted by default: their HTML is escaped and their examples show as source. Set `trusted` only for packages whose code you would run on your server.

### Running it

- `index:check` fails your CI on broken links, invalid frontmatter or config, and examples that throw.
- `php artisan optimize` builds Index's caches, so a normal deploy needs no extra step.
- In a package's Testbench workbench, `composer serve` previews its docs at `/docs` and reloads the page when you save.
- A Laravel Boost skill is included for coding agents.

### Known issues

- Index uses your app's `layouts::app` unless a project sets `layout`. In the Livewire starter kit that layout needs a signed-in user, so guests get a 500 error, which `index:install` warns about. Give the docs [a layout of their own](https://github.com/onelegdev/index/blob/v0.1.0/docs/01-getting-started/01-installation.md#step-4-use-your-apps-design).
- On PHP 8.6, highlighting code logs deprecation notices from Phiki. The highlighting itself works.
- With zero-downtime deployments, `storage` must be shared between releases if you keep delivered docs on the `local` disk.

### Documentation

Start with [installation](https://github.com/onelegdev/index/blob/v0.1.0/docs/01-getting-started/01-installation.md), or browse [all the docs](https://github.com/onelegdev/index/tree/v0.1.0/docs).
