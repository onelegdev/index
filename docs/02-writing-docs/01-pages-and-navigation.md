---
title: Pages and navigation
description: How files and folders become pages and a sidebar.
---

# Pages and navigation

Every `.md` file in a docs folder becomes a page, and every folder a group in the sidebar. You need no list of pages to maintain: create a file, and it has a URL and a place in the menu.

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

We recommend a numeric prefix on every folder and file, as above, and `index.md` as the home page. Two levels, folders with pages in them, are enough for most docs.

## Ordering

Folders become sidebar groups and files become links. Within a folder:

1. `index.md` comes first and is served at the folder's URL.
2. Entries with a numeric prefix follow, in the order of their numbers.
3. Entries without a prefix come last, alphabetically.

Prefixes never reach URLs, so renumbering pages doesn't break links.

## Links between pages

Link with the full path from the root of the site, starting with the project's prefix. Leave out the numeric prefixes and `.md`:

```markdown
See [configuration](/docs/getting-started/configuration).
```

| Link | Works? |
|---|---|
| `/docs/getting-started/configuration` | Yes, and `rubric:check` fails if the page doesn't exist. **Recommended.** |
| `/docs/{{version}}/getting-started/configuration` | The same, for docs with [versions](/docs/writing-docs/versions#links-between-pages): it keeps readers in their version |
| `configuration` or `../components/button` | The browser resolves it from the page's URL. `rubric:check` doesn't check it |
| `02-configuration.md` | No. The path on disk isn't a URL |

`rubric:check` checks that the page exists, not that a `#heading` on it does.

## Images

Rubric serves pages, not the other files in the docs folder. Put images in your app's `public/` folder and link to them from the root of the site:

```markdown
![The dashboard](/images/docs/dashboard.png)
```

Docs that are [delivered to a docs site](/docs/serving/delivering-docs) can't bring images along. Host those somewhere public and use the full `https://` URL.

## Headings and collapsible groups

A folder at the top of the docs becomes a heading over its links. A folder inside another one becomes a collapsible group, closed until the reader opens it or visits one of its pages. A collapsible group's label links to the folder's `index.md` when it has one.

`docs.yaml` sets either style on any folder, so a sidebar can mix them:

```yaml title="docs.yaml"
groups:
  01-getting-started: Start here
  02-components:
    label: Components
    style: collapsible
    collapsed: false
  02-components/forms:
    style: heading
```

- `label` names the group; a plain string, as for `01-getting-started`, sets only the label.
- `style` is `heading` or `collapsible`.
- `collapsed` sets whether a collapsible group starts closed. It's `true` unless you set it, and the group holding the current page always opens.

## Tabs

Large docs can split into tabs above the page, such as a guide and an API reference. The sidebar then lists only the tab that holds the current page.

```yaml title="docs.yaml"
tabs:
  Guide: [01-getting-started, 02-components]
  API: [03-api]
```

- Each key is a tab's label, and the list names the top-level folders in it, with or without their numeric prefix.
- Pages at the root, such as `index.md`, and folders no tab names belong to the first tab.
- A tab links to its first page. Within a tab, folders are headings and collapsible groups as usual.
- The pager and `llms.txt` follow the tabs in order.

## Titles

A page's title comes from its frontmatter, then from its first `#` heading, then from its file name. `sidebar_label` in frontmatter gives the sidebar a shorter label than the title. A group's label comes from `docs.yaml`, then from its folder name.

## Pages outside the sidebar

`hidden: true` in a page's frontmatter leaves it out of the sidebar, the pager and `llms.txt`. The page is still served, searchable and in the sitemap, so it suits pages you link to from elsewhere, such as an old upgrade guide. A folder whose pages are all hidden gets no group.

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

- `groups` maps folder names to sidebar labels, or to [group settings](#headings-and-collapsible-groups).
- `pinned` adds links above the generated sidebar.
- `tabs` splits the sidebar into [tabs](#tabs).
- `redirects` maps old paths to new ones, or to absolute URLs. Only trusted projects may redirect to another site; in an untrusted project such a redirect is a 404 and fails `rubric:check`.
- `versions`, at the root of the docs folder only, declares [version folders](/docs/writing-docs/versions).

An unknown key fails loudly instead of being ignored.
