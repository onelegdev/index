# Oneleg Rubric: decisions

Milestones and decisions behind `onelegdev/rubric`, moved here from `PLAN.md` on 20 December 2026. The design they implement is in [design.md](design.md); what is still to do is in [todo.md](todo.md).

The *Shipped* notes say what each milestone actually built, which is often more precise than the design, and they explain why the code looks the way it does. Later changes are in the [reviews](reviews/) and in each PR.

## Milestones

Each milestone has a *Done when* criterion, which the feature test named in its comment checks, and *Shipped* notes on what was built and why it differs from the design.

**M0 — Groundwork**
Remove skeleton placeholders, add the approved dependencies, settle the config shape, add multi-version fixture projects and architecture rules.
*Done when* `composer test` passes across the PHP, Laravel and Windows matrix.

**M1 — One version renders**
Path source, loader, typed frontmatter, folder navigation, CommonMark with Phiki, containers, table of contents, default kit, app and standalone layouts, workbench auto-project, live reload.
*Done when* this repository's `docs/` renders at `/docs` under `composer serve`.
*Shipped:* Markdown output is not compiled as Blade until M3 adds the escaper. Containers and code frames render the kit's Blade views while the Markdown is rendered, and everything else stays inert HTML. Kit views are fixed to `default` until the M4 resolver.

**M2 — Versions and projects**
Version value object, declared version folders, roles, banners, aliases, version menu, `{{version}}` links, redirects, per-project route groups, `viewRubric` gate.
*Done when* a fixture with `0.x`, `1.3.x`, `2.x` and `3.0.0-beta.2` routes, orders and switches correctly.
*Shipped:* Each project keeps one catch-all route, so `route:cache` works; the first path segment picks a version label or an alias (`latest`, `next`, or `aliases` per version), and anything else is a page of latest. Labels that aren't version numbers, such as `main`, are rejected. Versions above latest are next or pre-release; older ones are maintained unless declared unmaintained or past `security_until`. A path project can also declare `versions` in the `docs.yaml` at its docs root, which the workbench preview relies on. Unmaintained versions send `X-Robots-Tag: noindex`, because an app layout may have no `head` stack. Canonical URLs wait for M5, and the `since` badge for M3.

**M3 — Live code**
Blade escaping, `+live` blocks, `<x-rubric::example>`, snippet imports, Livewire example namespaces, snapshots, `rubric:snapshot`, root-package version detection, `rubric:check`.
*Done when* a Livewire counter works in the workbench and appears as a static preview for a version that isn't installed.
*Shipped:* The escaper never rewrites text. Live pieces become placeholders that carry a per-render nonce; every run of HTML between them is handed to the Blade view as data and echoed raw, so `@`, `{{`, `@verbatim` and `<?php` stay text wherever they appear. Pages without live pieces skip Blade. CommonMark doesn't treat `x-rubric::callout` or `livewire:counter` as HTML tag names, so Rubric parses component tags itself, as blocks and inline, and still applies GitHub Flavored Markdown's disallowed-tag filter around them. `<x-rubric::example>` must sit on a line of its own and is handled while parsing, so untrusted projects show it as source. Each live version's `examples/` folder is registered as a view and Livewire namespace (`rubric-widgets-2-x`) when a page renders it, and again on a Livewire update request that carries one of its components, so Livewire finds them again; other requests to the app never load docs. Without `package`, latest runs live. With it, the version that covers the installed version or one of its aliases runs live, the most specific label first. For the root package, the branch alias is also read from its `composer.json`. `+live` snapshots are keyed by a hash of their code, so an edited block shows its source until the version is frozen again. Snapshots drop every `wire:` attribute.

