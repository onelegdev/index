---
description: Projects, routes and layouts in config/rubric.php.
---

# Configuration

This page is a reference for `config/rubric.php`. To set up your first project, follow [installation](/docs/getting-started/installation) instead.

## Projects

Each entry under `projects` is one documented project with its own routes, layout and docs folder. Only `source` is required, so start with this and add keys when you need them:

```php title="config/rubric.php"
'widgets' => [
    'title' => 'Widgets',
    'prefix' => 'docs/widgets',
    'source' => ['driver' => 'path', 'path' => resource_path('docs/widgets')],
],
```

These are all the keys, with their defaults:

```php title="config/rubric.php"
'widgets' => [
    'title' => 'Widgets',
    'domain' => null,
    'prefix' => 'docs/widgets',
    'middleware' => ['web'],
    'layout' => null,
    'kit' => 'default',
    'package' => null,
    'trusted' => true,
    'source' => [
        'driver' => 'path',
        'path' => resource_path('docs/widgets'),
    ],
    'versions' => null,
    'default' => null,
],
```

| Key | What it does |
|---|---|
| `title` | The project's name. Defaults to its handle |
| `prefix`, `domain` | Where its [routes](#routes) live. `prefix` defaults to `docs/{handle}` |
| `middleware` | The middleware its pages run |
| `layout` | The [layout](#layout) pages render in |
| `kit` | [How components look](/docs/customizing/kits) |
| `package` | The Composer package whose installed version [runs examples live](/docs/writing-docs/live-code#versions-that-arent-installed) |
| `trusted` | Whether its docs may [run code](#trust). `true` for the `path` driver, `false` for `disk` and `git` |
| `source` | [Where the docs come from](#sources) |
| `versions`, `default` | [Which versions](/docs/writing-docs/versions) it serves, and which one is at unversioned URLs |

## Sources

| Driver | Docs come from | Choose it when |
|---|---|---|
| `path` | A folder of this app | The docs live in the app's repository. **Recommended** unless they belong to another repository: nothing to deliver, and examples run live |
| `disk` | A package's CI, which publishes them | You build a docs site for packages |
| `git` | A git repository, which this app pulls | You build a docs site, and can't add a publishing step to the package's CI |

[Delivering docs](/docs/serving/delivering-docs) explains `disk` and `git`, and what each can't do. Their `source.secret` gives the project a webhook secret of its own, in place of `webhook.secret`.

## Mistakes in the config

Every key is checked. A misspelled key, such as `trust` for `trusted`, a `source` key its driver doesn't use, such as `secret` on a `path` source, or a value of the wrong type, such as `'middleware' => 'auth'` or `'trusted' => 'no'`, makes the project's config unreadable rather than being ignored. Empty strings read as unset, as an unset environment variable leaves them.

A project whose config can't be read, such as one with an unknown `driver` or a `git` source without a `url`, doesn't take the rest of the app down. Its URLs answer with the error as a server error, and `Rubric::url()` and `Rubric::project()` throw it. `rubric:check` and `rubric:cache` fail on it, so `php artisan optimize` stops the deploy before the mistake reaches production. Every other project keeps working.

## Routes

Every project gets one route group, named `rubric.{project}.*`, so `php artisan route:cache` works. Use `prefix`, `domain` or both to place it, for example on a subdomain:

```php
'domain' => 'docs.example.com',
'prefix' => '',
```

Your app's own routes come first. A project without a `domain` never takes a URL that one of your routes answers, even with `'prefix' => ''` at the site root, so `/pricing` stays yours. `rubric:check` fails on a page that one of your routes hides. A project with a `domain` answers on that domain before your routes do. When prefixes nest, such as `docs` and `docs/widgets`, each URL goes to the project with the longer prefix.

Link to a page from anywhere in your app with the facade:

```php
use Onelegdev\Rubric\Facades\Rubric;

Rubric::url('widgets', 'getting-started/installation');
Rubric::url('widgets', 'getting-started/installation', '1.3.x');
```

## Layout

Set `layout` to the name of a view. We recommend [a layout made for docs](/docs/getting-started/installation#create-the-layout), such as `'layouts::docs'`, which is the file `resources/views/layouts/docs.blade.php`.

With `layout` left as `null`, Rubric uses the first of these that exists:

1. `layouts::app`, in `resources/views/layouts/app.blade.php`
2. `components.layouts.app`, in `resources/views/components/layouts/app.blade.php`
3. `rubric::layouts.standalone`, Rubric's own layout with a prebuilt stylesheet

Name the standalone layout yourself to use it in an app that has one of the others.

The layout receives these variables:

| Variable | What it holds | If the layout leaves it out |
|---|---|---|
| `$slot` | The page | Pages are empty |
| `$title` | The browser title | Every page has the same title |
| `$description` | The page's description | Search engines don't get it |
| `$canonical` | The page's canonical URL | It's still sent as a response header |
| `$noindex` | Whether search engines should skip the page | It's still sent as a response header |

A layout that wraps another one must pass them on, as in `<x-layouts::base :title="$title ?? null">`.

The sidebar and the table of contents stick to the window 3.5rem from the top. If your layout has a sticky header of another height, set `--rubric-offset` to it, for example with the class `[--rubric-offset:5rem]` on `<body>`.

## Trust

A trusted project's docs can run Blade and PHP on your server, so trust only docs you control:

| | Trusted | Untrusted |
|---|---|---|
| Markdown, containers, code blocks, snippets | Yes | Yes |
| Raw HTML | Rendered | Escaped |
| [Component tags](/docs/writing-docs/components), such as tabs, cards and steps | Rendered | Shown as text |
| [Live examples](/docs/writing-docs/live-code) | Run, or show their snapshots | Source only, without snapshots |
| [Playgrounds](/docs/writing-docs/playgrounds) | Run | Props table only |
| Redirects to other sites | Yes | No |

Projects with the `path` driver are trusted unless they set `trusted` to `false`. Projects with the `disk` or `git` driver are untrusted unless they set it to `true`. For those, whoever holds the webhook secret that signs for the project can run PHP on your server, so give them a [secret of their own](/docs/serving/delivering-docs#a-secret-per-project).

## Access

Docs are public by default. To require a signed-in user for a whole project, add `auth` to its middleware:

```php title="config/rubric.php"
'middleware' => ['web', 'auth'],
```

To decide per reader, project or version, define a `viewRubric` gate. We recommend it for anything private: middleware runs when a reader opens a page, while Rubric also asks the gate on every search, every playground change and every call to the [MCP server](/docs/serving/agents-and-seo#mcp-server), which runs none of the project's middleware. The gate receives the project and the version being read, which is `null` for an unversioned project:

```php title="app/Providers/AppServiceProvider.php"
use Illuminate\Support\Facades\Gate;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Versions\Version;

Gate::define('viewRubric', function (?User $user, Project $project, ?Version $version) {
    return $version?->isPreRelease() !== true || $user?->isStaff();
});
```

Make the `$user` parameter nullable, or guests are always denied. Versions the gate denies are also left out of the version menu. Search and props playgrounds ask the gate again on every Livewire update, so a reader who loses access can't keep using a page that is already open.

## Rate limits

Pages, Markdown pages, `llms.txt` and sitemaps run the project's `middleware`, so throttle them as you would any route of your app, for example with `'middleware' => ['web', 'throttle:docs']`. Many AI agents fetch pages through a few shared addresses, so give them a generous limit.

Two endpoints run none of that middleware, so Rubric limits them itself with named rate limiters:

| Limiter | Default | Counts |
|---|---|---|
| `rubric-search` | 120 a minute | Searches from the dialog, per signed-in user or, for guests, per IP address. A reader over the limit sees a message instead of results. |
| `rubric-webhook` | 10 a minute | Webhook requests refused before their signature was accepted, per IP address. A sender over the limit gets `429` with `Retry-After`. Signed requests never count. |

Define a limiter with the same name to change it:

```php title="app/Providers/AppServiceProvider.php"
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('rubric-search', function (Request $request) {
    return Limit::perMinute(300)->by($request->user()?->id ?: $request->ip());
});
```

## Other settings

The rest of `config/rubric.php` applies to every project:

| Key | Environment | Default | What it does |
|---|---|---|---|
| `storage.disk` | `RUBRIC_DISK` | `local` | The disk that keeps docs delivered by `rubric:publish` and `rubric:pull` |
| `storage.path` | | `index` | The folder on that disk |
| `storage.max_bundle_size` | `RUBRIC_MAX_BUNDLE_SIZE` | 32 MiB | The largest bundle the docs site takes or reads, in bytes once unpacked |
| `cache.store` | `RUBRIC_CACHE_STORE` | the app's default | The cache store for manifests, search indexes, bundles and rendered pages. Entries larger than 256 KB are split into chunks, so stores with a size limit such as memcached work. Chunks end between characters, so stores that keep text, such as the database, work too |
| `webhook.secret` | `RUBRIC_WEBHOOK_SECRET` | none | Enables the webhook and signs requests for every project without a `source.secret` |
| `webhook.path` | | `rubric/webhook` | The webhook's URL |
| `queue.connection` | `RUBRIC_QUEUE_CONNECTION` | the app's default | The queue connection for pulls that the webhook queues |
| `queue.queue` | `RUBRIC_QUEUE` | the connection's default | The queue for those pulls |
| `search.driver` | | `local` | `local`, or a class that implements `SearchDriver` |

[Delivering docs](/docs/serving/delivering-docs) covers storage and the webhook, and [search](/docs/serving/search) covers the cache and the driver.

`rubric:check` fails on an unknown key, a value of the wrong type, and a disk, cache store or queue connection that isn't defined in the app's `filesystems`, `cache` or `queue` config. It reads config only, so an unreachable bucket or store doesn't fail it.

## Publishing resources

Rubric needs only its config published, which `rubric:install` does. The rest is optional:

| Tag | Copies | Publish it when |
|---|---|---|
| `rubric-lang` | The translations, to `lang/vendor/rubric` | You want to translate or reword buttons, banners and labels |
| `rubric-assets` | The standalone layout's stylesheet, to `public/vendor/rubric` | You want the web server to serve it without booting Laravel. Publish it again after each package update |
| `rubric-views` | Every view, to `resources/views/vendor/rubric` | Rarely: published views don't follow package updates. [Override a component](/docs/customizing/kits#override-a-component) instead |

```bash
php artisan vendor:publish --tag=rubric-lang
```

## Checking a server's settings

`php artisan about` has a Rubric section. It shows the settings above as the server reads them, whether pages are cached (never in the `local` environment), whether the webhook is on, and each project's driver, URL, kit and trust. A project whose config can't be read is marked `INVALID` with its error. Secrets are never shown.

The section reads config only, so it answers even when the storage disk or cache store is unreachable. `php artisan rubric:check` is what reads and checks the docs themselves.

```bash
php artisan about --only=index
```
