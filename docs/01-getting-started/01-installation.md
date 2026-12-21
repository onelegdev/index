---
description: Install Index and render your first page.
---

# Installation

Index needs PHP 8.3 or later, Laravel 12 or 13 and Livewire 4.

```bash
composer require onelegdev/index
```

Run the installer:

```bash
php artisan index:install
```

It publishes `config/index.php`, finds the layout your pages will render in and prints the Tailwind line described [below](#styling-inside-your-layout). Run it again after you add a project or change a layout, to check them; it keeps a config file that exists unless you pass `--force`.

## Your layout

A project without its own `layout` renders in your app's `layouts::app`, then `components.layouts.app`, and falls back to Index's standalone layout when neither exists. Index passes the layout the page as `$slot` and its browser title as `$title`, along with `$description`, `$canonical` and `$noindex`. `index:install` warns when your layout echoes none of them. A layout that leaves out the title shows the same browser title on every page. A layout without the description, canonical and noindex tags still gets canonical and noindex as response headers, but the page description is lost. Add these lines to the layout's `<head>`:

```blade title="resources/views/layouts/app.blade.php"
<title>{{ $title ?? config('app.name') }}</title>
@isset($description) <meta name="description" content="{{ $description }}"> @endisset
@isset($canonical) <link rel="canonical" href="{{ $canonical }}"> @endisset
@if ($noindex ?? false) <meta name="robots" content="noindex"> @endif
```

## Your first project

Add a project to `config/index.php` and point its source at a folder of Markdown files:

```php title="config/index.php" {3-8}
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

Inside your app's layout, Index's views are styled by your own Tailwind build. Add Index's views to the files Tailwind scans. `index:install` prints this line with the right relative path, or tells you it's already there:

```css title="resources/css/app.css"
@source "../../vendor/onelegdev/index/resources/views";
```

Index's views use Tailwind's default colours and no prefix. If your theme replaces the palette or sets a prefix, see [the default kit](/docs/customizing/kits#the-default-kit).

::: tip
The standalone layout ships a prebuilt stylesheet, so it works without a Node build.
:::

## Publishing resources

Index works without publishing anything else. To change its views or translations, publish them:

```bash
php artisan vendor:publish --tag=index-views
php artisan vendor:publish --tag=index-lang
```

To change how a single component looks, prefer an override or a [kit](/docs/customizing/kits) over publishing every view. The standalone layout's stylesheet is served by Index at `/vendor/index/index.css`. Publishing `index-assets` puts the file at that path in `public/`, so your web server serves it without booting Laravel.
