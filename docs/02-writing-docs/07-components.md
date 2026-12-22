---
description: Tabs, code groups, cards, steps, file trees and tables in trusted docs.
---

# Components

Index's components are Blade tags you write on lines of their own in Markdown. They only render in [trusted projects](/docs/getting-started/configuration#trust); an untrusted project shows them as text. Where Markdown can do the same, prefer it, because it works everywhere:

| You want | Use | Instead of |
|---|---|---|
| A callout | [`::: tip`](/docs/writing-docs/markdown#containers) | `<x-index::callout>` |
| Code in tabs | [`::: code-group`](/docs/writing-docs/markdown#containers) | `<x-index::code-group>` |
| A table | A Markdown table | `<x-index::table>` |

Tabs, cards, steps and file trees have no Markdown counterpart. Each component renders through the project's kit. Leave a blank line after an opening tag and before a closing one, so the Markdown between them renders.

## Tabs

Wrap each panel in `<x-index::tab>`; its `label` names the tab:

```markdown
<x-index::tabs>
<x-index::tab label="Composer">

Run `composer require onelegdev/index`.

</x-index::tab>
<x-index::tab label="Path repository">

Add the package folder to `repositories` in `composer.json`.

</x-index::tab>
</x-index::tabs>
```

<x-index::tabs>
<x-index::tab label="Composer">

Run `composer require onelegdev/index`.

</x-index::tab>
<x-index::tab label="Path repository">

Add the package folder to `repositories` in `composer.json`.

</x-index::tab>
</x-index::tabs>

Tabs with the same `sync` value follow each other: picking a tab in one picks the tab with the same label in the others.

## Code groups

A code group is tabs over code blocks. When a reader picks a tab, every code group on the page that has a tab with that label switches to it. The [`::: code-group` container](/docs/writing-docs/markdown#containers) is shorter and works in untrusted docs too; the component lets a panel hold more than code.

````markdown
<x-index::code-group>
<x-index::tab label="npm">

```bash
npm install
```

</x-index::tab>
<x-index::tab label="pnpm">

```bash
pnpm install
```

</x-index::tab>
</x-index::code-group>
````

<x-index::code-group>
<x-index::tab label="npm">

```bash
npm install
```

</x-index::tab>
<x-index::tab label="pnpm">

```bash
pnpm install
```

</x-index::tab>
</x-index::code-group>

## Cards

A card frames a short block, with an optional `title`. A link card leads to another page:

```markdown
<x-index::card title="Versions">
Branches or folders, each with its own sidebar.
</x-index::card>

<x-index::link-card title="Kits" href="/docs/customizing/kits" description="Change how every component looks." />
```

<x-index::card title="Versions">
Branches or folders, each with its own sidebar.
</x-index::card>

<x-index::link-card title="Kits" href="/docs/customizing/kits" description="Change how every component looks." />

Links to pages on the same site open with `wire:navigate`; links to other sites open normally.

## Steps

Steps number an ordered list and draw a line from each step to the next:

```markdown
<x-index::steps>

1. Install the package.
2. Publish the config.
3. Open `/docs`.

</x-index::steps>
```

<x-index::steps>

1. Install the package.
2. Publish the config.
3. Open `/docs`.

</x-index::steps>

## File trees

A file tree draws a nested list as folders and files. A name ending with `/`, or an item with a nested list, is a folder. Text after the name is a comment, and a bold name is highlighted:

```markdown
<x-index::file-tree>

- docs/
  - **index.md** the home page
  - 01-getting-started/
    - 01-installation.md
- composer.json

</x-index::file-tree>
```

<x-index::file-tree>

- docs/
  - **index.md** the home page
  - 01-getting-started/
    - 01-installation.md
- composer.json

</x-index::file-tree>

## Tables

Markdown tables cover most needs. `<x-index::table>` draws one through the kit from data, such as rows a view builds:

```blade
<x-index::table :columns="['Command', 'Does']" :rows="[['index:check', 'Validates every project'], ['index:cache', 'Warms the caches']]" />
```

<x-index::table :columns="['Command', 'Does']" :rows="[['index:check', 'Validates every project'], ['index:cache', 'Warms the caches']]" />

## Breadcrumbs

Pages inside a group or tab show breadcrumbs above the content, from the sidebar's groups, as on this page. Override `breadcrumbs` in a kit to change or hide them. Each item has a `label` and an optional `href`; the last item is the current page:

```blade
<x-index::breadcrumbs :items="[['label' => 'Customizing', 'href' => '/docs/customizing/kits'], ['label' => 'Kits']]" />
```

<x-index::breadcrumbs :items="[['label' => 'Customizing', 'href' => '/docs/customizing/kits'], ['label' => 'Kits']]" />
