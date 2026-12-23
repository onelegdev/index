---
description: Publish docs from a package's CI, or pull them from git, into a docs site.
---

# Delivering docs

You only need this page if the docs live in another repository than the app that shows them. Docs in the app itself are deployed with it.

A package keeps its docs next to its code. A **docs site** is a separate Laravel app that serves the docs of many such packages. New docs go live without a deploy of the site.

## Choose how docs get there

| | Publish from CI | Publish into a bucket | Pull from git |
|---|---|---|---|
| | **Recommended** | When the host refuses large uploads | When you can't change the package's CI |
| How it works | The package's CI uploads its docs to the docs site | The package's CI writes them into the site's bucket | The docs site clones the repository |
| Examples show as | Static previews, taken for you | Static previews, taken for you | Source, unless the package commits snapshots |
| Versions | One per major version, or [folders on one branch](#version-folders-on-one-branch) | The same | One per branch or tag, no version folders |
| Set up in the package | A workflow and a secret | A workflow, a secret and bucket credentials | Nothing |
| Set up on the docs site | A secret | A secret and a bucket | A queue worker or the scheduler |

The steps below set up the recommended way. The others are described under [writing into a bucket](#writing-into-a-bucket) and [pull from git](#pull-from-git).

## Publish from a package's CI

You need two repositories: the docs site, a Laravel app with [Rubric installed](/docs/getting-started/installation), and the package, with its docs in `docs/` and a working [workbench preview](/docs/getting-started/workbench-preview).

### Step 1: Prepare the docs site

On the server that runs the docs site, generate a secret for the package:

```bash
php artisan rubric:secret widgets
```

This adds `RUBRIC_WIDGETS_SECRET` to the site's `.env` and prints it. Copy it, because the package's CI needs the same one in step 3. If your host keeps environment variables in its dashboard, as Laravel Cloud does, run `php artisan rubric:secret --show` anywhere and add the secret there yourself.

Set the disk that keeps the docs too:

```dotenv title=".env"
RUBRIC_DISK=local
```

Add a project for the package:

```php title="config/rubric.php"
'projects' => [
    'widgets' => [
        'title' => 'Widgets',
        'prefix' => 'docs/widgets',
        'source' => ['driver' => 'disk', 'secret' => env('RUBRIC_WIDGETS_SECRET')],
        'trusted' => true,
    ],
],
```

- `trusted` lets the docs show their components and example previews. Leave it out for packages you don't control, and see [what that takes away](/docs/getting-started/configuration#trust).
- `local` suits a single server that keeps its files between deploys. For anything else, see [storage disk](#storage-disk).

Deploy the site. It now accepts docs at `https://docs.example.com/rubric/webhook`, and `/docs/widgets` has no pages until the first ones arrive.

### Step 2: Choose when to publish

Publish when you release the package, not when you push to `main`. `composer require` installs the latest release, so docs published from `main` would describe features that readers can't install yet.

| Publish | Readers see | Choose it when |
|---|---|---|
| On each release | What they install. **Recommended** | The package has releases |
| On each push | What is on the branch, released or not | You want to [show an upcoming version](/docs/serving/package-workflow#show-an-upcoming-version), or the package has no releases |

The next step sets up publishing on each release. [Package workflow](/docs/serving/package-workflow) shows how branches, releases and docs fit together over time.

### Step 3: Add the workflow

Save the same secret in the package's repository on GitHub, as an Actions secret named `RUBRIC_WEBHOOK_SECRET`. With the GitHub CLI, run `gh secret set RUBRIC_WEBHOOK_SECRET` in the package and paste the secret. Then add this workflow:

```yaml title=".github/workflows/docs.yml"
name: docs

on:
  release:
    types: [released]

jobs:
  publish:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: 8.4
      - run: composer install --no-interaction
      - run: vendor/bin/testbench rubric:check
        env:
          CACHE_STORE: array
      - name: Publish the docs as the release's major version
        run: |
          version="${GITHUB_REF_NAME#v}"
          vendor/bin/testbench rubric:publish widgets --label="${version%%.*}.x" --url=https://docs.example.com/rubric/webhook
        env:
          RUBRIC_WEBHOOK_SECRET: ${{ secrets.RUBRIC_WEBHOOK_SECRET }}
```

The label is made from the tag: `v1.4.0` and `v1.4.1` both publish as `1.x`, and `v2.0.0` as `2.x`. GitHub leaves pre-releases out of `released`, so a beta doesn't replace the docs of a stable version.

GitHub runs the workflow as it is in the tagged commit, so add it, and the dev dependency on Rubric, to every branch you release from. Run `rubric:check` in the workflow that tests your pull requests too, so broken docs are found before the release.

`widgets` is the project's handle, which must be the same in the workbench and on the docs site. In the workbench it's the package's name without its vendor, unless you [configure the project yourself](/docs/getting-started/workbench-preview#step-4-use-the-docs-sites-url).

### Step 4: Release

Merge the workflow, then publish a release on GitHub. A tag alone doesn't start the workflow, and neither does a release that another workflow creates with the default `GITHUB_TOKEN`. When the workflow is done, the docs are live at `/docs/widgets`.

`rubric:publish` renders every example and `+live` block against the code that is installed, so readers of this version see static previews of them on the docs site, even after newer versions are released.

### If publishing fails

| Message | What to do |
|---|---|
| `Can't tell which version branch [main] publishes` | Pass `--label`, or add a [branch alias](#which-version-is-published) |
| `Rubric project [widgets] is not configured` | Use the handle the workbench has: the package's name without its vendor |
| `The docs site answered 401` or `403` | Check that both sides have the same secret |
| `The docs site answered 404` | Check the URL, and that the secret is set on the docs site. The webhook doesn't exist without one |
| `The docs site answered 413` | Raise the [upload limits](#size-limits), or [write into a bucket](#writing-into-a-bucket) |

## A secret per project

One secret for all projects is the quickest start, but we recommend one per project. `RUBRIC_WEBHOOK_SECRET` signs for every project, so a secret that leaks from one package's CI could publish to all of them. Give a project its own secret with `php artisan rubric:secret widgets` to keep it apart:

```php title="config/rubric.php"
'widgets' => [
    'source' => ['driver' => 'disk', 'secret' => env('RUBRIC_WIDGETS_SECRET')],
    'trusted' => true,
],
```

That project then takes only requests signed with its own secret, and its secret reaches no other project. The global secret still signs for projects without one, and can be left out once every project has its own. In the package's CI the variable is still called `RUBRIC_WEBHOOK_SECRET`; set it to the project's own secret.

::: warning
On a `trusted` project the secret is as good as access to your server: anyone holding it can deliver Blade and PHP that the docs site runs. Give every trusted project its own secret, and only to CI you control.
:::

## Storage disk

`RUBRIC_DISK` names any filesystem disk in `config/filesystems.php`:

| Host | `RUBRIC_DISK` |
|---|---|
| Your own server, or one Forge server | `local` |
| Several Forge servers behind a load balancer | A bucket, such as `s3` |
| Laravel Cloud, whose filesystem resets on every deploy | The disk name of an object storage bucket attached to the app |

On a Forge site with zero-downtime deployments, check that `storage` is one of the site's shared paths before you use `local`. Otherwise each release has its own `storage` folder, and a deploy leaves the delivered docs behind.

On Laravel Cloud you choose the disk name when you create the bucket, and Cloud configures the disk. Install `league/flysystem-aws-s3-v3` in the app, and redeploy after you attach the bucket.

Each version is stored as one bundle file next to a `versions.json` that names its current revision. Bundles, manifests and rendered pages are kept in the cache store (`RUBRIC_CACHE_STORE`), so the disk is read once per revision, not on every request. Use a cache store that every server shares, such as Redis or the database, when there is more than one. Any store works, also one that limits the size of an entry, as memcached does: Rubric caches each file of a bundle on its own and splits anything larger than 256 KB into chunks, and a request reads only the files it needs. So does a store that keeps entries as text, as the database store and DynamoDB do: chunks end between characters, and files that aren't text are cached as base64.

## Size limits

A bundle is read into memory whole, so the docs site takes bundles up to 32 MiB once unpacked. The webhook answers larger uploads with `413` before checking their signature, stops unpacking a bundle as soon as it passes the limit, and never reads a larger bundle from the disk. Docs rarely come near it; if yours do, raise `RUBRIC_MAX_BUNDLE_SIZE` (in bytes) together with PHP's `memory_limit`, which needs about three times the bundle's size.

The web server and PHP limit uploads too, often lower than Rubric does. nginx takes 1 MB unless `client_max_body_size` says otherwise, and PHP takes 8 MB unless `post_max_size` does. Either one answers a larger bundle with `413`, and `rubric:publish` then names the settings to raise. PHP's `upload_max_filesize` doesn't limit bundles, but keep `post_max_size` larger than it. On a host whose limit you can't raise, [write into a bucket](#writing-into-a-bucket) instead.

## Which version is published

The workflow above passes `--label`. Without it, the label comes from where Composer keeps it:

1. `--label=1.x`, when given;
2. the branch alias in the package's `composer.json`, so `"dev-main": "1.x-dev"` publishes `main` as `1.x`;
3. a branch named like a version, such as `1.x` or `1.3.x`;
4. a tag, such as `v3.0.0-beta.2`, which publishes as `3.0.0-beta.2`.

A tag without `--label` therefore becomes a version of its own: `v1.4.0` publishes as `1.4.0`, not as `1.x`.

On GitHub Actions the branch or tag comes from `GITHUB_REF_TYPE` and `GITHUB_REF_NAME`, so detached checkouts work too.

## Version folders on one branch

We recommend [publishing each release](/docs/serving/package-workflow) under its major version, because publishing then takes snapshots of each version's examples. A package can instead keep every version as a folder on `main`, declared in `docs/docs.yaml`:

```yaml title="docs/docs.yaml"
versions:
  2.x:
  1.x: { status: maintained }
```

`rubric:publish widgets` then sends every folder in one bundle, so it takes no `--label`: the folders name the versions. Leave it out of the [workflow](#step-3-add-the-workflow) too. Their options, `status`, `security_until` and `aliases`, travel with them, and the docs site's config overrides them. The bundle replaces the project's versions on the docs site, so deleting a folder removes its version. A version whose files didn't change keeps its revision.

Only the folder that matches the installed version, or latest when the project sets no `package`, gets fresh snapshots. The others keep the snapshots committed with [`rubric:snapshot`](/docs/writing-docs/live-code), or show their examples as source, because their code isn't installed.

## Writing into a bucket

Use this when the docs site's host refuses large uploads and you can't raise its limit. It does the same as an upload, but the package's CI needs credentials for the bucket. CI writes the bundle straight into the docs site's bucket and then asks the site to clear its cache for that version:

```bash
CACHE_STORE=array vendor/bin/testbench rubric:publish widgets --disk=s3 --url=https://docs.example.com/rubric/webhook
```

Keep `--url`: without it, the docs site serves its cached copy until its cache is cleared. `CACHE_STORE=array` is needed because the workbench's cache table doesn't exist in CI. The `s3` disk must be configured in the workbench with the bucket's credentials, and `rubric.storage.path` must match the docs site's.

## Pull from git

Use this when you can't add a workflow to the package. Pulled docs never run anywhere before they reach the site, so their examples show as source, or as the snapshots committed with [`rubric:snapshot`](/docs/reference/commands#rubricsnapshot).

A `git` project maps each version to a branch or tag:

```php title="config/rubric.php"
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

A ref that is a branch shows what is on that branch, released or not. To show only what is released, name a tag, such as `'ref' => 'v2.1.0'`, and change it with each release.

Add `'trusted' => true` if you control the repository. Without it, components, snapshots and raw HTML [don't show](/docs/getting-started/configuration#trust).

Then fetch the docs:

```bash
php artisan rubric:pull
```

It shallow-clones each ref and keeps only its docs folder. A ref whose commit hasn't moved is skipped without cloning, and versions taken out of the config stop being served. `--ref=main` pulls only the versions on one ref, and naming a project pulls only that one.

### Keep them up to date

We recommend GitHub's webhook, which pulls as soon as someone pushes. It needs `RUBRIC_WEBHOOK_SECRET` or the project's own secret, and a running queue worker: add a webhook with the payload URL `https://docs.example.com/rubric/webhook`, content type `application/json`, the same secret and the push event. A push to a configured ref queues a pull on your queue worker.

Without a queue worker, or with another git host, run `rubric:pull` from the scheduler or a deploy script instead. Changes then show up at the next run:

```php title="routes/console.php"
use Illuminate\Support\Facades\Schedule;

Schedule::command('rubric:pull')->everyFifteenMinutes();
```

Queued pulls run on the app's default connection and queue unless `queue.connection` (`RUBRIC_QUEUE_CONNECTION`) or `queue.queue` (`RUBRIC_QUEUE`) names others. Left unset, Rubric picks neither, so on Laravel 13 a route set with `Queue::route()` still applies. A pull may run for up to ten minutes, longer than the 90-second `retry_after` of Laravel's default connections, so give it a connection whose `retry_after` is above 600 seconds, or a slow pull is handed to a second worker, which waits for the first and then pulls again. A pull that fails, for example because the git host is down, is tried twice more, after 30 seconds and after two minutes.

For a private repository, give the server read access with an SSH key or a token in the URL, read from the environment. Rubric hides credentials in URLs when it reports errors.

## Versions on the docs site

A `disk` project serves the versions it receives, so its config needs no `versions` list. Add one only for options such as `'1.x' => ['status' => 'unmaintained']`.

A bundle published under one label, or a pulled ref, is one version. A bundle from a package that keeps [version folders](/docs/writing-docs/versions) holds them all, and replaces every version of the project (see [version folders on one branch](#version-folders-on-one-branch)). A project receives its versions in one of these ways only: once it has received them one way, the docs site refuses them the other way. The docs site also refuses a bundle of one version or a pulled ref whose `docs.yaml` declares `versions`, instead of serving its folders as sections of one version. The config of a `disk` or `git` project can't declare version folders, because they come with the delivery.

## Live examples

Delivered docs run PHP only when the project sets `trusted`. A trusted project runs the examples of the version that matches its installed `package`; other versions show their snapshots. Without `package`, no version runs live, because the package's code isn't part of the docs site.

To let readers use the examples of the current version, install the package on the docs site and name it:

```php title="config/rubric.php"
'widgets' => [
    // ...
    'package' => 'acme/widgets',
    'trusted' => true,
],
```

## When docs change

Delivered docs go live without a deploy, so your app hears about it through an event. Rubric fires `Onelegdev\Rubric\Events\CachesCleared` whenever it forgets a project's cached docs:

- after the webhook stores a bundle;
- after a `clear` request, which `rubric:publish --disk` sends once the bundle is in the bucket;
- after `rubric:pull` fetched a new commit or removed a version, but not when every ref was unchanged;
- after `rubric:snapshot` and `rubric:clear`.

The event carries the `project` and the `version` label, or `null` when every version of the project changed. A changed version can also move what unversioned URLs and aliases such as `next` serve. `rubric:cache` doesn't fire it, because docs in your app change only with a deploy, which your app already knows about.

```php title="app/Providers/AppServiceProvider.php"
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Onelegdev\Rubric\Events\CachesCleared;

Event::listen(function (CachesCleared $event) {
    Log::info("Docs of {$event->project->title} changed.", ['version' => $event->version]);
});
```

The webhook fires the event before it answers, so give slow work, such as reindexing an external search service, to a queued listener (`ShouldQueue`). An exception in a listener fails the request with a 5xx, and the sender sends it again.

## How the webhook protects the site

The webhook listens at `POST /rubric/webhook` (`rubric.webhook.path`) once a secret is set. Every request must be signed with the secret, so it needs no session or CSRF token.

`rubric:publish` signs each request with the current time. The webhook refuses a signature that is more than five minutes off, and takes each one only once, so a captured upload can't be sent again to roll a version back. It answers a repeated signature with `409`, unless the first request failed on the server. The record lives in the cache store, so servers behind a load balancer need a shared one, such as Redis or the database. GitHub signs only the body of its push events, so they aren't deduplicated. Sending one again only queues a pull, which skips refs whose commit is already stored. For the same reason a GitHub signature reaches only GitHub's `push` and `ping` events: bundles, `clear` and `pull` need `rubric:publish`'s signature.

A sender whose requests the webhook refuses, unsigned, wrongly signed or too large, is slowed down by the `rubric-webhook` [rate limiter](/docs/getting-started/configuration#rate-limits): after ten in a minute it gets `429`. Requests signed with a secret never count.

Deliveries to one project take turns, because each rewrites the project's list of versions. One that waits more than 30 seconds for its turn gets `503` with `Retry-After`, and can be sent again as it was. `rubric:publish` does that by itself.
