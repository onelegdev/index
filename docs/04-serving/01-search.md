---
description: Search every version of a project with ⌘K, with no service to run.
---

# Search

Every page has a search dialog, with nothing to install or configure. In production, run `php artisan optimize` when you deploy, so the first search doesn't have to build the index.

Open it with ⌘K, or Ctrl K outside macOS, or with the search button above the sidebar. The shortcut stays out of the way of text editors on the page, such as a textarea or a rich text editor, and of keys a component has already handled. It searches the version the reader is on, so results from an older version link to that version's pages.

The arrow keys move through the results and Enter opens the selected one, while focus stays in the search field. The dialog follows the WAI-ARIA combobox pattern, so screen readers announce the selected result and how many results a query found, or that it found none.

Rubric splits each page at its level-two and level-three headings, so a result opens the page at the matching heading. Every word of a query must start a word in the section, its heading or its page title. Matches in page titles and headings rank above matches in text. Code blocks, examples and raw HTML aren't searched.

## The search index

Search indexes are kept in Laravel's cache store, together with a fingerprint of the version's files. When a page changes, its version is indexed again on the next search, so search never shows stale results and needs nothing in local development. Once `rubric:cache` has run in production, it records that fingerprint, and changes count from the next `rubric:cache` (see [commands](/docs/reference/commands#rubriccache-and-rubricclear)).

In production, build every index ahead of time. `php artisan optimize` does this for you, because Rubric registers its commands with it:

```bash
php artisan rubric:cache    # runs during optimize
php artisan rubric:clear    # runs during optimize:clear
```

Choose the cache store in `config/rubric.php`. `null` uses your app's default store:

```php title="config/rubric.php"
'cache' => [
    'store' => env('RUBRIC_CACHE_STORE'),
],
```

## Access

The dialog asks the [`viewRubric` gate](/docs/getting-started/configuration#access) on every query, so a version a reader can't open is never searched for them. Queries count against the `rubric-search` [rate limiter](/docs/getting-started/configuration#rate-limits).

## Your own driver

We recommend the `local` driver: it searches on your server and needs no service. It matches the beginnings of words, so it finds neither misspelled words nor synonyms. To search with something else, implement `Onelegdev\Rubric\Search\SearchDriver` and name your class as the driver:

```php title="config/rubric.php"
'search' => [
    'driver' => App\Docs\MeilisearchDriver::class,
],
```

The driver receives the project, the version, the query and a limit, and returns `SearchResult` objects, best match first.
