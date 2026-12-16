---
description: Change how every component looks with a kit.
---

# Kits

Index's pages never call a UI library directly. They use semantic components with stable names, such as `<x-index::callout>` and `<x-index::sidebar>`, and a kit supplies their markup. Choose one per project:

```php title="config/index.php"
'widgets' => [
    // ...
    'kit' => 'flux',
],
```

## Resolution

Each component renders the first of these views that exists:

1. `resources/views/vendor/index/overrides/{component}.blade.php`, your markup for every project and kit
2. the project's kit
3. the default kit

A kit therefore only needs the views it changes. Components with dots, such as `nav.item`, live in folders: `nav/item.blade.php`.

## The default kit

The default kit uses Tailwind and Alpine and needs nothing else. The standalone layout ships a prebuilt stylesheet for it. Inside your own layout, let your Tailwind build scan Index's views:

```css title="resources/css/app.css"
@source "../../vendor/onelegdev/index/resources/views";
```

## The Flux kit

`'kit' => 'flux'` renders the sidebar, callouts, banners, badges, version menu, props table, playground, page actions and search button with [Flux](https://fluxui.dev) components. It needs `livewire/flux` and a layout that loads Flux's styles and scripts, so use it with your app's layout rather than the standalone one.

Accordions are part of Flux Pro, so `::: details` uses Flux's accordion only when it is installed and the default disclosure otherwise. Components Flux has no counterpart for, such as the table of contents, the pager and the search dialog, use the default kit.

## Your own kit

Scaffold a kit with every component stubbed:

```bash
php artisan index:kit mary
```

This writes a view per component to `resources/views/vendor/index/kits/mary/`. Each stub lists the component's props and includes the default markup, so the kit works at once. Replace the stubs you want to change and delete the rest. Pass `--copy` to start from a copy of the default markup instead.

| Component | Props |
|---|---|
| `badge` | slot |
| `banner` | `status`, `href` |
| `callout` | `variant`, `title`, slot |
| `code` | `title`, `language`, slot |
| `details` | `title`, slot |
| `example` | `preview`, `static`, slot |
| `nav.group` | `label`, `collapsible`, `open`, `href`, `title`, `badge`, `current`, slot |
| `nav.item` | `href`, `badge`, `external`, `current`, slot |
| `nav.tabs` | `tabs`: a list of `label`, `href`, `current` |
| `page-actions` | `markdown` |
| `pager` | `previous`, `next` |
| `playground` | `playground`, `code`, `values`, `preview` |
| `props-table` | `props` |
| `prose` | slot |
| `search` | `project`, `query`, `results` |
| `search-trigger` | |
| `sidebar` | `project`, `navigation`, `url`, `current` |
| `toc` | `headings` |
| `version-switcher` | `versions`, `current` |

Keep the `data-` attributes the default views set, such as `data-variant` on callouts and `data-current` on the current page: tests and styles rely on them. `index:check` fails when a project names a kit that doesn't exist.
