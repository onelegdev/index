---
title: Live code
description: Examples that run, snippets from real files, and Blade components in Markdown.
---

# Live code

Docs about Blade and Livewire are best shown running. Rubric offers three levels, each suited to a different amount of trust in the source:

| | |
|---|---|
| **Snippets** | Source only, imported from real files. Safe for any source. |
| **Live examples** | Blade views and Livewire components rendered beside their highlighted source. |
| **Components** | Blade and Livewire component tags written straight into Markdown. |

Live examples and components only run in trusted projects. Path sources are trusted unless the project sets `trusted` to `false`. Untrusted projects show examples as source and component tags as text.

## Live examples

An example is a file in the `examples/` folder next to the version's pages. A Blade view renders as it is; a Livewire single-file component keeps its state between requests as it would in an app.

```blade title="docs/examples/counter.blade.php"
<?php

use Livewire\Component;

new class extends Component
{
    public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }
};
?>

<div>
    {{-- #region usage --}}
    <button type="button" wire:click="increment">
        Clicked {{ $count }} times
    </button>
    {{-- #endregion --}}
</div>
```

Address the example by its file name, without `.blade.php`. `region` shows only the lines between `#region usage` and `#endregion`:

```markdown
<x-rubric::example file="counter" region="usage" />
```

<x-rubric::example file="counter" region="usage" />

A Blade view works the same way:

<x-rubric::example file="greeting" region="greeting" />

Rubric registers each version's `examples/` folder as a view and Livewire namespace of its own, so authors never write internal component names.

## Inline Blade

Flag a `blade` fence with `+live` to render it above its source:

````markdown
```blade +live
<x-rubric::badge>New</x-rubric::badge>
```
````

```blade +live
<x-rubric::badge>New</x-rubric::badge>
```

## Snippets

`<<<` imports a file, or one region of it, as a code block. Paths are relative to the version's docs folder, and the line numbers in braces are highlighted:

```markdown
<<< examples/counter.blade.php#usage {2}
```

<<< examples/counter.blade.php#usage {2}

Region markers work in any comment syntax: `{{-- #region name --}}`, `// #region name` or `<!-- #region name -->`. They never appear in the output.

## Components in Markdown

A line that starts with a component tag is Blade, and so is a tag inside a paragraph:

```markdown
<x-rubric::callout variant="tip">
Rendered by the kit's callout component.
</x-rubric::callout>

A badge can sit in a sentence: <x-rubric::since version="1.3" />
```

<x-rubric::callout variant="tip">
Rendered by the kit's callout component.
</x-rubric::callout>

A badge can sit in a sentence: <x-rubric::since version="1.3" />

`since: 1.3` in frontmatter shows the same badge above the page.

## Blade stays text

Only component tags, examples and `+live` fences run. Everything else on the page is passed to Blade as data and never compiled, so `{{ $user->name }}`, `@if`, `@tailwindcss/vite` and `hello@example.com` render exactly as written, in prose, code and HTML alike.

## Versions that aren't installed

A Laravel app installs one version of a package, so only one version's examples can run. That is the version that matches the installed version of the project's `package`, read through Composer and its branch aliases, or the latest version when the project sets no `package`.

Other versions show static snapshots, labelled "Static preview". Take them while a version is still installed, just before the next one replaces it:

```bash
php artisan rubric:snapshot widgets 1.x
```

The command renders every example and `+live` block of `1.x` against the current code and writes the HTML to `1.x/.snapshots/`. Commit that folder with the docs. Without snapshots, a version shows its examples as source. Snapshots are static, so Livewire interaction doesn't work in them.

## Checking docs

`rubric:check` renders every page and example in every version and follows every internal link. It fails on invalid frontmatter, broken links and redirects, missing snippets and examples that throw, so a package's CI fails when its docs break:

```bash
php artisan rubric:check
```

It also warns when a version that isn't installed has examples but no snapshots, and when the project sets `package` but no version matches the installed version, so none runs live. It checks the project's config as well, so a misspelled key fails it too.
