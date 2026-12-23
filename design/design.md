# Oneleg Rubric: design

`onelegdev/rubric` · design notes · first written 13 September 2026, split out of `PLAN.md` on 20 December 2026

A Livewire-native documentation engine for Laravel. It renders Markdown docs inside a real Laravel app: in that app's layout, with runnable component examples, several versions per project and several projects per site.

This file explains why the package is shaped the way it is: what comparable tools do well, the two hosting setups, the render pipeline and the reasoning behind versions, live code, kits, delivery and search. How to use each feature is in [`docs/`](../docs/index.md), which is what readers see; where this file describes behaviour, the docs page is the reference and this file keeps the reasoning. Milestones and decisions are in [decisions.md](decisions.md), and what is still to do is in [todo.md](todo.md).

The section numbers are those of the old `PLAN.md`, so references such as "§5" in commits, PRs and the reviews still point here.

## Contents

- [At a glance](#at-a-glance)
- [§1 What comparable tools get right](#1-what-comparable-tools-get-right)
- [§2 Two ways to host docs](#2-two-ways-to-host-docs)
- [§3 Render pipeline](#3-render-pipeline)
- [§4 Package structure](#4-package-structure)
- [§5 Writing docs](#5-writing-docs)
- [§6 Live code](#6-live-code)
- [§7 Components and kits](#7-components-and-kits)
- [§8 Versions](#8-versions)
- [§9 Projects and config](#9-projects-and-config)
- [§10 Workbench preview](#10-workbench-preview)
- [§11 Search and agent outputs](#11-search-and-agent-outputs)
- [§12 Commands](#12-commands)
- [§13 Dependencies](#13-dependencies)
- [Sources](#sources)

## At a glance

| | |
|---|---|
| **Content** | Markdown with YAML frontmatter. Folders define navigation; `01-` prefixes set the order and are dropped from URLs. |
| **Rendering** | Server-rendered pages. Livewire powers search, examples, the props playground and live reload. |
| **Live code** | Examples are real Blade or Livewire files, rendered next to their highlighted source. |
| **Components** | About 20 semantic components — `callout`, `tabs`, `toc` — resolved through a swappable kit: default Tailwind, Flux, or your own. |
| **Versions** | Any mix of `0.x`, `1.3.x`, `2.x` and `3.0.0-beta.2`, ordered with `composer/semver`, with aliases and status banners. |
| **Hosting** | Docs inside the same app, or written in a package repo, previewed in its workbench and delivered to a docs site that hosts many projects. |

## §1 What comparable tools get right

No existing package combines Livewire rendering, the host app's layout, runnable examples, semver-aware versions and multiple projects. LaRecipe, the closest ancestor, ships Vue components; laravel-docsites uses Inertia and React. These are the ideas worth taking.

**Laravel ecosystem**

| Tool | What it does well | What Rubric takes |
|---|---|---|
| LaRecipe | Markdown docs inside a Laravel app with a published-versions list, gated access, and Algolia or built-in search. | Versions declared in config; a `viewRubric` gate. Not the Vue components. |
| Prezet | Frontmatter validated into typed objects; fenced blocks flagged `+parse` render Blade components; `prezet:index` builds a content index. | Blade switched on per block, typed frontmatter, a build-time index. |
| laravel/docs | One branch per version, a `documentation.md` navigation file, links written as `/docs/{{version}}/installation`. | The `{{version}}` placeholder; branch-per-version sources. |
| Filament | Docs beside the code on every version branch, ordered by prefixes like `03-colors.md`; an `AutoScreenshot` component shows real UI. | Numeric prefixes, docs next to code, snapshots for examples that can't run live. |
| Blast | Storybook Server for Blade: stories render real components from the app, and Storybook's controls change their props. | A props playground with declared, validated options. |
| HydePHP | Markdown dropped into `_docs` becomes a documentation site with a grouped sidebar and search. | Nothing to configure before the first page renders. |

**Beyond Laravel**

| Tool | What it does well | What Rubric takes |
|---|---|---|
| Docusaurus | `unreleased` and `unmaintained` banners and a configurable `lastVersion`. With several docs instances, the version dropdown shows every product's versions. | Status banners, with version menus scoped to one project. |
| Material for MkDocs + mike | Aliases such as `latest` and `dev`; switching version keeps the reader on the same page. | Aliases and same-page switching. |
| VitePress | `<<< @/snippets/file.js#region{1,2}` imports, code groups, and `::: tip` containers. | Snippet imports with regions and highlighted lines; containers; code groups. |
| Starlight | A sidebar generated from folders with curated links mixed in; any built-in component can be overridden. | Generated navigation with pinned links; per-component overrides. |
| Markdoc, MDX | Tags map to renderer components through a typed schema, so content never names a UI library. | Syntax → semantic component → kit. |
| Fumadocs, Mintlify | A headless content-source API; `llms.txt`, `llms-full.txt`, `.md` page URLs, a Copy page menu and a hosted MCP server. | Every agent-facing output, per project and version. |

## §2 Two ways to host docs

Rubric supports two setups, and both run on the same package. The difference is one hop between where docs are written and where they are served.

```
A · Same app                                  B · Package repo → docs site

┌ Laravel app (the marketing site) ───────┐   ┌ acme/widgets ─────┐                    ┌ Docs site ────────┐
│ ┌ layouts::app ───────────────────────┐ │   │ one branch per    │                    │ Laravel app       │
│ │ Marketing pages      Rubric          │ │   │ version           │   rubric:publish    │ ┌ layouts::app ─┐ │
│ │ /, /pricing          /docs/…        │ │   │  docs/            │ ─────────────────▶ │ │ widgets       │ │
│ └─────▲──────────────────▲────────────┘ │   │                   │   bundle on a disk │ │ /docs/widgets │ │
│       │ run live         │ reads        │   │  examples/        │       or           │ │ gadgets       │ │
│ App components       resources/docs/    │   │      │ live       │   rubric:pull       │ │ /docs/gadgets │ │
│ Blade · Livewire     Markdown·examples  │   │      ▼ preview    │ ─────────────────▶ │ │ + more        │ │
└─────────────────────────────────────────┘   │  Workbench        │   git refs         │ └───────────────┘ │
                                              │  composer serve   │                    └───────────────────┘
                                              └───────────────────┘
```

In A, Rubric reads Markdown from the app itself and examples run against the app's own components. B adds one hop: docs are written and previewed next to a package's code, then pushed as a bundle or pulled over git into a site that hosts many projects.

### A · Same app

The marketing site keeps docs in `resources/docs/{project}`. Rubric registers `/docs/…` routes that render inside `layouts::app`, so the header, footer and signed-in state match the rest of the site. Marketing pages link into docs with `Rubric::url('handbook', 'installation')`.

There is no publishing step. Docs deploy with the app, and `php artisan optimize` builds Rubric's caches.

### B · Package repo → docs site

A package keeps `docs/` and `examples/` beside its code on each version branch, as Filament does. Publishing takes three steps:

1. **Write and preview.** Edit `docs/` on a version branch and run `composer serve`. The workbench shows the pages at `/docs` and reloads on save (§10).
2. **Deliver.** Get that branch's docs to the docs site by push (the default) or pull.
3. **Serve.** The docs site rebuilds that version's manifest, navigation and search index, and the new pages are live.

**Push — the default.** When the package is released, its CI installs that version and runs `php artisan rubric:publish widgets --label=2.x`. That builds a bundle — Markdown, assets, example snapshots and a manifest — and delivers it in one of two ways. It can upload the bundle to the docs site's webhook, which needs nothing but a URL and a secret. On a docs site that uses a bucket, it can instead write the bundle straight into the bucket and then call the webhook. Either way the docs site keeps the bundle on its storage disk and clears its cache for that version. Publishing on release makes the docs describe what `composer require` installs; publishing on every push to a branch also works, but shows features before they are released.

```
acme/widgets CI, release v2.1.0           Docs site
───────────────────────────────           ─────────
composer install    2.x is installed
rubric:publish widgets ──bundle──▶ webhook ──▶ storage disk ──▶ cache cleared for widgets 2.x
                     └──or straight into a bucket──┘
```

The docs site never needs access to the package repository, and each version's snapshots are captured where that version is installed.

**Which version a branch publishes.** Branches don't have to be named after versions. `rubric:publish` reads the version label from the package's `composer.json`, which is where Composer already keeps it:

```json
"extra": {
    "branch-alias": { "dev-main": "1.x-dev" }
}
```

With this alias, a push to `main` publishes `1.x`. A branch named `1.x` publishes as `1.x` without an alias, and a tag such as `v3.0.0-beta.2` publishes as `3.0.0-beta.2`. `--label=1.x` overrides all of these, which helps when the CI checkout is detached and Composer can't tell the branch. (Symfony reserves `--version` for every Artisan command, so the option is `--label`.) When 2.0 starts, branch `1.x` off `main` and change the alias on `main` to `2.x-dev`, as Livewire and Filament do.

Pushed bundles carry their own label, so the docs site's config lists only the project, not its versions.

**Pull — for docs without live examples.** The docs site lists git refs in its config (§9). `php artisan rubric:pull widgets` fetches each ref and copies only the docs folder to the storage disk. The scheduler, a deploy script or the webhook can trigger it. A GitHub push webhook can call the docs site directly, and the site queues the pull. The site needs read access to the repository. Older versions' code never runs anywhere in this flow, so their examples show as source.

> **Constraint:** A Laravel app can install only one version of a package, so only that version's examples run live on the docs site. With push, other versions show HTML snapshots captured by `rubric:publish` in the package's CI and labelled "Static preview". With pull, they show source only.

### Version folders or version branches

Docs live where each version's code lives.

- **A keeps versions as folders.** An app deploys one commit, so every version it serves must sit side by side in that checkout: `resources/docs/handbook/1.x`, `resources/docs/handbook/2.x`. Only the content has versions; the code has one.
- **B keeps versions on branches.** The package's code already has one branch per version, and its examples call that version's components. With docs on the same branch, a version's examples run against its own code, CI installs that version to capture snapshots, the label comes from `branch-alias`, and a code change lands in the same commit as its docs.

The difference ends at delivery. Push and pull both write each version to the storage disk as a folder, so the docs site reads A and B the same way.

**Folders in a package repo.** A package that maintains only `main` can keep every version as a folder there instead, declared with `versions: folders` in `docs.yaml` (§5). `rubric:publish` then delivers all folders in one bundle, and that bundle replaces the project's versions on the docs site, so deleting a folder removes its version. Only the folder that matches the installed version runs examples live and gets fresh snapshots. The others show source, because their code is never installed, unless they were frozen with `rubric:snapshot` (below). Each folder's options from `docs.yaml` (status, security date, aliases) travel with the bundle, and the docs site's config overrides them. This mode uses A's loader ([D6](decisions.md#d6--version-folders-in-a-package-repo)).

### Snapshots for older versions

Snapshots need a version's code to be installed when they are taken. Rubric offers two ways to get them, and both work for apps as well as packages.

**B for an app.** `rubric:publish` doesn't need a package, only a Laravel app with that version installed. For a package the workbench provides that app; for an app it is the app itself. An app with release branches such as `1.x` and `2.x` can therefore use B for its own docs:
- CI on each release branch runs `rubric:publish` and pushes the bundle to the deployed app's webhook. Snapshots are retaken on every push.
- `main` is deployed, so its examples run live.
- The project uses the `disk` driver, and `package` names the app's own root package (§6).

This needs two things: release branches, and old branches that still install in CI.

**Freezing a version in A.** An app that deploys only `main` freezes a version just before the next one replaces it. `php artisan rubric:snapshot handbook 1.x` renders every example in `handbook/1.x` against the current code and writes the snapshots to `handbook/1.x/.snapshots/`, which is committed with the docs. That version then shows "Static preview" as it would in B. A docs fix made later keeps the old snapshot until the command is run again. Package repos that keep version folders freeze versions the same way.

| | B for an app | `rubric:snapshot` |
|---|---|---|
| **Needs** | Release branches and CI | Nothing extra |
| **Snapshots** | Retaken on every push to the branch | Taken once, when the version is frozen |
| **Fixes to old docs** | Snapshot refreshes automatically | Old snapshot stays until the command is run again |

Use B when the app already has release branches; creating branches only for docs rarely pays off. Either way snapshots are static, so Livewire interaction doesn't work in them, and they can drift if the app's CSS changes later.

### Hosting the docs site

The docs site can run on your own server, on a server managed by Laravel Forge or on Laravel Cloud. Rubric separates two choices, so the same config works on all three:

- **Storage disk.** This is where the docs site keeps delivered docs. It is set with `RUBRIC_DISK` and can be any Laravel filesystem disk. A site on one server with a persistent disk uses `local`. A site whose disk resets or isn't shared uses a bucket.
- **Delivery.** This is push or pull, as described above. Both write to the storage disk and end by clearing that version's cache.

Manifests, search indexes and rendered pages always live in Laravel's cache store, never next to the docs files. A bucket is therefore not read on every request.

| | Own server (VPS) | Laravel Forge | Laravel Cloud |
|---|---|---|---|
| **Filesystem** | Persists | Persists. With zero-downtime deployments, only if `storage` is one of the site's shared paths. Forge's docs name only `.env` as shared by default [1], but a new Laravel site appears to share `storage` too [7]. Not tested | Resets on every deploy and isn't shared between instances |
| **`RUBRIC_DISK`** | `local` | `local`, or a bucket when several servers sit behind a load balancer | The disk name chosen for a Laravel Cloud object storage bucket attached to the app. Cloud configures the disk itself; the app needs `league/flysystem-aws-s3-v3` and a redeploy after attaching [2] |
| **Push** | CI uploads to the webhook | CI uploads to the webhook | CI uploads to the webhook, or writes into the bucket and then calls it |
| **Pull** | Cron, deploy script or webhook runs `rubric:pull` | The Forge scheduler, deploy script or webhook runs `rubric:pull`, queued on a Forge queue worker | A scheduled job or the webhook runs `rubric:pull` into the bucket. Or run it as a build command, then trigger the deploy hook on every docs change, at the cost of a full redeploy |
| **`git` for pull** | Installed by you | On the server, which deploys with it | In the PHP base images, which are also the runtime [3]. Tested: git 2.53 |
| **Repository access for pull** | An SSH key or token on the server | The Forge server's SSH key added to the repository | A token in the environment |
| **Upload limit for push** | nginx's `client_max_body_size`, 1 MB by default [4], and PHP's `post_max_size`, 8 MB by default [5] | The same two. The server's PHP settings have a "Max file upload size" [6] | Not documented. Tested: PHP's `post_max_size` is 100 MB, above Rubric's own limit of 32 MiB |

Sources, read on 22 December 2026:

1. [Forge: shared paths](https://laravel.com/forge/docs/sites/deployments)
2. [Cloud: object storage](https://laravel.com/cloud/docs/resources/object-storage)
3. [Cloud: base images](https://laravel.com/cloud/docs/base-images)
4. [nginx: `client_max_body_size`](https://nginx.org/en/docs/http/ngx_http_core_module.html#client_max_body_size)
5. [PHP: `post_max_size`](https://www.php.net/manual/en/ini.core.php#ini.post-max-size)
6. [Forge: PHP settings](https://laravel.com/forge/docs/servers/php)
7. Laracasts, Learn Laravel Forge, November 2025: a site [created with the default settings](https://laracasts.com/series/laravel-forge/episodes/6) has [`storage` symlinked into each release](https://laracasts.com/series/laravel-forge/episodes/8) (read as transcripts). A [post on SQLite and Forge](https://laracraft.tech/en/blog/sqlite-on-laravel-forge-with-zero-downtime-deployments) says outright that `.env` and `storage` are the defaults

Tested on Laravel Cloud on 22 December 2026, with a small app on PHP 8.6 and nginx, `memory_limit` 256 MB and a private bucket. `rubric:publish --url` delivered bundles of 0.5, 5 and 20 MB, the largest in 9 seconds. Larger bodies got `413`: from Rubric at 40 and 99 MB, and from Laravel's `post_max_size` check at 110 MB. `rubric:pull` wrote into the bucket, and both the published and the pulled docs were still served after a new deploy.

`upload_max_filesize` limits only files in a form upload. A bundle is the request's raw body, so that setting doesn't limit it: PHP took a 3 MB body with `upload_max_filesize=1M` and answered `413` with `post_max_size=2M`. When a `413` comes from the web server or PHP rather than from Rubric, `rubric:publish` names the settings to raise.

```dotenv
# Own server, or one Forge server
RUBRIC_DISK=local

# Several Forge servers behind a load balancer, or Laravel Cloud,
# where the name is the one given to the bucket's disk
RUBRIC_DISK=s3

# The same secret is stored in the package's CI
RUBRIC_WEBHOOK_SECRET=...
```

A project can also set its own secret (`source.secret`, §9), so a secret that leaks from one package's CI reaches only that project.

Moving the docs site between hosts changes only `RUBRIC_DISK`. The package's CI keeps calling the same webhook.

## §3 Render pipeline

Pages are plain controller responses rather than full-page Livewire components, so they cache on the server like any HTML and carry no component state. They aren't cached over HTTP: each carries the reader's CSRF token and the layout's signed-in state, Livewire's update requests need that session, and Livewire sends every page that holds a component with `no-store`. Livewire is mounted only where something is interactive.

```
page.md  (YAML frontmatter + Markdown) ──served raw──▶ page.md · llms.txt (examples shown as source)
   │
   │ parse   CommonMark with Rubric extensions; Phiki highlights code
   ▼
HTML with component tags  (<x-…>  <livewire:…>)
   │
   │ escape  only those tags stay Blade; all other HTML is passed in as data
   ▼
Blade view  (compiled once, cached like any view)
   │
   │ render  x-rubric::callout → app override → project kit → default kit
   ▼
Page content  (plus sidebar, table of contents, pager)
   │
   │ wrap    layouts::app when it exists, otherwise the standalone layout
   ▼
HTML response  (Livewire only in search and examples)
```

Only component tags, examples and `+live` fences survive as live Blade. Everything else — including `{{ $user->name }}` inside a code sample about Blade — reaches the view as data that is echoed and never compiled, so documentation about Blade can't execute by accident.

- **Production.** `php artisan optimize` runs `rubric:cache`, registered through `ServiceProvider::optimizes()`. It compiles each project's search index and manifest (versions, navigation, redirects) into Laravel's cache store rather than local files, so it works on hosts whose filesystem is ephemeral (§2). Rendered pages are cached there too, under the same fingerprint, so a `disk` source isn't read and Markdown and Phiki don't run on every request; pages where Blade ran are never cached. So is each page's Markdown twin, which `llms-full.txt` joins. A page's HTML is cached once per locale, because kit views translate callout titles and table headings while it renders; its Markdown translates nothing and is cached once. `llms.txt` and sitemaps are built from cached manifests on each request, because they leave out versions the reader's `viewRubric` gate refuses. A `path` source's fingerprint, a stat of every file, is recorded by `rubric:cache` and trusted until the next `rubric:cache` or `rubric:clear`, as a cached config is; without a record, each folder is read once per request. Pages also depend on views, translations, kits and config, so `rubric:cache` starts a new generation of them. The registry is bound `scoped`, so it reads config, the gate and a project's versions from the current request, once per request, also under Octane and between queued jobs, and again after its caches are forgotten; the page renderer, example resolver, search indexer and search driver read from it and keep nothing, so they are made afresh where they are used and the registry never depends on them (it owns only the keys of what `forget()` drops); the Markdown renderer and kit resolver are singletons that keep nothing between renders. A delivered version's examples move to a new folder with each revision, so their view namespace is replaced, never added to. No cached value is one entry larger than 256 KB, because stores limit an entry's size and refuse a larger one without an error (memcached at 1 MB, DynamoDB at 400 KB): manifests, search indexes and pages are split into chunks, a delivered bundle is cached file by file, so a request reads only the files it renders, and a manifest leaves out page bodies, which are read from their files when a page renders. The database store and DynamoDB keep entries as text and refuse one that splits a character, so chunks end between characters, and a bundle's files that aren't UTF-8, such as images, are cached as base64.
- **Local and workbench.** Nothing is cached. Pages rebuild on request, and a fingerprint of docs file modification times drives live reload.
- **Navigation.** Links use `wire:navigate` and the sidebar sits inside `@persist`, so moving between pages keeps its scroll position without a full reload.

## §4 Package structure

The layout follows the skeleton's conventions: explicit wiring in `RubricServiceProvider`, `rubric-*` publish tags, and no `spatie/laravel-package-tools`.

```
onelegdev/rubric
├── config/rubric.php                   projects, kits, search, cache, storage, webhook, queue
├── routes/rubric.php                   one route group per project, the webhook and the stylesheet
├── resources/
│   ├── views/
│   │   ├── components/                <x-rubric::*> with stable semantic names
│   │   ├── kits/default/              Tailwind + Alpine markup
│   │   ├── kits/flux/                 Flux markup, falls back to default
│   │   ├── layouts/standalone.blade.php
│   │   └── livewire/                  search, playground, live reload
│   ├── flux-pro/                      the Flux Pro accordion, registered only when Flux Pro is installed
│   ├── css/rubric.css                  source of the prebuilt stylesheet
│   └── boost/skills/rubric-development/
├── public/rubric.css                   prebuilt CSS, published with rubric-assets
├── lang/en/rubric.php                  "On this page", banners, search copy
├── src/
│   ├── Rubric.php                      project registry behind the facade (bound scoped)
│   ├── RubricServiceProvider.php
│   ├── Facades/                       Rubric
│   ├── Projects/                      Project, InvalidProjectException
│   ├── Versions/                      Version, VersionSet, VersionStatus enum, Installed
│   ├── Sources/                       Source contract, PathSource, DiskSource, BundleStore, Bundle
│   ├── Delivery/                      Puller (git refs), PullDocs job, Signature, VersionLabel
│   ├── Cache/                         Store, Chunked: entries split under 256 KB
│   ├── Content/                       Loader, Page, FrontMatter, Navigation, Manifest, PageRenderer
│   ├── Markdown/                      Renderer, BladeEscaper, RenderContext, Highlighter, Extensions/
│   ├── Events/                        CachesCleared
│   ├── Examples/                      Example, ExampleRepository, ExampleResolver, Snapshotter, Playground
│   ├── Kits/                          KitResolver: overrides → project kit → default
│   ├── Search/                        SearchDriver contract, LocalDriver, Indexer
│   ├── Http/                          Controllers (Page, Markdown, Llms, Sitemap, Webhook, Stylesheet), RateLimits
│   ├── Livewire/                      Search, Playground, LiveReload
│   └── Console/                       Commands (install, cache, clear, pull, publish, snapshot, check, kit), AboutSection
├── docs/                              Rubric's own docs, rendered by Rubric
├── design/                            these notes; never shipped (export-ignore)
├── tests/
│   ├── Fixtures/projects/             sample projects with 0.x … 3.0.0-beta.2
│   ├── Feature/                       routes, rendering, versions, kits, commands
│   └── Unit/                          ordering, frontmatter, navigation, escaping
└── workbench/                         serves docs/ and the fixture projects
```

There is no `GitSource`: `rubric:pull` stores git refs on the storage disk through `Delivery/Puller`, and both remote drivers read through `DiskSource`.

### Removed from the skeleton (M0)

- The placeholder migration and the `rubric-migrations` tag — Rubric stores nothing in a database.
- `resources/views/placeholder.blade.php`, `IndexCommand` and the `placeholder` config key.
- Keep `rubric-config`, `rubric-views`, `rubric-lang` and `rubric-assets`.

## §5 Writing docs

A docs folder holds one version, unless it declares version folders (below). Only `.md` files become pages; everything else is supporting material.

```
docs/                                  a branch in a package repo, or docs/{version}/ in an app
├── docs.yaml                          optional: pinned links, group labels, redirects, version layout
├── index.md                           /docs/widgets
├── 01-getting-started/
│   ├── 01-installation.md             /docs/widgets/getting-started/installation
│   └── 02-configuration.md            /docs/widgets/getting-started/configuration
├── 02-components/
│   ├── button.md                      /docs/widgets/components/button
│   └── _partials/props.md             underscore paths are never routed
└── examples/
    ├── button-variants.blade.php      Blade example
    └── counter.blade.php              Livewire single-file component
```

- Folders become sidebar groups. Numeric prefixes set the order and never reach URLs.
- Titles come from frontmatter or the first heading, so `docs.yaml` is only needed for pinned links, group labels, redirects and the version layout.
- Frontmatter is validated into a typed object, so a misspelled key fails `rubric:check` instead of silently doing nothing. Project config is held to the same rule: an unknown key or a value of the wrong type makes the project invalid, and `rubric:check` also checks the global settings.

### Version folders

Whether a folder is a version or a section is declared, never guessed from its name. A folder named `2024/`, `v2/` or `1.x-migration/` could be either, and docs that start unversioned would change meaning the moment a `2.x/` folder appeared.

- Without a declaration the project is unversioned, and every folder is a section.
- `versions: folders` makes each top-level folder a version, labelled with its name. An explicit list such as `[2.x, 1.x]` makes only those folders versions.
- An app declares this in the project's config (§9). A package repo that keeps versions as folders declares it in `docs.yaml`, because the package has no config on the docs site.
- A project uses one layout. A branch-per-version project that receives a bundle of version folders is rejected, and so is the reverse.
- When the project sets `package`, `rubric:check` warns if no folder matches the installed version, since that version's examples would silently show as source.

`docs/02-components/button.md`:

```yaml
---
title: Button
description: Primary, secondary and destructive actions.
since: 1.3
badge: Updated
redirect_from:
  - components/buttons
---
```

### Markdown additions

| Write | Renders as | From |
|---|---|---|
| `::: tip` … `:::` | Callout: note, tip, warning, danger, details | VitePress |
| ` ```php title="config/widgets.php" {3-5} ` | Code frame with a title and highlighted lines | VitePress |
| `::: code-group` | Tabs over consecutive code blocks, named by their titles; the reader's choice syncs across the page | VitePress, Starlight |
| `<<< examples/button-variants.blade.php#primary` | Source only, from a region of a real file | VitePress |
| ` ```blade +live ` | Rendered output and its source together | Prezet |
| `<x-rubric::example file="counter" />` | Live example from a real file (§6) | Filament, Storybook |
| `[Install](/docs/{{version}}/installation)` | A link that stays in the reader's version | laravel/docs |

## §6 Live code

Live code works at three levels, each suited to a different amount of trust in the source.

| | |
|---|---|
| **Snippets** | Source only, imported from real files with `#region` markers. Safe for any source. |
| **Live examples** | Blade or Livewire files rendered on the docs server beside their highlighted source. Livewire state round-trips exactly as it does in an app. |
| **Playground** | Livewire controls for a component's declared props — options, booleans, short text. Values are validated against the declaration, so readers change inputs, never code. |

`docs/examples/counter.blade.php` — Livewire single-file component:

```blade
<?php

use Livewire\Component;

new class extends Component
{
    public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }
};
?>

<div>
    {{-- #region usage --}}
    <x-widgets::button wire:click="increment">
        Clicked {{ $count }} times
    </x-widgets::button>
    {{-- #endregion --}}
</div>
```

`docs/02-components/button.md` — usage:

```markdown
## Handling clicks

The counter below is a real Livewire component.

<x-rubric::example file="counter" region="usage" />
```

### Rules

- Examples are addressed by file name in the version's `examples/` folder. Rubric registers that folder as a Livewire namespace, so authors never write internal component names.
- The project's `package` setting tells Rubric which version is installed, through `Composer\InstalledVersions`. Branch aliases count, so `main` installed with `"dev-main": "1.x-dev"` runs the `1.x` examples live. That version runs live; others show snapshots that `rubric:publish` captured in the package's CI, or source when the project is pulled over git.
- Blade in docs is PHP running on your server. `path` sources are trusted by default; `git` and `disk` sources must set `trusted`. Untrusted projects render Markdown only and show examples as code.
- `package` can also name the app's own root package. Rubric then reads the version from the app's `composer.json` and its `branch-alias`, which lets an app use B for its own docs (§2).
- Versions that aren't installed show snapshots from `rubric:publish` or from `rubric:snapshot`, which freezes a version folder by writing its snapshots into `.snapshots/` (§2). Without either, they show source.
- `php artisan rubric:check` renders every example and follows every internal link in every version, so a package's CI fails when its documentation breaks. It warns when a version that isn't installed has examples but no snapshots.

## §7 Components and kits

Rubric's views never call a UI library directly. They use semantic components with stable names and a documented prop API; a kit supplies the markup.

`<x-rubric::callout variant="warning">` resolves, per project, to the first view that exists: the app's override in `resources/views/vendor/rubric/overrides/`, then the project's kit, then the default kit. A kit is a folder of Blade views. `php artisan rubric:kit mary` scaffolds one with every component stubbed, and a contract test renders every component in every registered kit.

| Semantic component | Default kit | Flux kit |
|---|---|---|
| `sidebar`, `nav.group`, `nav.item` | Tailwind navigation | `flux:sidebar`, `flux:navlist` |
| `callout` | Tailwind with icon | `flux:callout` |
| `badge` | Tailwind | `flux:badge` |
| `breadcrumbs` | Ordered list | `flux:breadcrumbs` |
| `version-switcher` | Alpine menu | `flux:dropdown` + `flux:menu` |
| `card`, `link-card` | Tailwind | `flux:card` |
| `props-table`, `table` | Tailwind | `flux:table` |
| `search` | Dialog with results list | `flux:modal` around the default results list |
| `tabs`, `tab`, `code-group` | Alpine tabs | Default views |
| `details` | `<details>` | `flux:accordion` when installed |
| `toc`, `pager`, `banner`, `example`, `steps`, `file-tree` | Tailwind | Default views in Flux's accent colour |

Every kit's search shares one combobox (`partials/search-combobox`): the input, the results and the keyboard. A kit only supplies the dialog around it and its `open()` and `close()`. The Flux kit uses a `flux:modal`, which opens natively when a layout leaves out `@fluxScripts`. Flux Pro's command palette filters its items in the browser and has no documented way to show results from the server, so the Flux kit doesn't use it; see [todo.md](todo.md).

The accordion isn't in Flux's free component set, so the Flux kit checks whether it's installed and falls back to the default kit. Tabs aren't either, and every kit uses the default Alpine tabs for them: code groups sync the reader's choice across the page through those tabs, and a `tab` panel must render the same way as the `tabs` around it. Blade renders a component's slot first, so each `tab` registers its panel and the `tabs` around it take the panels waiting when it renders.

The standalone layout ships a prebuilt stylesheet (`rubric-assets`), so the workbench needs no Node build. Inside an app layout, the app's own Tailwind build scans Rubric's views through an `@source` line that `rubric:install` prints.

## §8 Versions

Version labels are whatever the author writes. Rubric turns each into a sort key with `composer/semver` — branch lines through `normalizeBranch()`, tags through `normalize()` — and gives it a role.

| Label | Sort key | Stability | Role | Reader sees |
|---|---|---|---|---|
| `3.0.0-beta.2` | `3.0.0.0-beta2` | beta | next | Preview banner; also at `/next/` |
| `3.0.0-alpha.1` | `3.0.0.0-alpha1` | alpha | pre-release | Listed under Pre-releases |
| `2.x` | `2.9999999.9999999.9999999-dev` | stable line | latest | Default; served at unversioned URLs |
| `1.3.x` | `1.3.9999999.9999999-dev` | stable line | maintained | "Older version" banner |
| `0.x` | `0.9999999.9999999.9999999-dev` | stable line | unmaintained | "No longer maintained" banner; `noindex` |

> **Checked:** Output from composer/semver 3.4.4 in this repository. `normalize('2.x')` throws, so branch lines need `normalizeBranch()`. `parseStability('2.x')` reports `stable` while the key ends in `-dev`, so Rubric stores stability separately from the sort key. `main` becomes `dev-main`, which doesn't order against numbered versions and needs an explicit role.

- A branch such as `main` never appears as a version itself. It takes its label from the branch alias in `composer.json` when pushed (§2), or from the `versions` key in config when pulled (§9).
- `latest` is the highest stable version unless the project sets `default`; `next` is the highest pre-release above it.
- `/docs/widgets/installation` serves latest and `/docs/widgets/1.3.x/installation` serves that version. Aliases such as `/docs/widgets/next/…` redirect to a concrete version. When 3.x becomes latest, 2.x URLs keep working and unversioned URLs move to 3.x.
- The version menu lists only the current project's versions and keeps the reader on the same page, following `redirect_from` when a page moved; otherwise it opens that version's landing page.
- Roles come from config (`status: maintained`) or support dates (`security_until`), so banners change without editing the docs.
- `since: 1.3` in frontmatter, or `<x-rubric::since version="1.3" />` inline, renders a badge.

## §9 Projects and config

Projects live in `config/rubric.php`. Each gets its own route group, kit, layout, versions and search index.

```php
return [
    'projects' => [
        'widgets' => [
            'title' => 'Widgets',
            'domain' => null,
            'prefix' => 'docs/widgets',
            'middleware' => ['web'],
            'layout' => null,               // null: the app layout if found, else standalone
            'kit' => 'flux',
            'package' => 'acme/widgets',   // its installed version runs examples live; may be the app's root package
            'trusted' => true,
            'source' => [
                'driver' => 'git',              // pulled; a pushed project uses 'disk'
                'url' => 'https://github.com/acme/widgets.git',
                'path' => 'docs',
            ],
            'versions' => [
                '3.0.0-beta.2' => ['ref' => 'v3.0.0-beta.2'],
                '2.x'          => ['ref' => 'main'],
                '1.3.x'        => ['ref' => '1.3.x', 'status' => 'maintained'],
                '0.x'          => ['ref' => '0.x', 'status' => 'unmaintained'],
            ],
        ],
        'handbook' => [
            'title' => 'Handbook',
            'prefix' => 'handbook',
            'source' => ['driver' => 'path', 'path' => resource_path('docs/handbook')],
            'versions' => 'folders',        // handbook/1.x and handbook/2.x are versions
        ],
    ],
    'storage' => ['disk' => env('RUBRIC_DISK', 'local'), 'path' => 'index', 'max_bundle_size' => 32 * 1024 * 1024],
    'webhook' => ['secret' => env('RUBRIC_WEBHOOK_SECRET')],
    'queue' => ['connection' => env('RUBRIC_QUEUE_CONNECTION'), 'queue' => env('RUBRIC_QUEUE')],
    'search' => ['driver' => 'local'],
];
```

- Route groups take a domain, a prefix or both and are named `rubric.{project}.*`, so `route:cache` works and products can share one server or sit on subdomains. The app's own routes win over a project without a domain, even one at the site root, and `rubric:check` fails on a page they hide. A project with a domain answers there before the app's routes, and nested prefixes go to the deepest project.
- Version labels and git refs are separate. A pulled project maps each label to a ref, so `'2.x' => ['ref' => 'main']` serves `main` as 2.x. A pushed project (`'driver' => 'disk'`) needs no `versions` list: each bundle carries its label from the package's branch alias (§2).
- A `path` project is unversioned unless it sets `versions`. `'folders'` makes each top-level folder a version; a list such as `['2.x', '1.x']` names them. A folder never becomes a version from its name alone (§5).
- Pushed bundles and pulled refs both land on the `storage` disk: `local` on a server with a persistent disk, a bucket anywhere else (§2).
- A bundle is read into memory whole when it arrives and when the cache store has lost it, so `storage.max_bundle_size` caps it at 32 MiB once unpacked. Requests read its files one at a time from the cache store. The webhook refuses a larger body before checking its signature, unpacking stops as soon as a bundle passes the limit, and a larger bundle written straight into a bucket is never read.
- The webhook is enabled when `RUBRIC_WEBHOOK_SECRET` is set, and every request must be signed with that secret. It does three things:
  - accepts an uploaded bundle;
  - queues `rubric:pull` when GitHub or the package's CI reports a push;
  - clears that version's cached manifest, search index and pages.

  Docs changes therefore go live without redeploying the docs site. Whatever clears a project's or version's cache, the app hears of it through one `CachesCleared` event: a stored bundle, a `clear` request (also after `rubric:publish --disk`), a pull that found a new commit or removed a version, `rubric:snapshot` and `rubric:clear`. Every way to deliver ends there, so one event covers them all; a pull whose refs haven't moved clears nothing and fires nothing, and `rubric:cache` fires nothing, because docs in the app change only with its deploy. A sender whose requests are refused before their signature is accepted gets `429` after ten a minute, through the `rubric-webhook` rate limiter; signed requests never count. Rubric's own signatures carry a timestamp and are taken once each, so a captured upload can't roll a version back. GitHub signs only a push's body, and replaying one only queues a pull of commits already stored, so a GitHub signature reaches only `push` and `ping`, never a bundle, `clear` or `pull`.
  Deliveries to one project take turns under a cache lock. One that waits more than 30 seconds gets `503` with `Retry-After`; a 5xx releases its signature, so the same request can be sent again, and `rubric:publish` retries it by itself.

  Queued pulls run on `queue.connection` and `queue.queue` when set, otherwise where the app's defaults send them, or `Queue::route()` on Laravel 13. A pull may clone for up to ten minutes, so its connection's `retry_after` should be longer; a failed pull is tried again after 30 seconds and two minutes.

  A `git` or `disk` project can set its own `source.secret`. It then takes only requests signed with that secret, and the global secret signs only for projects without one. On a `trusted` project the secret lets its holder run PHP on the docs site, so trusted projects should each get their own.
- Pages, Markdown, `llms.txt` and sitemaps run the project's `middleware`, where the app adds `throttle` as for any route. Search and the webhook run none of it, so Rubric limits them with named rate limiters, `rubric-search` and `rubric-webhook`, which an app redefines with `RateLimiter::for()`.
- Access goes through a `viewRubric` gate that receives the project and version — the pattern Horizon uses for `viewHorizon` — so private or pre-release docs can require sign-in.
- With `layout` left as `null`, Rubric uses `layouts::app` (Livewire 4's default), then `components.layouts.app` (earlier starter kits), then its own standalone layout. The sidebar, table of contents and pager render inside the layout's `$slot`.

## §10 Workbench preview

For package authors, previewing docs takes three steps:

1. Add `onelegdev/rubric` as a dev dependency of the package.
2. Set `workbench.start` to `/docs` in `testbench.yaml`.
3. Run `composer serve`.

When Testbench is running (`TESTBENCH_WORKING_PATH` is defined) and no projects are configured, Rubric registers one from `package_path('docs')`, named after the package in `composer.json`, using the standalone layout. The package's own service provider is loaded, so its components run live in examples.

In the `local` environment the page polls a fingerprint of the docs folder and soft-reloads through Livewire's navigate when a file changes. There's no Node process or file watcher, and it behaves the same on Windows, which this repository's CI covers.

This repository uses the same path: Rubric's own `docs/` folder is what `composer serve` shows.

## §11 Search and agent outputs

- **Search.** `rubric:cache` splits pages at their headings into a per-version index, with each section's words already normalized, so a query only compares strings. A Livewire ⌘K dialog queries it on the server through a `SearchDriver` contract. The default `local` driver needs no service; a Scout driver can add Meilisearch, Typesense or Algolia later.
- **Agents.** Every project and version serves `llms.txt`, `llms-full.txt` and a `.md` twin of each page (also for `Accept: text/markdown`), with live examples replaced by their source. These text outputs send an `ETag` of their content and answer `If-None-Match` with `304` after the `viewRubric` gate; they stay private, because `llms.txt` and sitemaps depend on the reader. Page actions offer Copy page and Open in Claude or ChatGPT. An optional `laravel/mcp` server, `DocsServer`, exposes `search-docs` and `read-page` tools; the app registers it in `routes/ai.php`, and every call asks the `viewRubric` gate.
- **SEO.** Canonical URLs point at the unversioned latest page, sitemaps are generated per project, and unmaintained versions get `noindex`.

## §12 Commands

| Command | What it does |
|---|---|
| `rubric:install {--force}` | Publishes config, finds the layout each project renders in, warns when it misses `$slot`, `$title` or the description, canonical and noindex tags or needs a signed-in user, and prints the Tailwind `@source` line relative to `resources/css/app.css`, warning when that file sets a Tailwind prefix |
| `rubric:cache`, `rubric:clear` | Builds or clears manifests and search indexes; both drop rendered pages, and `rubric:clear` also drops delivered bundles. Runs as part of `optimize` and `optimize:clear` |
| `rubric:publish {project} {--label=} {--url=} {--disk=}` | Runs in the package's CI. Builds a bundle — Markdown, assets, snapshots, manifest — labelled from the branch alias in `composer.json`, the branch or tag name, or `--label`. With `--url` it uploads the bundle to the docs site's webhook. With `--disk` it writes the bundle into a bucket, then calls the webhook. With `versions: folders` in `docs.yaml` it bundles every version folder instead |
| `rubric:pull {project?} {--ref=}` | Runs on the docs site, from the scheduler, a deploy script or a queued webhook job. Fetches configured git refs, docs folder only, onto the storage disk |
| `rubric:snapshot {project} {version}` | Renders every example in a version folder against the installed code and writes the snapshots to that folder's `.snapshots/`, to be committed. Then forgets that version's cached pages. Run it just before a newer version takes over |
| `rubric:check` | Fails on invalid config, broken links, invalid frontmatter, missing redirects and examples that throw. Warns when a version that isn't installed has examples but no snapshots, and when no version matches the installed `package` |
| `rubric:secret {project?} {--show} {--force}` | Generates a webhook secret, writes it to `.env` as `RUBRIC_WEBHOOK_SECRET` or `RUBRIC_{PROJECT}_SECRET` and prints it for the package's CI. Keeps one that is set without `--force`; `--show` only prints |
| `rubric:kit {name}` | Scaffolds a kit with every semantic component stubbed |

`php artisan about` has a Rubric section, read from config alone: the cache store, storage disk, queue, search driver, whether pages are cached and the webhook is on, and each project's driver, URL, kit and trust, with invalid projects marked. It never reads docs, the disk or the cache store, so it works when those are what's broken; secrets are never shown.

## §13 Dependencies

Five runtime additions, approved and added in M0.

| Package | Constraint | Used for | Checked |
|---|---|---|---|
| `livewire/livewire` | `^4.0` | Search, examples, playground, live reload | 4.4.4 requires PHP ^8.1 and Illuminate 10–13 |
| `league/commonmark` | `^2.7` | Markdown, frontmatter, heading anchors, table of contents | 2.10.1 installed through the framework; declare it directly |
| `phiki/phiki` | `^2.2` | Server-side highlighting with VS Code themes, light and dark | 2.2.1 requires PHP ^8.2 and no framework packages |
| `composer/semver` | `^3.4` | Version ordering | 3.4.4 present only through dev tooling today |
| `symfony/yaml` | `^7.2 \|\| ^8.0` | Frontmatter and `docs.yaml` | 8.1 present only through Testbench today |

Suggested, not required: `livewire/flux` for the Flux kit, `laravel/mcp` for the MCP server, `laravel/scout` for hosted search.

## Sources

- [LaRecipe](https://github.com/saleem-hadad/larecipe)
- [Prezet — Blade components in Markdown](https://prezet.com/features/blade)
- [laravel/docs — documentation.md](https://github.com/laravel/docs/blob/13.x/documentation.md)
- [Filament — docs source on the 4.x branch](https://github.com/filamentphp/filament/blob/4.x/docs/08-styling/03-colors.md)
- [Blast — Storybook for Laravel Blade](https://github.com/area17/blast)
- [HydePHP documentation](https://hydephp.com/docs/2.x/)
- [Docusaurus — versioning](https://docusaurus.io/docs/versioning)
- [Docusaurus — version dropdown in multi-instance projects](https://github.com/facebook/docusaurus/issues/11364)
- [Material for MkDocs — versioning with mike](https://squidfunk.github.io/mkdocs-material/setup/setting-up-versioning/)
- [VitePress — Markdown extensions](https://vitepress.dev/guide/markdown)
- [Starlight — sidebar navigation](https://starlight.astro.build/guides/sidebar/)
- [Markdoc — tags](https://markdoc.dev/docs/tags)
- [Fumadocs — AI and LLMs](https://www.fumadocs.dev/docs/integrations/llms)
- [Mintlify — contextual menu](https://www.mintlify.com/docs/ai/contextual-menu)
- [Mintlify — llms.txt and content negotiation](https://www.mintlify.com/blog/context-for-agents)
- [laravel-docsites](https://github.com/BuzekPDev/laravel-docsites)
- [Livewire 4 — package development](https://livewire.laravel.com/docs/4.x/packages)
- [Livewire 4 — pages and layouts](https://livewire.laravel.com/docs/4.x/pages)
- [Everything new in Livewire 4](https://laravel-news.com/everything-new-in-livewire-4)
- [livewire/livewire on Packagist](https://packagist.org/packages/livewire/livewire)
- [Flux — free components](https://github.com/livewire/flux)
- [Phiki](https://phiki.dev/)
- [Laravel MCP](https://laravel.com/docs/13.x/mcp)
- [Laravel 13 release notes](https://laravel.com/docs/13.x/releases)

---

Checked against this repository's installed packages on 13 September 2026: Laravel 13.31, Testbench 11.4, league/commonmark 2.10.1, composer/semver 3.4.4, symfony/yaml 8.1, PHP 8.5.
