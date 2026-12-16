---
description: The keys a page's frontmatter accepts.
---

# Frontmatter

A page can start with YAML frontmatter:

```yaml
---
title: Button
description: Primary, secondary and destructive actions.
badge: New
---
```

| Key | What it does |
|---|---|
| `title` | The page's title in the sidebar, the pager and the browser tab |
| `description` | The page's meta description |
| `badge` | A short label next to the page in the sidebar |
| `sidebar_label` | A shorter label for the page in the sidebar; the title stays in the pager and browser tab |
| `hidden` | `true` leaves the page out of the sidebar, the pager and `llms.txt`; it's still served and searchable |
| `since` | The version a feature first appeared in |
| `redirect_from` | Old paths of a moved page, redirected within its version |

Frontmatter is validated into a typed object. A misspelled key such as `titel` throws an error that names the file and suggests `title`, instead of silently doing nothing.

::: warning
Quote version numbers in `since`, as in `since: "1.10"`. YAML reads `1.10` as the number 1.1.
:::
