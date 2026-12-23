---
title: Workbench preview
description: Write and preview a package's docs inside the package's own repository.
---

# Workbench preview

A package has no app of its own to show docs in. [Orchestra Testbench](https://packages.tools/testbench) gives it one, called the workbench, and Rubric renders the package's `docs/` folder there. Readers get the docs later, from a [docs site](/docs/serving/delivering-docs).

## Step 1: Install Rubric and Testbench

Run this in the package's repository:

```bash
composer require --dev onelegdev/rubric orchestra/testbench
```

If the package has no `testbench.yaml` yet, create the workbench. This also adds the `composer serve` script:

```bash
vendor/bin/testbench workbench:install
```

## Step 2: Write a page

```markdown title="docs/index.md"
# Widgets

Buttons and modals for Livewire.
```

## Step 3: Open the docs

Make the workbench start at the docs:

```yaml title="testbench.yaml"
workbench:
  start: '/docs'
```

```bash
composer serve
```

Open the address it prints. You need no `config/rubric.php`: when no projects are configured, Rubric registers `docs/` at `/docs`. The project's handle is the package's name without its vendor, so `acme/widgets` becomes `widgets`. It uses the standalone layout.

When you save a file, the open page reloads. There's no Node process or file watcher to run.

## Step 4: Use the docs site's URL

Skip this step if the docs site will serve the package at `/docs` too.

Links between pages start with the project's prefix. If the preview lives at `/docs` and the docs site at `/docs/widgets`, a link that works in one is broken in the other. Give the workbench the same prefix as the docs site by configuring the project in the workbench's service provider:

```php title="workbench/app/Providers/WorkbenchServiceProvider.php"
public function register(): void
{
    config(['rubric.projects' => [
        'widgets' => [
            'title' => 'Widgets',
            'prefix' => 'docs/widgets',
            'layout' => 'rubric::layouts.standalone',
            'source' => ['driver' => 'path', 'path' => dirname(__DIR__, 3).'/docs'],
        ],
    ]]);
}
```

Register the provider, and start at the new address:

```yaml title="testbench.yaml"
providers:
  - Workbench\App\Providers\WorkbenchServiceProvider

workbench:
  start: '/docs/widgets'
```

Use the same handle, here `widgets`, on the docs site.

## Step 5: Check the docs in CI

```bash
CACHE_STORE=array vendor/bin/testbench rubric:check
```

`CACHE_STORE=array` is needed because the workbench caches in a database that a fresh checkout doesn't have. Without it, the command fails with `no such table: cache`.

## Next steps

- [Show running examples](/docs/writing-docs/live-code) of the package's components.
- [Publish the docs](/docs/serving/delivering-docs) to a docs site from CI.
- [Plan branches and releases](/docs/serving/package-workflow) so the docs match what readers install.
