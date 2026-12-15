# Oneleg Index

`onelegstudios/index` · package plan · 13 September 2026

A Livewire-native documentation engine for Laravel. It renders Markdown docs inside a real Laravel app: in that app's layout, with runnable component examples, several versions per project and several projects per site.

This page collects what comparable tools do well and proposes how the package is structured. Nothing is implemented yet — the repository is still the package skeleton (Laravel 12 and 13, PHP 8.3+, Testbench workbench).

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
- [§14 Milestones](#14-milestones)
- [§15 Decisions for you](#15-decisions-for-you)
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

| Tool | What it does well | What Index takes |
|---|---|---|
| LaRecipe | Markdown docs inside a Laravel app with a published-versions list, gated access, and Algolia or built-in search. | Versions declared in config; a `viewIndex` gate. Not the Vue components. |
| Prezet | Frontmatter validated into typed objects; fenced blocks flagged `+parse` render Blade components; `prezet:index` builds a content index. | Blade switched on per block, typed frontmatter, a build-time index. |
| laravel/docs | One branch per version, a `documentation.md` navigation file, links written as `/docs/{{version}}/installation`. | The `{{version}}` placeholder; branch-per-version sources. |
| Filament | Docs beside the code on every version branch, ordered by prefixes like `03-colors.md`; an `AutoScreenshot` component shows real UI. | Numeric prefixes, docs next to code, snapshots for examples that can't run live. |
| Blast | Storybook Server for Blade: stories render real components from the app, and Storybook's controls change their props. | A props playground with declared, validated options. |
| HydePHP | Markdown dropped into `_docs` becomes a documentation site with a grouped sidebar and search. | Nothing to configure before the first page renders. |

**Beyond Laravel**

| Tool | What it does well | What Index takes |
|---|---|---|
| Docusaurus | `unreleased` and `unmaintained` banners and a configurable `lastVersion`. With several docs instances, the version dropdown shows every product's versions. | Status banners, with version menus scoped to one project. |
| Material for MkDocs + mike | Aliases such as `latest` and `dev`; switching version keeps the reader on the same page. | Aliases and same-page switching. |
| VitePress | `<<< @/snippets/file.js#region{1,2}` imports, code groups, and `::: tip` containers. | Snippet imports with regions and highlighted lines; containers; code groups. |
| Starlight | A sidebar generated from folders with curated links mixed in; any built-in component can be overridden. | Generated navigation with pinned links; per-component overrides. |
| Markdoc, MDX | Tags map to renderer components through a typed schema, so content never names a UI library. | Syntax → semantic component → kit. |
| Fumadocs, Mintlify | A headless content-source API; `llms.txt`, `llms-full.txt`, `.md` page URLs, a Copy page menu and a hosted MCP server. | Every agent-facing output, per project and version. |

## §2 Two ways to host docs

Both setups you described run on the same package. The difference is one hop between where docs are written and where they are served.

```
A · Same app                                  B · Package repo → docs site

┌ Laravel app (the marketing site) ───────┐   ┌ acme/widgets ─────┐                    ┌ Docs site ────────┐
│ ┌ layouts::app ───────────────────────┐ │   │ one branch per    │                    │ Laravel app       │
│ │ Marketing pages      Index          │ │   │ version           │   index:pull       │ ┌ layouts::app ─┐ │
│ │ /, /pricing          /docs/…        │ │   │  docs/            │ ─────────────────▶ │ │ widgets       │ │
│ └─────▲──────────────────▲────────────┘ │   │                   │   git refs         │ │ /docs/widgets │ │
│       │ run live         │ reads        │   │  examples/        │       or           │ │ gadgets       │ │
│ App components       resources/docs/    │   │      │ live       │   index:publish    │ │ /docs/gadgets │ │
│ Blade · Livewire     Markdown·examples  │   │      ▼ preview    │ ─────────────────▶ │ │ + more        │ │
└─────────────────────────────────────────┘   │  Workbench        │   bundle on a disk │ └───────────────┘ │
                                              │  composer serve   │                    └───────────────────┘
                                              └───────────────────┘
```

In A, Index reads Markdown from the app itself and examples run against the app's own components. B adds one hop: docs are written and previewed next to a package's code, then pulled over git or pushed as a bundle into a site that hosts many projects.

### A · Same app

The marketing site keeps docs in `resources/docs/{project}`. Index registers `/docs/…` routes that render inside `layouts::app`, so the header, footer and signed-in state match the rest of the site. Marketing pages link into docs with `Index::url('handbook', 'installation')`.

### B · Package repo → docs site

A package keeps `docs/` and `examples/` beside its code on each version branch, as Filament does. `composer serve` previews them in the workbench with live reload (§10). The docs site then pulls configured git refs with `index:pull`, or receives a bundle — Markdown, assets, example snapshots — that the package's CI writes to a shared disk with `index:publish`.

> **Constraint:** A Laravel app can install only one version of a package, so only that version's examples run live on the docs site. Other versions show HTML snapshots captured at build time and labelled "Static preview".

## §3 Render pipeline

Pages are plain controller responses rather than full-page Livewire components, so they cache like any HTML and carry no component state. Livewire is mounted only where something is interactive.

```
page.md  (YAML frontmatter + Markdown) ──served raw──▶ page.md · llms.txt (examples shown as source)
   │
   │ parse   CommonMark with Index extensions; Phiki highlights code
   ▼
HTML with component tags  (<x-…>  <livewire:…>)
   │
   │ escape  {{ }} and @directives in text and code become inert
   ▼
Blade view  (compiled once, cached like any view)
   │
   │ render  x-index::callout → app override → project kit → default kit
   ▼
Page content  (plus sidebar, table of contents, pager)
   │
   │ wrap    layouts::app when it exists, otherwise the standalone layout
   ▼
HTML response  (Livewire only in search and examples)
```

Only component tags survive as live Blade. Everything else — including `{{ $user->name }}` inside a code sample about Blade — is made inert before compilation, so documentation about Blade can't execute by accident.

- **Production.** `php artisan optimize` runs `index:cache`, registered through `ServiceProvider::optimizes()`. It compiles each project's manifest (versions, navigation, redirects), search index and example snapshots.
- **Local and workbench.** Nothing is cached. Pages rebuild on request, and a fingerprint of docs file modification times drives live reload.
- **Navigation.** Links use `wire:navigate` and the sidebar sits inside `@persist`, so moving between pages keeps its scroll position without a full reload.

## §4 Package structure

Proposed layout, following the skeleton's conventions: explicit wiring in `IndexServiceProvider`, `index-*` publish tags, and no `spatie/laravel-package-tools`.

```
onelegstudios/index
├── config/index.php                   projects, kits, search, cache
├── routes/index.php                   one route group per project
├── resources/
│   ├── views/
│   │   ├── components/                <x-index::*> with stable semantic names
│   │   ├── kits/default/              Tailwind + Alpine markup
│   │   ├── kits/flux/                 Flux markup, falls back to default
│   │   ├── layouts/standalone.blade.php
│   │   └── livewire/                  search, example, playground, live reload
│   ├── css/index.css                  source of the prebuilt stylesheet
│   └── boost/skills/index-development/
├── public/index.css                   prebuilt CSS, published with index-assets
├── lang/en/index.php                  "On this page", banners, search copy
├── src/
│   ├── Index.php                      project registry behind the facade
│   ├── IndexServiceProvider.php
│   ├── Projects/                      Project
│   ├── Versions/                      Version, VersionSet, VersionStatus enum
│   ├── Sources/                       Source contract, PathSource, GitSource, DiskSource
│   ├── Content/                       Loader, Page, FrontMatter, Navigation, Manifest
│   ├── Markdown/                      Renderer, BladeEscaper, Extensions/
│   ├── Examples/                      Example, ExampleRepository, SnapshotStore
│   ├── Kits/                          KitResolver
│   ├── Search/                        SearchDriver contract, LocalDriver, Indexer
│   ├── Http/Controllers/              Page, Markdown, Llms, Sitemap
│   ├── Livewire/                      Search, Example, Playground, LiveReload
│   ├── Console/Commands/              install, cache, clear, pull, publish, check, kit
│   └── Testing/                       example assertions for package test suites
├── docs/                              Index's own docs, rendered by Index
├── tests/
│   ├── Fixtures/projects/             sample projects with 0.x … 3.0.0-beta.2
│   ├── Feature/                       routes, rendering, versions, kits, commands
│   └── Unit/                          ordering, frontmatter, navigation, escaping
└── workbench/                         serves docs/ and the fixture projects
```

### Remove from the skeleton

- The placeholder migration and the `index-migrations` tag — Index stores nothing in a database.
- `resources/views/placeholder.blade.php`, `IndexCommand` and the `placeholder` config key.
- Keep `index-config`, `index-views`, `index-lang` and `index-assets`.

## §5 Writing docs

A docs folder holds one version. Only `.md` files become pages; everything else is supporting material.

```
docs/                                  a branch in a package repo, or docs/{version}/ in an app
├── docs.yaml                          optional: pinned links, group labels, redirects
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
- Titles come from frontmatter or the first heading, so `docs.yaml` is only needed for pinned links, group labels and redirects.
- Frontmatter is validated into a typed object, so a misspelled key fails `index:check` instead of silently doing nothing.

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
| `::: code-group` | Tabs over consecutive code blocks; the reader's choice syncs across the page | VitePress, Starlight |
| `<<< examples/button-variants.blade.php#primary` | Source only, from a region of a real file | VitePress |
| ` ```blade +live ` | Rendered output and its source together | Prezet |
| `<x-index::example file="counter" />` | Live example from a real file (§6) | Filament, Storybook |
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

<x-index::example file="counter" region="usage" />
```

### Rules

- Examples are addressed by file name in the version's `examples/` folder. Index registers that folder as a Livewire namespace, so authors never write internal component names.
- The project's `package` setting tells Index which version is installed, through `Composer\InstalledVersions`. That version runs live; others show snapshots.
- Blade in docs is PHP running on your server. `path` sources are trusted by default; `git` and `disk` sources must set `trusted`. Untrusted projects render Markdown only and show examples as code.
- `php artisan index:check` renders every example and follows every internal link in every version, so a package's CI fails when its documentation breaks.

## §7 Components and kits

Index's views never call a UI library directly. They use about 20 semantic components with stable names and a documented prop API; a kit supplies the markup.

`<x-index::callout variant="warning">` resolves, per project, to the first view that exists: the app's published override, then the project's kit, then the default kit. A kit is a folder of Blade views. `php artisan index:kit mary` scaffolds one with every component stubbed, and a contract test renders every component in every registered kit.

| Semantic component | Default kit | Flux kit |
|---|---|---|
| `sidebar`, `nav.group`, `nav.item` | Tailwind navigation | `flux:sidebar`, `flux:navlist` |
| `callout` | Tailwind with icon | `flux:callout` |
| `badge` | Tailwind | `flux:badge` |
| `breadcrumbs` | Ordered list | `flux:breadcrumbs` |
| `version-switcher` | Alpine menu | `flux:dropdown` + `flux:menu` |
| `card`, `link-card` | Tailwind | `flux:card` |
| `table`, `props-table` | Tailwind | `flux:table` |
| `search` | Dialog with results list | `flux:modal`; `flux:command` when installed |
| `tabs`, `code-group` | Alpine tabs | `flux:tab.group` when installed |
| `details` | `<details>` | `flux:accordion` when installed |
| `toc`, `pager`, `banner`, `steps`, `file-tree`, `example` | Tailwind | Default views in Flux's accent colour |

Tabs, accordion and command palette aren't in Flux's free component set, so the Flux kit checks whether they're installed and falls back to the default kit.

The standalone layout ships a prebuilt stylesheet (`index-assets`), so the workbench needs no Node build. Inside an app layout, the app's own Tailwind build scans Index's views through an `@source` line that `index:install` prints.

## §8 Versions

Version labels are whatever the author writes. Index turns each into a sort key with `composer/semver` — branch lines through `normalizeBranch()`, tags through `normalize()` — and gives it a role.

| Label | Sort key | Stability | Role | Reader sees |
|---|---|---|---|---|
| `3.0.0-beta.2` | `3.0.0.0-beta2` | beta | next | Preview banner; also at `/next/` |
| `3.0.0-alpha.1` | `3.0.0.0-alpha1` | alpha | pre-release | Listed under Pre-releases |
| `2.x` | `2.9999999.9999999.9999999-dev` | stable line | latest | Default; served at unversioned URLs |
| `1.3.x` | `1.3.9999999.9999999-dev` | stable line | maintained | "Older version" banner |
| `0.x` | `0.9999999.9999999.9999999-dev` | stable line | unmaintained | "No longer maintained" banner; `noindex` |

> **Checked:** Output from composer/semver 3.4.4 in this repository. `normalize('2.x')` throws, so branch lines need `normalizeBranch()`. `parseStability('2.x')` reports `stable` while the key ends in `-dev`, so Index stores stability separately from the sort key. `main` becomes `dev-main`, which doesn't order against numbered versions and needs an explicit role.

- `latest` is the highest stable version unless the project sets `default`; `next` is the highest pre-release above it.
- `/docs/widgets/installation` serves latest and `/docs/widgets/1.3.x/installation` serves that version. Aliases such as `/docs/widgets/next/…` redirect to a concrete version. When 3.x becomes latest, 2.x URLs keep working and unversioned URLs move to 3.x.
- The version menu lists only the current project's versions and keeps the reader on the same page, following `redirect_from` when a page moved; otherwise it opens that version's landing page.
- Roles come from config (`status: maintained`) or support dates (`security_until`), so banners change without editing the docs.
- `since: 1.3` in frontmatter, or `<x-index::since version="1.3" />` inline, renders a badge.

## §9 Projects and config

Projects live in `config/index.php`. Each gets its own route group, kit, layout, versions and search index.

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
            'package' => 'acme/widgets',   // its installed version runs examples live
            'trusted' => true,
            'source' => [
                'driver' => 'git',
                'url' => 'https://github.com/acme/widgets.git',
                'path' => 'docs',
            ],
            'versions' => [
                '3.0.0-beta.2' => ['ref' => 'v3.0.0-beta.2'],
                '2.x'          => ['ref' => '2.x'],
                '1.3.x'        => ['ref' => '1.3.x', 'status' => 'maintained'],
                '0.x'          => ['ref' => '0.x', 'status' => 'unmaintained'],
            ],
        ],
        'handbook' => [
            'title' => 'Handbook',
            'prefix' => 'handbook',
            'source' => ['driver' => 'path', 'path' => resource_path('docs/handbook')],
            // versions found from folder names: handbook/1.x, handbook/2.x
        ],
    ],
    'search' => ['driver' => 'local'],
];
```

- Route groups take a domain, a prefix or both and are named `index.{project}.*`, so `route:cache` works and products can share one server or sit on subdomains.
- Access goes through a `viewIndex` gate that receives the project and version — the pattern Horizon uses for `viewHorizon` — so private or pre-release docs can require sign-in.
- With `layout` left as `null`, Index uses `layouts::app` (Livewire 4's default), then `components.layouts.app` (earlier starter kits), then its own standalone layout. The sidebar, table of contents and pager render inside the layout's `$slot`.

## §10 Workbench preview

For package authors, previewing docs takes three steps:

1. Add `onelegstudios/index` as a dev dependency of the package.
2. Set `workbench.start` to `/docs` in `testbench.yaml`.
3. Run `composer serve`.

When Testbench is running (`TESTBENCH_WORKING_PATH` is defined) and no projects are configured, Index registers one from `package_path('docs')`, named after the package in `composer.json`, using the standalone layout. The package's own service provider is loaded, so its components run live in examples.

In the `local` environment the page polls a fingerprint of the docs folder and soft-reloads through Livewire's navigate when a file changes. There's no Node process or file watcher, and it behaves the same on Windows, which this repository's CI covers.

This repository uses the same path: Index's own `docs/` folder is what `composer serve` shows.

## §11 Search and agent outputs

- **Search.** `index:cache` splits pages at their headings into a per-version index. A Livewire ⌘K dialog queries it on the server through a `SearchDriver` contract. The default `local` driver needs no service; a Scout driver can add Meilisearch, Typesense or Algolia later.
- **Agents.** Every project and version serves `llms.txt`, `llms-full.txt` and a `.md` twin of each page (also for `Accept: text/markdown`), with live examples replaced by their source. Page actions offer Copy page and Open in Claude or ChatGPT. An optional `laravel/mcp` server exposes `search-docs` and `read-page` tools.
- **SEO.** Canonical URLs point at the unversioned latest page, sitemaps are generated per project, and unmaintained versions get `noindex`.

## §12 Commands

| Command | What it does |
|---|---|
| `index:install` | Publishes config, detects the app layout and prints the Tailwind `@source` line |
| `index:cache`, `index:clear` | Builds or clears manifests, search indexes and snapshots; runs as part of `optimize` |
| `index:pull {project?}` | Fetches configured git refs into storage, docs folder only |
| `index:publish {project}` | Writes a bundle — Markdown, assets, snapshots, manifest — to a filesystem disk |
| `index:check` | Fails on broken links, invalid frontmatter, missing redirects and examples that throw |
| `index:kit {name}` | Scaffolds a kit with every semantic component stubbed |

## §13 Dependencies

Five runtime additions. The repository's `package-scaffold` skill treats dependency changes as needing approval, so these wait for yours.

| Package | Constraint | Used for | Checked |
|---|---|---|---|
| `livewire/livewire` | `^4.0` | Search, examples, playground, live reload | 4.4.4 requires PHP ^8.1 and Illuminate 10–13 |
| `league/commonmark` | `^2.7` | Markdown, frontmatter, heading anchors, table of contents | 2.10.1 installed through the framework; declare it directly |
| `phiki/phiki` | `^2.2` | Server-side highlighting with VS Code themes, light and dark | 2.2.1 requires PHP ^8.2 and no framework packages |
| `composer/semver` | `^3.4` | Version ordering | 3.4.4 present only through dev tooling today |
| `symfony/yaml` | `^7.2 \|\| ^8.0` | Frontmatter and `docs.yaml` | 8.1 present only through Testbench today |

Suggested, not required: `livewire/flux` for the Flux kit, `laravel/mcp` for the MCP server, `laravel/scout` for hosted search.

## §14 Milestones

**M0 — Groundwork**
Remove skeleton placeholders, add the approved dependencies, settle the config shape, add multi-version fixture projects and architecture rules.
*Done when* `composer test` passes across the PHP, Laravel and Windows matrix.

**M1 — One version renders**
Path source, loader, typed frontmatter, folder navigation, CommonMark with Phiki, containers, table of contents, default kit, app and standalone layouts, workbench auto-project, live reload.
*Done when* this repository's `docs/` renders at `/docs` under `composer serve`.

**M2 — Versions and projects**
Version value object, roles, banners, aliases, version menu, `{{version}}` links, redirects, per-project route groups, `viewIndex` gate.
*Done when* a fixture with `0.x`, `1.3.x`, `2.x` and `3.0.0-beta.2` routes, orders and switches correctly.

**M3 — Live code**
Blade escaping, `+live` blocks, `<x-index::example>`, snippet imports, Livewire example namespaces, snapshots, `index:check`.
*Done when* a Livewire counter works in the workbench and appears as a static preview for a version that isn't installed.

**M4 — Kits**
Kit resolver, component contract tests, Flux kit with fallbacks, `index:kit`, props playground.
*Done when* the same fixture renders with the default and Flux kits.

**M5 — Search and agent outputs**
Local search and ⌘K dialog, `llms.txt`, `.md` pages, page actions, sitemaps, `index:cache` inside `optimize`.
*Done when* search finds a heading in an older version and `llms.txt` lists every page of the latest one.

**M6 — Remote sources**
Git source with `index:pull` and a webhook, disk bundles with `index:publish`, installed-version detection.
*Done when* one docs site serves two projects pulled from separate repositories.

**M7 — First release**
Index's own docs, README, regenerated Boost skill, changelog and a `0.1.0` tag.
*Done when* the `package-release` checklist passes.

Each milestone leans on the repository's local skills: `package-scaffold` for provider wiring, `package-testing` for coverage, `package-compatibility` whenever dependencies change, and `package-generate-skill` with `package-release` in M7.

## §15 Decisions for you

**D1 — How docs reach the docs site**
Pulling git refs is simplest but needs repository access from the site. Pushing bundles to a disk works for private repositories and CI.
*Recommend:* git first in M6, bundles straight after.

**D2 — Static export**
Should Index also export plain HTML for hosts like GitHub Pages?
*Recommend:* not in v1 — live examples and search need a server.

**D3 — Editing code in the browser**
A full playground means running a reader's Blade on your server.
*Recommend:* props playground only.

**D4 — Default kit**
Tailwind and Alpine by default, or Flux's free components?
*Recommend:* Tailwind by default so Index works without Flux; Flux as an opt-in kit.

**D5 — Translated docs**
Localized content such as `/docs/sv/widgets/…`?
*Recommend:* defer, but keep route patterns open to a locale segment.

### Risks to test first

- Registering Livewire single-file components from a docs folder per version. `Livewire::addNamespace()` is documented for packages; confirm it accepts paths added at runtime.
- Escaping edge cases: `@` in `@tailwindcss/vite` and email addresses, `{{` in Alpine and Vue samples, `@verbatim` inside examples.
- App layouts vary. Some have no `title` slot or `head` stack; `index:install` should detect that and explain the fix.
- Tailwind in host apps: kit views must be scannable, and an app's prefix or theme can clash with the defaults.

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
