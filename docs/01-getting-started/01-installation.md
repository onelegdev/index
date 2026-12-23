---
description: Install Rubric and render your first page.
---

# Installation

Rubric needs PHP 8.3 or later, Laravel 12 or 13 and Livewire 4.

```bash
composer require onelegdev/rubric
```

Run the installer:

```bash
php artisan rubric:install
```

It publishes `config/rubric.php`, finds the layout your pages will render in and prints the Tailwind line described [below](#styling-inside-your-layout). Run it again after you add a project or change a layout, to check them; it keeps a config file that exists unless you pass `--force`.

## Your layout

A project without its own `layout` renders in your app's `layouts::app`, then `components.layouts.app`, and falls back to Rubric's standalone layout when neither exists. Rubric passes the layout the page as `$slot` and its browser title as `$title`, along with `$description`, `$canonical` and `$noindex`. `rubric:install` warns when your layout echoes none of them. A layout that leaves out the title shows the same browser title on every page. A layout without the description, canonical and noindex tags still gets canonical and noindex as response headers, but the page description is lost. Add these lines to the layout's `<head>`:

```blade title="resources/views/layouts/app.blade.php"
<title>{{ $title ?? config('app.name') }}</title>
@isset($description) <meta name="description" content="{{ $description }}"> @endisset
@isset($canonical) <link rel="canonical" href="{{ $canonical }}"> @endisset
@if ($noindex ?? false) <meta name="robots" content="noindex"> @endif
```

## Your first project

Add a project to `config/rubric.php` and point its source at a folder of Markdown files:

```php title="config/rubric.php" {3-8}
return [
    'projects' => [
        'handbook' => [
            'title' => 'Handbook',
            'prefix' => 'handbook',
            'source' => ['driver' => 'path', 'path' => resource_path('docs/handbook')],
        ],
    ],
];
```

Create `resources/docs/handbook/index.md`, and `/handbook` renders it.

## Styling inside your layout

Inside your app's layout, Rubric's views are styled by your own Tailwind build. Add Rubric's views to the files Tailwind scans. `rubric:install` prints this line with the right relative path, or tells you it's already there:

```css title="resources/css/app.css"
@source "../../vendor/onelegdev/rubric/resources/views";
```

Rubric's views use Tailwind's default colours and no prefix. If your theme replaces the palette or sets a prefix, see [the default kit](/docs/customizing/kits#the-default-kit).

::: tip
The standalone layout ships a prebuilt stylesheet, so it works without a Node build.
:::

## Publishing resources

Rubric works without publishing anything else. To change its views or translations, publish them:

```bash
php artisan vendor:publish --tag=rubric-views
php artisan vendor:publish --tag=rubric-lang
```

To change how a single component looks, prefer an override or a [kit](/docs/customizing/kits) over publishing every view. The standalone layout's stylesheet is served by Rubric at `/vendor/rubric/rubric.css`. Publishing `rubric-assets` puts the file at that path in `public/`, so your web server serves it without booting Laravel.
