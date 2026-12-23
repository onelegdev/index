---
description: Every Artisan command Rubric adds.
---

# Commands

| Command | Where it runs | What it does |
|---|---|---|
| `rubric:install` | Once, in your app, and after layout changes | Publishes the config, checks the app layout and prints the Tailwind `@source` line |
| `rubric:cache` | Production, during `optimize` | Builds the manifest and search index of every version of every project, and drops rendered pages |
| `rubric:clear` | During `optimize:clear` | Clears cached manifests, search indexes, bundles and rendered pages |
| `rubric:check {project?}` | CI | Renders every page and example and follows every internal link, failing on anything broken |
| `rubric:snapshot {project} {version}` | Before a version folder stops being installed | Stores static previews of a version's examples in its `.snapshots/` folder |
| `rubric:publish {project}` | A package's CI | Bundles a version's docs and snapshots, or every version folder, and delivers them to a docs site |
| `rubric:pull {project?}` | The docs site | Fetches the docs folder of each configured git ref |
| `rubric:secret {project?}` | The docs site | Generates a webhook secret and adds it to `.env` |
| `rubric:kit {name}` | Once, in your app | Scaffolds a kit with every component stubbed |

Most apps need three of them: `rubric:install` once, `rubric:check` in CI and Laravel's own `optimize` on deploy, which runs `rubric:cache`.

In a package, run them through Testbench: `vendor/bin/testbench` instead of `php artisan`. In a fresh checkout, such as in CI, set `CACHE_STORE=array` for `rubric:check`, `rubric:snapshot` and `rubric:publish --disk`, because the workbench's cache table doesn't exist there.

## rubric:install

```bash
php artisan rubric:install
php artisan rubric:install --force
```

Publishes `config/rubric.php`, keeping a file that exists unless you pass `--force`. Then finds the layout each project renders in, whether one it names or your app's `layouts::app` or `components.layouts.app`, and warns when it doesn't echo `$slot`, `$title`, or the description, canonical and noindex tags, with the lines to add. It also warns when the layout, or a view of your app that it includes, reads the signed-in user without checking that there is one, unless the project's `middleware` requires `auth`. It reads the files without rendering them, so still open a page while signed out. Last, it prints the `@source` line that lets your Tailwind build scan Rubric's views, relative to `resources/css/app.css`, unless that file already has it, and warns when that file gives Tailwind's classes a prefix. It changes no file but the config. See [installation](/docs/getting-started/installation#step-4-use-your-apps-design).

## rubric:cache and rubric:clear

Rubric registers both with `optimize` and `optimize:clear`, so a deploy that runs `php artisan optimize` needs no extra step. `rubric:cache` fails on a project whose config can't be read, which stops the deploy. Everything they build lives in the cache store set by `RUBRIC_CACHE_STORE`, and pages rebuild on their own when docs change, so neither is needed in local development. See [search](/docs/serving/search).

Cached manifests, search indexes and rendered pages, including the Markdown that `.md` URLs and `llms-full.txt` serve, are kept under a fingerprint of each version's files. Outside local development, a docs folder in your app is read at most once per request to work that fingerprint out. `rubric:cache` records it, and from then on requests read no folder until the next `rubric:cache` or `rubric:clear`, as `config:cache` does for config. A deploy that runs `optimize` is therefore all you need. If you change docs on a server without it, run `php artisan rubric:cache`. Delivered docs (`git` and `disk`) are keyed by their revision and never need this.

Rendered pages also depend on your views, translations, kits and config, so `rubric:cache` drops them, and a deploy renders each page once more. A page is cached once for each locale it's read in, because callout titles and table headings are translated while it renders. Pages where Blade ran, such as those with live examples, are never cached. If you change a kit, an override or a translation on a server without running `optimize`, run `php artisan rubric:clear`.

## rubric:check

```bash
php artisan rubric:check
php artisan rubric:check widgets
```

Fails on project config that can't be read, including unknown keys and values of the wrong type, settings in `config/rubric.php` that are misspelled or name a disk, cache store or queue connection the app doesn't define, layouts and kits that don't exist, invalid frontmatter and `docs.yaml`, broken internal links and redirects, pages that one of the app's own routes hides, missing snippets, and examples and playgrounds that throw. Warns when a version that isn't installed has examples but no snapshots, and when a project sets `package` but no version matches the installed version. Run it in CI so broken docs fail the build. See [live code](/docs/writing-docs/live-code#checking-docs).

## rubric:snapshot

```bash
php artisan rubric:snapshot widgets 1.x
```

Renders every example and `+live` block of a version folder against the installed code and writes the HTML to that folder's `.snapshots/`. Commit the folder with the docs. See [versions that aren't installed](/docs/writing-docs/live-code#versions-that-arent-installed).

## rubric:publish

```bash
vendor/bin/testbench rubric:publish widgets --url=https://docs.example.com/rubric/webhook
```

| Option | What it does |
|---|---|
| `--label=1.x` | The version to publish as. Read from the branch alias in `composer.json`, the branch or the tag when left out, so `v1.4.0` becomes `1.4.0` unless you pass `1.x`. Refused for a project that keeps its versions as folders, whose folders name them |
| `--url=` | The docs site's webhook. The bundle is uploaded to it, or with `--disk` the webhook is told to clear its cache |
| `--disk=s3` | Writes the bundle straight into a disk the docs site reads, such as a bucket |

A project whose `docs.yaml` declares version folders is published whole: every folder goes in one bundle, which replaces the project's versions on the docs site. See [version folders on one branch](/docs/serving/delivering-docs#version-folders-on-one-branch).

When the network fails or the docs site answers `429` or a `5xx` status, the request is sent twice more, after one and after five seconds, signed anew each time. Any other refusal fails the command at once.

`RUBRIC_WEBHOOK_SECRET` must hold the docs site's secret. See [delivering docs](/docs/serving/delivering-docs#publish-from-a-packages-ci).

## rubric:pull

```bash
php artisan rubric:pull
php artisan rubric:pull gadgets --ref=main
```

Shallow-clones each ref of every `git` project, or of one project, and keeps only its docs folder. Refs whose commit hasn't moved are skipped. `--ref` pulls only the versions on that branch or tag. See [pull from git](/docs/serving/delivering-docs#pull-from-git).

## rubric:secret

```bash
php artisan rubric:secret
php artisan rubric:secret widgets
php artisan rubric:secret --show
```

Generates a random secret, adds it to `.env` and prints it, so you can save the same one in the package's CI. Without a project it sets `RUBRIC_WEBHOOK_SECRET`, which signs for every project without a secret of its own. With one it sets a variable named after the project's handle, such as `RUBRIC_WIDGETS_SECRET`, and prints the line for `config/rubric.php` when the project has no secret there.

A secret that is already set is kept unless you pass `--force`. `--show` prints a new secret and changes no file, for a host that keeps environment variables in its dashboard. See [delivering docs](/docs/serving/delivering-docs#step-1-prepare-the-docs-site).

## rubric:kit

```bash
php artisan rubric:kit mary
php artisan rubric:kit mary --copy
```

Writes a view per component to `resources/views/vendor/rubric/kits/mary/`. `--copy` copies the default markup instead of including it, and `--force` overwrites views that exist. See [kits](/docs/customizing/kits#your-own-kit).
