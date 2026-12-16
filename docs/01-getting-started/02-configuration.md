---
description: Projects, routes and layouts in config/index.php.
---

# Configuration

Each entry under `projects` in `config/index.php` is one documented project with its own routes, layout and docs folder.

```php title="config/index.php"
'widgets' => [
    'title' => 'Widgets',
    'domain' => null,
    'prefix' => 'docs/widgets',
    'middleware' => ['web'],
    'layout' => null,
    'trusted' => true,
    'source' => [
        'driver' => 'path',
        'path' => resource_path('docs/widgets'),
    ],
],
```

## Routes

Every project gets one route group, named `index.{project}.*`, so `php artisan route:cache` works. Use `prefix`, `domain` or both to place it, for example on a subdomain:

```php
'domain' => 'docs.example.com',
'prefix' => '',
```

Link to a page from anywhere in your app with the facade:

```php
Index::url('widgets', 'getting-started/installation');
```

## Layout

With `layout` left as `null`, Index looks for a layout in this order:

1. `layouts::app`, the default layout of Livewire 4 starter kits
2. `components.layouts.app`, used by earlier starter kits
3. Index's own standalone layout

The page receives `$slot` and `$title`, the same variables a Livewire page passes to its layout. Set `layout` to a view name to choose one yourself.

## Trust

Markdown is rendered with raw HTML allowed. Set `trusted` to `false` for docs you don't control, and their HTML is escaped instead.
