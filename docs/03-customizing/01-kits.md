---
description: Change how every component looks with a kit.
---

# Kits

A kit is the set of Blade views that decides how sidebars, callouts and every other component look. The default kit works without any setup, so change only what you need to, and pick the smallest change that does it:

| You want to | Do this | Keep in mind |
|---|---|---|
| Change colours | Change them in your Tailwind theme | Needs your [own layout](/docs/getting-started/installation#step-4-use-your-apps-design) |
| Change one or a few components | [Override them](#override-a-component). **Recommended** | Applies to every project |
| Match an app built with Flux | [The Flux kit](#the-flux-kit) | Needs `livewire/flux` and your own layout. Some components keep the default look |
| Change most components, or give projects different looks | [Your own kit](#your-own-kit) | You maintain its views |
| Change the page structure itself | Publish every view with `rubric-views` | Published views don't follow package updates, so we advise against it |

## Override a component

Create a view named after the component, and it replaces that component's markup everywhere. This changes the badge:

```blade title="resources/views/vendor/rubric/overrides/badge.blade.php"
<span {{ $attributes->class('rounded bg-indigo-600 px-1.5 text-xs text-white') }}>{{ $slot }}</span>
```

Your Tailwind build has to generate the classes you use, so do this in your [own layout](/docs/getting-started/installation#step-4-use-your-apps-design). The standalone layout's stylesheet holds only the classes the default kit uses.

The [table below](#components-and-their-props) lists every component and the props it receives. If the site has cached pages, run `php artisan rubric:clear` to see the change.

## Choose a kit

Choose a kit per project:

```php title="config/rubric.php"
'widgets' => [
    // ...
    'kit' => 'flux',
],
```

## Which view is used

Each component renders the first of these views that exists:

1. `resources/views/vendor/rubric/overrides/{component}.blade.php`, your markup for every project and kit
2. the project's kit
3. the default kit

A kit therefore only needs the views it changes. Components with dots, such as `nav.item`, live in folders: `nav/item.blade.php`.

## The default kit

The default kit uses Tailwind and Alpine and needs nothing else. The standalone layout ships a prebuilt stylesheet for it. Inside your own layout, let your Tailwind build scan Rubric's views:

```css title="resources/css/app.css"
@source "../../vendor/onelegdev/rubric/resources/views";
```

The default kit's classes use these colours from Tailwind's palette: `amber`, `black`, `emerald`, `indigo`, `red`, `sky`, `white` and `zinc`. Your theme can change their values, and the kit follows. A theme that drops one, for example with `--color-*: initial`, leaves the kit without the classes that use it, so define every family above when you replace the palette.

The kit's classes have no prefix. If your stylesheet sets one, such as `@import "tailwindcss" prefix(tw)`, your build skips them and Rubric's views render unstyled. Use the standalone layout, which ships its own stylesheet, or a kit written with your prefix. `rubric:install` warns when it finds a prefix.

## The Flux kit

`'kit' => 'flux'` renders the sidebar, breadcrumbs, callouts, banners, badges, cards, link cards, tables, version menu, props table, playground, page actions and search button with [Flux](https://fluxui.dev) components. It needs `livewire/flux` and a layout that loads Flux's styles and scripts, so use it with your app's layout rather than the standalone one.

Accordions are part of Flux Pro, so `::: details` uses Flux's accordion only when it is installed and the default disclosure otherwise. Components Flux has no counterpart for, such as the table of contents, the pager, steps, file trees and the search dialog, use the default kit. So do tabs and code groups: Flux's tabs are part of Flux Pro, and code groups need the default tabs to sync the reader's choice.

## Your own kit

Scaffold a kit with every component stubbed:

```bash
php artisan rubric:kit mary
```

This writes a view per component to `resources/views/vendor/rubric/kits/mary/`. Each stub lists the component's props and includes the default markup, so the kit works at once. Replace the stubs you want to change and delete the rest: deleted views fall back to the default kit, and stay up to date with the package. Pass `--copy` to start from a copy of the default markup instead.

Then set `'kit' => 'mary'` on the project.

## Components and their props

| Component | Props |
|---|---|
| `badge` | slot |
| `banner` | `status`, `href` |
| `breadcrumbs` | `items`: a list of `label` and an optional `href`; the last is the current page |
| `callout` | `variant`, `title`, slot |
| `card` | `title`, slot |
| `code` | `title`, `language`, slot |
| `code-group` | slot of `tab` panels |
| `details` | `title`, slot |
| `example` | `preview`, `static`, slot |
| `file-tree` | `entries`: a list of `name`, `directory`, `comment`, `highlighted`, `children`, read from the slot's nested list |
| `link-card` | `title`, `href`, `description` or slot |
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
| `steps` | slot holding an ordered list |
| `tab` | `label`, slot |
| `table` | `columns`, `rows` |
| `tabs` | `sync`, slot of `tab` panels |
| `toc` | `headings` |
| `version-switcher` | `versions`, `current` |

Keep the `data-` attributes the default views set, such as `data-variant` on callouts and `data-current` on the current page: tests and styles rely on them. A kit's `tab` must register its panel with `app(\Onelegdev\Rubric\Kits\Tabs::class)->add($label)`, and its `tabs` must take them with `take()`, as the default views do. `rubric:check` fails when a project names a kit that doesn't exist.
