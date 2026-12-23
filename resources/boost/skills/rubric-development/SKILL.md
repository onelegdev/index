---
name: rubric-development
description: >
  Add, write and serve Markdown documentation with the Rubric package (onelegdev/rubric) in a Laravel app
  or package: projects in config/rubric.php, pages and navigation, versions, live Blade and Livewire
  examples, playgrounds, kits, search, llms.txt, the MCP server and delivering docs from a package's CI to a docs site.
license: MIT
metadata:
  author: Oneleggedswede
---

# Rubric

Use this skill when a Laravel app or package documents itself with `onelegdev/rubric`: adding a docs project, writing pages, versioning docs, adding live examples, changing how docs look, or delivering a package's docs to a docs site.

## Primary Goal

- serve Markdown docs through Rubric's config, folder conventions and commands, without writing routes, controllers or views of your own

## Workflow

### 1. Install and add a project

- `composer require onelegdev/rubric` (PHP 8.3+, Laravel 12 or 13, Livewire 4), then `php artisan rubric:install`: it publishes the config, checks that the app layout echoes `$slot`, `$title`, `$description`, `$canonical` and `$noindex`, warns when it needs a signed-in user, and prints the Tailwind `@source` line.
- Add a project under `projects` in `config/rubric.php`. Keys: `title`, `prefix`, `domain`, `middleware` (default `['web']`), `layout` (`null` tries `layouts::app`, then `components.layouts.app`, then the standalone layout), `kit`, `package`, `trusted`, `source`, `versions`, `default`.

```php
'projects' => [
    'handbook' => [
        'title' => 'Handbook',
        'prefix' => 'handbook',
        'source' => ['driver' => 'path', 'path' => resource_path('docs/handbook')],
    ],
],
```

- Prefer a layout made for docs, `resources/views/layouts/docs.blade.php` with `'layout' => 'layouts::docs'`. With `null`, a starter kit's `layouts::app` is used, whose sidebar reads `auth()->user()` and fails for guests; `rubric:check` doesn't render layouts, so open a page signed out. `'layout' => 'rubric::layouts.standalone'` needs no Node build but has none of the app's header, footer or theme, and doesn't support the Flux kit.
- Inside the app's layout, add `@source "../../vendor/onelegdev/rubric/resources/views";` to the app's Tailwind CSS. The standalone layout needs no build. The default kit's classes are unprefixed and use Tailwind's `amber`, `black`, `emerald`, `indigo`, `red`, `sky`, `white` and `zinc` colours: an app with a Tailwind prefix needs the standalone layout or its own kit, and a theme that replaces the palette must define those families.
- Link to pages with `Onelegdev\Rubric\Facades\Rubric::url('handbook', 'getting-started/installation', '1.x')`; the version is optional. Routes are named `rubric.{project}.*`.
- Restrict access with a `viewRubric` gate: `Gate::define('viewRubric', fn (?User $user, Project $project, ?Version $version) => ...)`. Keep `$user` nullable.
- Search and the webhook are rate limited by the named limiters `rubric-search` (120 a minute per user or IP) and `rubric-webhook` (10 refused requests a minute per IP); redefine them with `RateLimiter::for()`. Throttle pages through the project's `middleware`.
- With `laravel/mcp` installed, register the docs MCP server in `routes/ai.php`: `Mcp::web('mcp/docs', \Onelegdev\Rubric\Mcp\DocsServer::class)` or `Mcp::local('docs', ...)`. Its tools are `search-docs` and `read-page`; every call asks the `viewRubric` gate, and searches count against `rubric-search`. Its route runs none of the project's middleware, so add auth or `throttle` to it.

### 2. Write pages

