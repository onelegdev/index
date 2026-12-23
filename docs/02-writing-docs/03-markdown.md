---
description: CommonMark, GitHub Flavored Markdown, containers, code groups and code blocks.
---

# Markdown

Rubric renders [CommonMark](https://commonmark.org) with the GitHub Flavored Markdown additions: tables, task lists, strikethrough and autolinks. Level two to four headings get anchors, and level two and three headings are listed under "On this page".

Everything on this page works in every project, trusted or not. [Components](/docs/writing-docs/components) such as cards and steps need a trusted project.

## Containers

A container starts with three colons and a type, and ends with three colons:

```markdown
::: tip
Publish the config with `php artisan vendor:publish --tag=rubric-config`.
:::
```

::: tip
Publish the config with `php artisan vendor:publish --tag=rubric-config`.
:::

The types are `note`, `info`, `tip`, `warning`, `danger`, `details` and `code-group`. Text after the type replaces the default title:

::: warning Back up first
This command deletes the files in `storage/widgets`.
:::

::: details Why containers instead of HTML?
Containers render through the kit's Blade components, so a different kit can change how every callout looks without editing the docs.
:::

A `code-group` container shows its code blocks as tabs, each named by the block's title, or its language without one. When a reader picks a tab, every code group on the page that has a tab with that label switches to it:

````markdown
::: code-group
```bash title="npm"
npm install
```

```bash title="pnpm"
pnpm install
```
:::
````

::: code-group
```bash title="npm"
npm install
```

```bash title="pnpm"
pnpm install
```
:::

To nest containers, open the outer one with more colons:

```markdown
:::: note
::: tip
Inside a note.
:::
::::
```

## Code blocks

Fenced code is highlighted on the server with Phiki. Add a title and highlight lines in the info string:

````markdown
```php title="config/widgets.php" {2}
return [
    'theme' => 'dark',
];
```
````

```php title="config/widgets.php" {2}
return [
    'theme' => 'dark',
];
```

## Blade stays text

Docs often show Blade, so text in Markdown is never compiled as Blade. `{{ $user->name }}`, `@if` and `hello@example.com` render exactly as written. Only component tags, live examples and `+live` fences run; see [live code](/docs/writing-docs/live-code).
