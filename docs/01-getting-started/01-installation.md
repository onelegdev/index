---
description: Install Index and render your first page.
---

# Installation

Index needs PHP 8.3 or later, Laravel 12 or 13 and Livewire 4.

```bash
composer require onelegdev/index
```

Publish the config file:

```bash
php artisan vendor:publish --tag=index-config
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

Inside your app's layout, Index's views are styled by your own Tailwind build. Add Index's views to the files Tailwind scans:

```css title="resources/css/app.css"
@source "../../vendor/onelegdev/index/resources/views";
```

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
