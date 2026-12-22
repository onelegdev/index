---
description: Publish docs from a package's CI or pull them from git into a docs site.
---

# Delivering docs

A package keeps its docs next to its code, one branch per version, or every version as a folder on one branch. A docs site, a separate Laravel app, serves many such packages. Docs get there in one of two ways:

- **Push.** The package's CI runs `php artisan index:publish`, which bundles the docs and example snapshots and sends the bundle to the docs site's webhook.
- **Pull.** The docs site runs `php artisan index:pull`, which fetches the docs folder of configured git refs.

Either way the docs site keeps the docs on a storage disk and serves them without a deploy.

## The docs site

Set a webhook secret, choose a storage disk and add a project for each package:

```dotenv title=".env"
INDEX_DISK=local
INDEX_WEBHOOK_SECRET=a-long-random-string
```

```php title="config/index.php"
'projects' => [
    'widgets' => [
        'title' => 'Widgets',
        'prefix' => 'docs/widgets',
        'source' => ['driver' => 'disk'],
        'trusted' => true,
    ],
],
```

A `disk` project serves the versions it receives, so its config needs no `versions` list. Add one only for options such as `'1.x' => ['status' => 'unmaintained']`.

A bundle from a version branch, or a pulled ref, is one version. A bundle from a package that keeps [version folders](/docs/writing-docs/versions) holds them all, and replaces every version of the project (see [version folders on one branch](#version-folders-on-one-branch)). A project keeps one layout: once it has received versions one way, the docs site refuses them the other way. The docs site also refuses a bundle of one version or a pulled ref whose `docs.yaml` declares `versions`, instead of serving its folders as sections of one version. The config of a `disk` or `git` project can't declare version folders, because they come with the delivery.

The webhook listens at `POST /index/webhook` (`index.webhook.path`) once the secret is set. Every request must be signed with the secret, so it needs no session or CSRF token.

`index:publish` signs each request with the current time. The webhook refuses a signature that is more than five minutes off, and takes each one only once, so a captured upload can't be sent again to roll a version back. It answers a repeated signature with `409`, unless the first request failed on the server. The record lives in the cache store, so servers behind a load balancer need a shared one, such as Redis or the database. GitHub signs only the body of its push events, so they aren't deduplicated. Sending one again only queues a pull, which skips refs whose commit is already stored. For the same reason a GitHub signature reaches only GitHub's `push` and `ping` events: bundles, `clear` and `pull` need `index:publish`'s signature.

A sender whose requests the webhook refuses, unsigned, wrongly signed or too large, is slowed down by the `index-webhook` [rate limiter](/docs/getting-started/configuration#rate-limits): after ten in a minute it gets `429`. Requests signed with a secret never count.

Deliveries to one project take turns, because each rewrites the project's list of versions. One that waits more than 30 seconds for its turn gets `503` with `Retry-After`, and can be sent again as it was. `index:publish` does that by itself.

### A secret per project

`INDEX_WEBHOOK_SECRET` signs for every project, so a secret that leaks from one package's CI could publish to all of them. Give a project its own secret to keep it apart:

```php title="config/index.php"
'widgets' => [
    'source' => ['driver' => 'disk', 'secret' => env('INDEX_WIDGETS_SECRET')],
    'trusted' => true,
],
```

That project then takes only requests signed with its own secret, and its secret reaches no other project. The global secret still signs for projects without one, and can be left out once every project has its own. The package's CI keeps its project's secret in `INDEX_WEBHOOK_SECRET`, as before.

::: warning
On a `trusted` project the secret is as good as access to your server: anyone holding it can deliver Blade and PHP that the docs site runs. Give every trusted project its own secret, and only to CI you control.
:::

### Storage disk

`INDEX_DISK` names any filesystem disk in `config/filesystems.php`:

| Host | `INDEX_DISK` |
|---|---|
| Your own server, or one Forge server | `local` |
| Several Forge servers behind a load balancer | A bucket, such as `s3` |
| Laravel Cloud, whose filesystem resets on every deploy | The disk name of an object storage bucket attached to the app |

On a Forge site with zero-downtime deployments, check that `storage` is one of the site's shared paths before you use `local`. Otherwise each release has its own `storage` folder, and a deploy leaves the delivered docs behind.

On Laravel Cloud you choose the disk name when you create the bucket, and Cloud configures the disk. Install `league/flysystem-aws-s3-v3` in the app, and redeploy after you attach the bucket.

Each version is stored as one bundle file next to a `versions.json` that names its current revision. Bundles, manifests and rendered pages are kept in the cache store (`INDEX_CACHE_STORE`), so the disk is read once per revision, not on every request. Use a cache store that every server shares, such as Redis or the database, when there is more than one. Any store works, also one that limits the size of an entry, as memcached does: Index caches each file of a bundle on its own and splits anything larger than 256 KB into chunks, and a request reads only the files it needs. So does a store that keeps entries as text, as the database store and DynamoDB do: chunks end between characters, and files that aren't text, such as images, are cached as base64.

A bundle is read into memory whole, so the docs site takes bundles up to 32 MiB once unpacked. The webhook answers larger uploads with `413` before checking their signature, stops unpacking a bundle as soon as it passes the limit, and never reads a larger bundle from the disk. Docs rarely come near it; if yours do, raise `INDEX_MAX_BUNDLE_SIZE` (in bytes) together with PHP's `memory_limit`, which needs about three times the bundle's size.

The web server and PHP limit uploads too, often lower than Index does. nginx takes 1 MB unless `client_max_body_size` says otherwise, and PHP takes 8 MB unless `post_max_size` does. Either one answers a larger bundle with `413`, and `index:publish` then names the settings to raise. PHP's `upload_max_filesize` doesn't limit bundles, but keep `post_max_size` larger than it. On a host whose limit you can't raise, [write into a bucket](#writing-into-a-bucket) instead.

## Push from a package's CI

Add `onelegdev/index` as a dev dependency of the package, and the same secret to its CI. On every push to a version branch, publish from the workbench:

```yaml title=".github/workflows/docs.yml"
name: docs

on:
  push:
    branches: [main, '*.x']

jobs:
  publish:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: 8.4
      - run: composer install --no-interaction
      - run: vendor/bin/testbench index:publish widgets --url=https://docs.example.com/index/webhook
        env:
          INDEX_WEBHOOK_SECRET: ${{ secrets.INDEX_WEBHOOK_SECRET }}
```

`widgets` is the project's handle on the docs site. In the workbench, Index's own project for the package's `docs/` folder is named after the package, so use the package's name without its vendor, or configure a project of that name.

`index:publish` renders every example and `+live` block against the code that is installed, so readers of this version see static previews of them on the docs site, even after newer versions are released.

### Which version a branch publishes

The label comes from where Composer keeps it:

1. `--label=1.x`, when given;
2. the branch alias in the package's `composer.json`, so `"dev-main": "1.x-dev"` publishes `main` as `1.x`;
3. a branch named like a version, such as `1.x` or `1.3.x`;
4. a tag, such as `v3.0.0-beta.2`, which publishes as `3.0.0-beta.2`.

On GitHub Actions the branch or tag comes from `GITHUB_REF_TYPE` and `GITHUB_REF_NAME`, so detached checkouts work too.

### Writing into a bucket

Uploads can be large, and some hosts limit request sizes. CI can instead write the bundle straight into the docs site's bucket and then ask the site to clear its cache for that version:

```bash
vendor/bin/testbench index:publish widgets --disk=s3 --url=https://docs.example.com/index/webhook
```

The `s3` disk must be configured in the workbench with the bucket's credentials, and `index.storage.path` must match the docs site's.

### Version folders on one branch

A package that maintains only `main` can keep every version as a folder there, declared in `docs/docs.yaml`:

```yaml title="docs/docs.yaml"
versions:
  2.x:
  1.x: { status: maintained }
```

`index:publish widgets` then sends every folder in one bundle, so it takes no `--label`: the folders name the versions. Their options, `status`, `security_until` and `aliases`, travel with them, and the docs site's config overrides them. The bundle replaces the project's versions on the docs site, so deleting a folder removes its version. A version whose files didn't change keeps its revision.

Only the folder that matches the installed version, or latest when the project sets no `package`, gets fresh snapshots. The others keep the snapshots committed with [`index:snapshot`](/docs/writing-docs/live-code), or show their examples as source, because their code isn't installed.

## Pull from git

A `git` project maps each version to a branch or tag:

```php title="config/index.php"
'gadgets' => [
    'title' => 'Gadgets',
    'source' => [
        'driver' => 'git',
        'url' => 'https://github.com/acme/gadgets.git',
        'path' => 'docs',
    ],
    'versions' => [
        '2.x' => ['ref' => 'main'],
        '1.x' => ['ref' => '1.x', 'status' => 'maintained'],
    ],
],
```

`php artisan index:pull` shallow-clones each ref and keeps only its docs folder. A ref whose commit hasn't moved is skipped without cloning, and versions taken out of the config stop being served. `--ref=main` pulls only the versions on one ref, and naming a project pulls only that one.

Run it from the scheduler, a deploy script or the webhook. GitHub can call the webhook directly: add a webhook with the payload URL `https://docs.example.com/index/webhook`, content type `application/json`, the same secret and the push event. A push to a configured ref queues a pull on your queue worker.

Queued pulls run on the app's default connection and queue unless `queue.connection` (`INDEX_QUEUE_CONNECTION`) or `queue.queue` (`INDEX_QUEUE`) names others. Left unset, Index picks neither, so on Laravel 13 a route set with `Queue::route()` still applies. A pull may run for up to ten minutes, longer than the 90-second `retry_after` of Laravel's default connections, so give it a connection whose `retry_after` is above 600 seconds, or a slow pull is handed to a second worker, which waits for the first and then pulls again. A pull that fails, for example because the git host is down, is tried twice more, after 30 seconds and after two minutes.

For a private repository, give the server read access with an SSH key or a token in the URL, read from the environment. Index hides credentials in URLs when it reports errors.

Pulled docs never run anywhere before they reach the site, so their examples show as source, or as the snapshots committed with `index:snapshot`.

## When docs change

Delivered docs go live without a deploy, so your app hears about it through an event. Index fires `Onelegdev\Index\Events\CachesCleared` whenever it forgets a project's cached docs:

- after the webhook stores a bundle;
- after a `clear` request, which `index:publish --disk` sends once the bundle is in the bucket;
- after `index:pull` fetched a new commit or removed a version, but not when every ref was unchanged;
- after `index:snapshot` and `index:clear`.

The event carries the `project` and the `version` label, or `null` when every version of the project changed. A changed version can also move what unversioned URLs and aliases such as `next` serve. `index:cache` doesn't fire it, because docs in your app change only with a deploy, which your app already knows about.

```php title="app/Providers/AppServiceProvider.php"
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Onelegdev\Index\Events\CachesCleared;

Event::listen(function (CachesCleared $event) {
    Log::info("Docs of {$event->project->title} changed.", ['version' => $event->version]);
});
```

The webhook fires the event before it answers, so give slow work, such as reindexing an external search service, to a queued listener (`ShouldQueue`). An exception in a listener fails the request with a 5xx, and the sender sends it again.

## Live examples

Delivered docs run PHP only when the project sets `trusted`. A trusted project runs the examples of the version that matches its installed `package`; other versions show their snapshots. Without `package`, no version runs live, because the package's code isn't part of the docs site.