**M4 — Kits**
Kit resolver, component contract tests, Flux kit with fallbacks, `rubric:kit`, props playground.
*Done when* the same fixture renders with the default and Flux kits.
*Shipped:* Each `<x-rubric::*>` view includes the view the resolver picks: `rubric::overrides.{component}` (the app's `views/vendor/rubric/overrides/`), then `rubric::kits.{kit}.{component}`, then the default kit. A kit is a folder under `kits/` in the package or the app's `views/vendor/rubric/kits/`, so it needs only the views it changes, and `rubric:kit` writes stubs there that include the default markup (`--copy` copies it). Pages, Markdown, snapshots and playground updates render inside `KitResolver::using($project->kit)`; an unknown kit, or `flux` without `livewire/flux`, fails the page and `rubric:check`. The Flux kit covers the sidebar, nav items and groups, callouts, banners, badges, version menu, props table and playground; `details` uses Flux Pro's accordion from a separate view, because Blade resolves `<flux:accordion>` when it compiles even inside `@if`. Code, examples, prose, table of contents and pager use the default kit's views, and the Flux kit needs the app's layout for Flux's styles. Playgrounds are declared in `examples/{name}.yaml` (`select`, `boolean`, `text`; a prop named `slot` fills the slot) and placed with `<x-rubric::playground file="…" />`. Values are bound into the component, never written into Blade, and fall back to their default when they don't fit. Versions that don't run live show the props table and default usage. Flux's form controls read `$errors`, so the Flux playground shares an empty bag when no middleware did. The contract test renders all 15 components in both kits; `livewire/flux` is a dev dependency and suggested. Breadcrumbs, cards, tabs and code groups are still to come with the pages that need them.

**M5 — Search and agent outputs**
Local search and ⌘K dialog, `llms.txt`, `.md` pages, page actions, sitemaps, `rubric:cache` inside `optimize`.
*Done when* search finds a heading in an older version and `llms.txt` lists every page of the latest one.
*Shipped:* Pages are split at level-two and level-three headings while parsing, never rendering, so no example runs. Code, examples and raw HTML aren't indexed. Each version's index sits in the configured cache store as plain arrays (Laravel 13 can refuse to unserialize objects), together with a fingerprint of the version's files: an edited page is indexed again on the next search, so local development needs no step and `rubric:cache` only warms the cache. Manifests and rendered pages aren't cached yet; that waits for M6. The `local` driver needs every query word to start a word of the section, its heading or its page title, and ranks titles and headings first; `rubric.search.driver` also takes a class implementing `SearchDriver`. The dialog is one Livewire component per page, opened by ⌘K or by the `search-trigger` buttons through an `rubric-search` event, and asks `viewRubric` on every query. `.md` URLs (`index.md` for a home page) and `Accept: text/markdown` serve the page with examples, snippets and playgrounds as source, `+live` dropped and `{{version}}` filled; `llms.txt` lists pages in sidebar order and links other versions' files. Canonical URLs follow `redirect_from` into latest and are also sent as a `Link` header with the Markdown alternate. Sitemaps list canonical URLs only. Page actions copy the Markdown and open it in Claude or ChatGPT; the Flux kit covers them and the search button, and the dialog uses the default kit. Fixing `optimize` exposed an M4 bug: `view:cache` compiles every namespaced view, so the Flux Pro accordion view moved to `resources/flux-pro`, registered only when Flux Pro is installed. The `laravel/mcp` server from §11 is left for later.

**M6 — Remote sources**
This milestone adds:
- the storage disk and caches in Laravel's cache store;
- bundles from `rubric:publish`, uploaded or written to a bucket;
- the signed webhook;
- the git source with `rubric:pull`;
- installed-version detection.

*Done when* one docs site serves two projects published from separate repositories, with only `RUBRIC_DISK` changing between a single Forge server and Laravel Cloud. On both hosts, a docs change must go live without redeploying the site.
*Shipped:* Each delivered version is one gzipped JSON bundle (`rubric/{project}/{label}/{revision}.bundle`, base64 file contents, so no zip extension) next to a `versions.json` that names the current revision; a new revision is written before `versions.json` points at it, deliveries to one project take turns under a cache lock, and the old bundle is deleted. Both drivers read through `DiskSource`, whose folders are the delivered labels; a `disk` project serves what it receives, with options from its config, and a `git` project maps labels to refs. The bundle store keeps `versions.json` and each bundle in the cache store, keyed by revision (since the review, file by file, in chunks), and remembers them for one request (it's bound `scoped`, for Octane). Manifests are cached as plain arrays for every source outside `local`, keyed by the source's fingerprint; rendered pages only for delivered sources, under a generation that `rubric:clear` replaces, and never when Blade ran. `rubric:publish` bundles the project's docs with fresh snapshots from a `Snapshotter` that `rubric:snapshot` now shares, labels them through `VersionLabel` (on GitHub Actions from `GITHUB_REF_TYPE`/`GITHUB_REF_NAME`, otherwise from git) and either uploads them or writes them with `--disk` and then sends a `clear` event, trying network errors, 429 and 5xx twice more with a fresh signature each time. The webhook (`POST rubric/webhook`, only with a secret) takes `bundle`, `clear` and `pull` events signed as `t=…,v1=…` over the timestamp and body, refused after five minutes and taken only once (the cache store remembers each signature while it is fresh), and GitHub `push` and `ping` events signed with `X-Hub-Signature-256`; pushes queue a `PullDocs` job for every git project with a version on that ref of that repository. Pushes fold into a pull that is still queued, but one that arrives after a pull has started queues another, and pulls of one project take turns, so an older pull can't store its commit last. `rubric:pull` runs `git ls-remote` first and skips refs whose commit is already stored, otherwise shallow-clones the ref, keeps the docs folder and stores the commit as the revision; it removes stored versions that left the config, rejects refs that could be read as git options, and masks credentials in errors. Delivered projects are untrusted by default and run examples only for the version matching their installed `package` (latest no longer runs live without one), writing that bundle's `examples/` to `storage/framework/index` once per revision. Folder bundles (D6) are refused by `rubric:publish` for now. The hosting checks weren’t redone against current documentation; they are in [todo.md](todo.md#risks-and-checks).

**M7 — First release**
Rubric's own docs, README, regenerated Boost skill, changelog and a `0.1.0` tag.
*Done when* the `package-release` checklist passes.
*Shipped, all but the tag:* The docs home page lists every feature, a Reference group lists every command, the configuration page lists the global keys, and installation covers publishing. The README describes the package, a first project and the workbench preview, and links into `docs/`. The Boost skill is rewritten from the implementation: projects, pages, versions, live code, kits, checks and delivery. `CHANGELOG.md` holds only an empty Unreleased heading whose compare link starts at the root commit: the `update-changelog` workflow refuses a version that already has a heading and leaves anything under Unreleased in place, so the hand-written entries moved to the v0.1.0 release notes, and its first run writes `## [v0.1.0](…/compare/bd72bdb…...v0.1.0)` below Unreleased. The workflow reads the heading from the release's name, so the release must be named after its tag. `rubric:install`, folder bundles (D6) and the MCP server are left for later.

Each milestone leant on the repository's local skills: `package-scaffold` for provider wiring, `package-testing` for coverage, `package-compatibility` whenever dependencies change, and `package-generate-skill` with `package-release` in M7.

## Decisions

**D1 — How docs reach the docs site**
Pushing bundles works on every host — your own server, Forge and Laravel Cloud — with private repositories, and it's the only way older versions get example snapshots. Pulling git refs needs no CI setup, but the site needs repository access.
*Recommend:* bundles first in M6, as the default; git pull straight after, for docs without live examples.
*Done in M6:* both ship.

**D2 — Static export**
Should Rubric also export plain HTML for hosts like GitHub Pages?
*Recommend:* not in v1 — live examples and search need a server.
*Status:* open. There is no static export.

**D3 — Editing code in the browser**
A full playground means running a reader's Blade on your server.
*Recommend:* props playground only.
*Status:* followed. M4 built the props playground and nothing that runs a reader's Blade.

**D4 — Default kit**
Tailwind and Alpine by default, or Flux's free components?
*Recommend:* Tailwind by default so Rubric works without Flux; Flux as an opt-in kit.
*Status:* followed in M4.

**D5 — Translated docs**
Localized content such as `/docs/sv/widgets/…`?
*Recommend:* defer, but keep route patterns open to a locale segment.
*Status:* deferred.

**D6 — Version folders in a package repo**
Should a package be able to keep every version as a folder on one branch instead of one branch per version? This suits packages that maintain only `main` and reuses A's loader. It has costs:
- one publish carries several versions, so removing a version needs a rule;
- older versions never get snapshots;
- publish and check need tests in both modes.

*Recommend:* support it after branch publishing in M6. Declare the mode, and never mix modes within a project.
*Status:* built. `rubric:publish` sends a project that keeps its versions as folders as one folder bundle: no version label, each file under its version's label, and each version's `status`, `security_until` and `aliases`. Only the version that `ExampleResolver::liveVersion()` picks gets fresh snapshots; the others keep their committed `.snapshots/`. The bundle store splits it into one stored bundle per version, each revised by a hash of its own files, and replaces the project's versions with them, so a removed folder removes its version and an unchanged one keeps its file. Each entry in `versions.json` records whether it came as folders, and a project refuses deliveries of the other layout, so modes never mix. Delivered options sit under the config's. A bundle of one version or a pulled ref whose `docs.yaml` declares `versions` is still refused, and so is a `disk` or `git` project whose config declares version folders: the layout comes with the delivery. Pulling version folders from one ref isn't supported.

## Settled risks

- **Registering Livewire single-file components from a docs folder per version.** Settled in M3: Livewire 4.4's finder reads namespaces when it resolves a name, so `Livewire::addNamespace()` works at any time. Rubric registers a live version when its page renders and again when an update request carries one of its components, because update requests resolve the component again.
- **Escaping edge cases: `@` in `@tailwindcss/vite` and email addresses, `{{` in Alpine and Vue samples, `@verbatim` inside examples.** Settled in M3: text is never compiled, so none of these reach Blade. Example files and `+live` fences are compiled as written, as they're meant to be.
