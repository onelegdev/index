---
description: CommonMark, GitHub Flavored Markdown, containers and code blocks.
---

# Markdown

Index renders [CommonMark](https://commonmark.org) with the GitHub Flavored Markdown additions: tables, task lists, strikethrough and autolinks. Level two to four headings get anchors, and level two and three headings are listed under "On this page".

## Containers

A container starts with three colons and a type, and ends with three colons:

```markdown
::: tip
Publish the config with `php artisan vendor:publish --tag=index-config`.
:::
```

::: tip
Publish the config with `php artisan vendor:publish --tag=index-config`.
:::

The types are `note`, `info`, `tip`, `warning`, `danger` and `details`. Text after the type replaces the default title:

::: warning Breaking change
`Index::url()` now takes the project first.
:::

::: details Why containers instead of HTML?
Containers render through the kit's Blade components, so a different kit can change how every callout looks without editing the docs.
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