- Every `.md` file is a page. Folders become sidebar groups: top-level folders are headings, nested folders are collapsible and their label links to their `index.md`; `01-` prefixes order entries and never reach URLs; `index.md` is the folder's URL; paths with a `_` or `.` segment are never routed.
- Frontmatter keys: `title`, `description`, `badge`, `sidebar_label` (shorter sidebar label), `hidden` (`true` keeps a served page out of the sidebar, pager and `llms.txt`), `since` (quote it: `"1.10"`), `redirect_from`. Unknown keys fail.
- Optional `docs.yaml` at the docs root: `groups` (folder → label, or `{ label, style: heading|collapsible, collapsed }`), `pinned` (`title`, `url`), `redirects` (old path → new path or URL), `tabs` (tab label → list of top-level folders; root pages and unnamed folders join the first tab), `versions`.
- Markdown extras: `::: tip` containers (`note`, `info`, `tip`, `warning`, `danger`, `details`), `::: code-group` around code fences (each tab named by the fence's title, the choice synced across the page), code fences with `title="…"` and `{2-4}` line highlights, `<<< examples/file.blade.php#region {2}` snippet imports, and `[link](/docs/{{version}}/page)` links that stay in the reader's version.
- Link between pages with the full path from the site's root, including the project's prefix and without numbers or `.md`: `/handbook/getting-started/installation`. `rubric:check` checks only such links, and not their `#anchors`.
- Images in the docs folder aren't served: put them in `public/` and use a root path, or a full URL for delivered docs.
- Text is never compiled as Blade, so `{{ }}` and `@` in prose and code render as written.

### 3. Version the docs

- A project is unversioned until it declares versions. In config: `'versions' => 'folders'`, a list such as `['2.x', '1.x']`, or `label => options` with `status` (`maintained`, `unmaintained`), `security_until`, `aliases`, `path`, and `ref` for git projects. A package previewing its own docs declares `versions: folders` in `docs/docs.yaml`.
- Labels are version numbers such as `2.x`, `1.3.x` or `3.0.0-beta.2`; `main` is rejected. Latest is the highest stable label unless `default` is set, and is served at unversioned URLs.

### 4. Add live code (trusted projects only)

- Put examples in the version's `examples/` folder and place them on a line of their own: `<x-rubric::example file="counter" region="usage" />`. Blade views and Livewire single-file components both work.
- Render a fence with its source: ` ```blade +live `.
- Playgrounds: declare `examples/button.yaml` with `component` and `props` (`select` with `options`, `boolean`, `text` with `max`; a prop named `slot` fills the slot), then `<x-rubric::playground file="button" />`.
- Set `package` to the Composer package whose installed version runs examples live. Freeze another version folder's examples with `php artisan rubric:snapshot {project} {version}` and commit its `.snapshots/`.
- `path` projects are trusted by default; `disk` and `git` projects must set `'trusted' => true` to run anything.
- Trusted docs can also use `<x-rubric::tabs>` with `<x-rubric::tab label="…">` panels, `<x-rubric::code-group>` (tabs over code blocks whose choice syncs across the page), `<x-rubric::card>`, `<x-rubric::link-card title href description>`, `<x-rubric::steps>` around an ordered list, `<x-rubric::file-tree>` around a nested list (a name ending in `/` is a folder) and `<x-rubric::table :columns :rows>`. Leave blank lines inside the tags so the Markdown between them renders.

### 5. Style with a kit

- `'kit' => 'default'` (Tailwind and Alpine) or `'flux'` (needs `livewire/flux` and an app layout that loads Flux).
- Override one component for every project in `resources/views/vendor/rubric/overrides/{component}.blade.php`, or scaffold a kit with `php artisan rubric:kit {name}` (`--copy`, `--force`) and set `'kit' => '{name}'`.

### 6. Check and cache

- Run `php artisan rubric:check` in CI; it renders every page and example and fails on broken links, frontmatter, redirects, snippets and examples, and on unknown or mistyped keys in `config/rubric.php`.
- `php artisan optimize` runs `rubric:cache`; `optimize:clear` runs `rubric:clear`. Outside `local`, `rubric:cache` records each path version's fingerprint, so requests stop reading docs folders until the next `rubric:cache` or `rubric:clear`; without it, each folder is read once per request. Set `RUBRIC_CACHE_STORE` to a store every server shares when there are several.
- `php artisan about --only=index` shows the settings a server reads (cache store, disk, queue, webhook) and each project's driver, URL and kit, with invalid projects marked; it reads config only.

### 7. Preview and deliver a package's docs

- In a package: require `onelegdev/rubric` as a dev dependency, keep docs in `docs/`, set `workbench.start: '/docs'` in `testbench.yaml` and run `composer serve`. If the docs site uses another prefix, such as `docs/widgets`, set `rubric.projects` in the workbench's service provider with that prefix, or root links break on one side.
- In a fresh checkout, prefix `vendor/bin/testbench rubric:check`, `rubric:snapshot` and `rubric:publish --disk` with `CACHE_STORE=array`, because the workbench's cache table doesn't exist.
- Publishing from CI is the recommended delivery: it takes static previews of the examples. Pulled docs show examples as source unless snapshots are committed, and an untrusted project never shows snapshots.
- On the docs site: set `RUBRIC_DISK` (`local`, or a bucket on Laravel Cloud or behind a load balancer) and `RUBRIC_WEBHOOK_SECRET`, and add a project with `'source' => ['driver' => 'disk']`. `php artisan rubric:secret` generates the secret into `.env`; `rubric:secret {project}` gives one project its own (`RUBRIC_{PROJECT}_SECRET`, read by its `source.secret`), and `--show` only prints one, for hosts without a `.env`. The webhook listens at `POST /rubric/webhook`.
- In the package's CI, with the same secret: `vendor/bin/testbench rubric:publish {project} --url=https://docs.example.com/rubric/webhook`. The label comes from `--label`, the `branch-alias` in `composer.json`, a version-named branch or a tag. Publish when a release is published (`on: release: types: [released]`), with `--label` set to the tag's major version such as `1.x`, so the docs match what `composer require` installs; publishing `main` on push shows unreleased features. To show an upcoming major, publish `main` as `2.x` and set `'default' => '1.x'` on the docs site until it is released. `--disk=s3` writes into the site's bucket instead of uploading. A package that keeps `versions: folders` (or a map of labels to options) in `docs/docs.yaml` publishes every folder in one bundle, without `--label`; it replaces the project's versions on the docs site, and only the installed version gets fresh snapshots.
- Or pull: a project with `'source' => ['driver' => 'git', 'url' => '…', 'path' => 'docs']` and `versions` mapping labels to `ref`s, fetched by `php artisan rubric:pull {project?} --ref=`. GitHub push webhooks to the same URL queue a pull, on `rubric.queue.connection` and `rubric.queue.queue` (`RUBRIC_QUEUE_CONNECTION`, `RUBRIC_QUEUE`) when set; that connection's `retry_after` should exceed the job's 600-second timeout.
- To act when delivered docs change (notify, reindex an external search), listen for `Onelegdev\Rubric\Events\CachesCleared` (`project`, `version` or `null` for all). It fires after a stored bundle, a `clear` request, a pull that changed something, `rubric:snapshot` and `rubric:clear`, never on `rubric:cache`. Use a queued listener for slow work.

## References

- `config/rubric.php` for every config key
- the package's `docs/` folder, which documents each feature in depth

## Examples

- Document an app: add a `path` project pointing at `resource_path('docs/handbook')`, create `index.md` and numbered folders, and link to it from the app's navigation with `Rubric::url('handbook')`.
- Keep old docs: move each version into `2.x/` and `1.x/` folders, set `'versions' => 'folders'`, mark `1.x` as `maintained`, and run `rubric:snapshot handbook 1.x` before upgrading the code it documents.
- Show a component: add `examples/button.blade.php` with a `{{-- #region usage --}}` block and place `<x-rubric::example file="button" region="usage" />` in the page.

## Anti-patterns

- Writing routes, controllers or Blade views to render docs; Rubric registers routes for every configured project.
- Putting Blade directives in Markdown prose and expecting them to run; only component tags, examples and `+live` fences run.
- Publishing every view with `rubric-views` to change one component; use an override, so the rest follows package updates.
- Naming a folder like a version and expecting it to become one without declaring `versions`.
- Using `main` or other branch names as version labels; map them with `ref` or a Composer `branch-alias`.
- Setting `trusted` on docs whose authors you don't trust; trusted docs run PHP on the server.
- Passing `--label` to `rubric:publish` for a package that keeps versions as folders; the folders name the versions.
- Delivering one project both ways; a project that received a bundle of version folders refuses a single version, and the reverse.
