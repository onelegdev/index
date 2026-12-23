---
description: Projects, routes and layouts in config/rubric.php.
---

# Configuration

Each entry under `projects` in `config/rubric.php` is one documented project with its own routes, layout and docs folder.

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

`versions` and `default` are described under [versions](/docs/writing-docs/versions), `kit` under [kits](/docs/customizing/kits), and `package` under [live code](/docs/writing-docs/live-code): it names the Composer package whose installed version runs examples live.

The `path` driver reads docs from a folder of this app. The `disk` and `git` drivers serve docs that a package's CI publishes or that the app pulls from git, as described under [delivering docs](/docs/serving/delivering-docs). Their `source.secret` gives the project a webhook secret of its own, in place of `webhook.secret`.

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
Rubric::url('widgets', 'getting-started/installation');
Rubric::url('widgets', 'getting-started/installation', '1.3.x');
```

## Layout

With `layout` left as `null`, Rubric looks for a layout in this order:

1. `layouts::app`, the default layout of Livewire 4 starter kits
2. `components.layouts.app`, used by earlier starter kits
3. Rubric's own standalone layout

The page receives `$slot` and `$title`, the same variables a Livewire page passes to its layout. Set `layout` to a view name to choose one yourself.

## Trust

Markdown is rendered with raw HTML allowed, and its examples and component tags run as Blade on your server. Set `trusted` to `false` for docs you don't control: their HTML is escaped and their examples show as source. Projects with the `disk` or `git` driver are untrusted unless they set `trusted` to `true`. For those, whoever holds the webhook secret that signs for the project can run PHP on your server, so give them a [secret of their own](/docs/serving/delivering-docs#a-secret-per-project).

## Access

Docs are public unless your app defines a `viewRubric` gate. The gate receives the project and the version being read, which is `null` for an unversioned project:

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

## Checking a server's settings

`php artisan about` has a Rubric section. It shows the settings above as the server reads them, whether pages are cached (never in the `local` environment), whether the webhook is on, and each project's driver, URL, kit and trust. A project whose config can't be read is marked `INVALID` with its error. Secrets are never shown.

The section reads config only, so it answers even when the storage disk or cache store is unreachable. `php artisan rubric:check` is what reads and checks the docs themselves.

```bash
php artisan about --only=index
```
