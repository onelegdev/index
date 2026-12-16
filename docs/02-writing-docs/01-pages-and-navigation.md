---
title: Pages and navigation
description: How files and folders become pages and a sidebar.
---

# Pages and navigation

Every `.md` file in a docs folder becomes a page. Everything else, such as images and example files, is supporting material.

```text
docs/
├── docs.yaml                     optional: group labels, pinned links and redirects
├── index.md                      /docs
├── 01-getting-started/
│   ├── 01-installation.md        /docs/getting-started/installation
│   └── 02-configuration.md       /docs/getting-started/configuration
└── 02-components/
    ├── button.md                 /docs/components/button
    └── _partials/props.md        never routed
```

## Ordering

Folders become sidebar groups and files become links. Within a folder:

1. `index.md` comes first and is served at the folder's URL.
2. Entries with a numeric prefix follow, in the order of their numbers.
3. Entries without a prefix come last, alphabetically.

Prefixes never reach URLs, so renumbering pages doesn't break links.

## Titles

A page's title comes from its frontmatter, then from its first `#` heading, then from its file name. A group's label comes from `docs.yaml`, then from its folder name.

## Hidden files

Any path with a segment that starts with `_` or `.` is never routed. Use `_partials/` for content that isn't a page of its own.

## docs.yaml

`docs.yaml` at the root of the docs folder is optional.

```yaml title="docs.yaml"
groups:
  01-getting-started: Start here
pinned:
  - title: Changelog
    url: https://github.com/acme/widgets/releases
redirects:
  components/buttons: components/button
```

- `groups` maps folder names to sidebar labels.
- `pinned` adds links above the generated sidebar.
- `redirects` maps old paths to new ones, or to absolute URLs.
- `versions`, at the root of the docs folder only, declares [version folders](/docs/writing-docs/versions).

An unknown key fails loudly instead of being ignored.
