---
description: Install Rubric, render your first page and put it in your app's layout.
---

# Installation

This guide adds docs to a Laravel app: you install Rubric, write a page, move it into your app's design and prepare it for production. Follow the steps in order; you have a working page after step 3.

Documenting a package instead? Start with the [workbench preview](/docs/getting-started/workbench-preview).

## Requirements

- PHP 8.3 or later
- Laravel 12 or 13
- Livewire 4, which Composer installs with Rubric if your app doesn't have it

## Step 1: Install Rubric

```bash
composer require onelegdev/rubric
php artisan rubric:install
```

The installer publishes `config/rubric.php`, tells you which layout your pages will render in and prints a line for your Tailwind stylesheet. You need the last two in step 4, so ignore any warnings for now.

## Step 2: Add a project

A project is one set of docs with its own URL. Add one under `projects` in `config/rubric.php`:

```php title="config/rubric.php" {2-7}
'projects' => [
    'handbook' => [
        'title' => 'Handbook',
        'prefix' => 'handbook',
        'layout' => 'rubric::layouts.standalone',
        'source' => ['driver' => 'path', 'path' => resource_path('docs/handbook')],
    ],
],
```

- `handbook` is the project's handle, which commands and links use.
- `prefix` is its URL, here `/handbook`.
- `layout` starts you off in Rubric's own layout, which needs no Node build. You replace it in step 4.
- `source` is the folder that holds the Markdown files.

## Step 3: Write your first pages

Create two files:

```markdown title="resources/docs/handbook/index.md"
# Handbook

Welcome. Start with your [first day](/handbook/getting-started/first-day).
```

```markdown title="resources/docs/handbook/01-getting-started/01-first-day.md"
# First day

::: tip
Ask for your laptop at the front desk.
:::
```

Open `/handbook` in your browser. You see the page with a sidebar, a search button and a link to the second page. Folder names became the sidebar and the URL, and the `01-` prefixes only set the order.

While your app runs in the `local` environment, an open page reloads itself when you save its file.

## Step 4: Use your app's design

Docs look best inside a layout of your app, with your header, footer and theme. We recommend a layout made for docs, because an app's main layout is often a dashboard that only works for signed-in users.

### Create the layout

```blade title="resources/views/layouts/docs.blade.php"
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ?? config('app.name') }}</title>
        @isset($description) <meta name="description" content="{{ $description }}"> @endisset
        @isset($canonical) <link rel="canonical" href="{{ $canonical }}"> @endisset
        @if ($noindex ?? false) <meta name="robots" content="noindex"> @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-white text-zinc-700 antialiased dark:bg-zinc-950 dark:text-zinc-300">
        {{-- Your site's header --}}

        <main>
            {{ $slot }}
        </main>

        {{-- Your site's footer --}}
    </body>
</html>
```

Rubric fills in `$slot`, `$title`, `$description`, `$canonical` and `$noindex`.

### Let Tailwind style Rubric's views

Inside your layout, your own Tailwind build styles the docs. Add the line that `rubric:install` printed below the `tailwindcss` import, then build:

```css title="resources/css/app.css"
@import "tailwindcss";
@source "../../vendor/onelegdev/rubric/resources/views";
```

```bash
npm run build
```

Without the `@source` line the pages work but look unstyled.

### Choose the layout

```php title="config/rubric.php"
'layout' => 'layouts::docs',
```

Run `php artisan rubric:install` again. It now checks this layout and the stylesheet, and says what is missing. It also warns when a layout that guests can see needs a signed-in user. It keeps your config file.

### Other layouts

| `layout` | Choose it when | What you give up |
|---|---|---|
| `'layouts::docs'`, a layout of your own | You want docs that match your site. **Recommended.** | Nothing, but you maintain the layout |
| `null`, your app's main layout | That layout works for everyone who may read the docs, signed in or not | Pages fail with a server error for guests if the layout reads `auth()->user()`, as the sidebar of Laravel's Livewire starter kit does |
| `'rubric::layouts.standalone'` | You want docs without a Node build, or your Tailwind classes have a prefix | Your header, footer and theme, and the [Flux kit](/docs/customizing/kits#the-flux-kit) |

With `null`, Rubric uses `layouts::app` or `components.layouts.app`, and the standalone layout when the app has neither. See [configuration](/docs/getting-started/configuration#layout) for the details.

## Step 5: Check the docs

```bash
php artisan rubric:check
```

This renders every page and fails on broken links, invalid frontmatter and mistakes in the config. Run it in CI too, so broken docs never reach production. It doesn't render your layout, so also open a page once while signed out.

## Step 6: Deploy

Run Laravel's `optimize` command when you deploy, after building your assets:

```bash
php artisan optimize
```

Rubric hooks into it and builds its page list and search index. Run it on every deploy: once it has run, Rubric looks for changed docs only the next time it runs.

::: warning Docs are public
Anyone can read them unless you say otherwise. To limit who can, add `auth` to the project's `middleware` or define a [`viewRubric` gate](/docs/getting-started/configuration#access).
:::

## When something looks wrong

| You see | Do this |
|---|---|
| A server error only when signed out | The layout expects a signed-in user. Use a [layout of your own](#create-the-layout) |
| "Vite manifest not found" | Run `npm run build`, or keep `npm run dev` running |
| Pages without styling | Add the [`@source` line](#let-tailwind-style-rubrics-views) and build again |
| The same browser title on every page | Echo `$title` in the layout's `<head>` |
| A `404` on a page that exists | Check that no folder or file in its path starts with `_` or `.`, and run `php artisan route:clear` if you changed `prefix` with cached routes |
| Old content in production | Run `php artisan optimize` |

## Next steps

- [Organize your pages](/docs/writing-docs/pages-and-navigation) into groups and tabs.
- [Write callouts and code blocks](/docs/writing-docs/markdown).
- [Show running examples](/docs/writing-docs/live-code) of your components.
- [Change how the docs look](/docs/customizing/kits).
