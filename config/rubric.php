<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Projects
    |--------------------------------------------------------------------------
    |
    | Each project gets its own route group, kit, layout, versions and search
    | index. Keys are the project handles used in routes and commands.
    |
    | 'widgets' => [
    |     'title' => 'Widgets',
    |     'domain' => null,
    |     'prefix' => 'docs/widgets',
    |     'middleware' => ['web'],
    |     'layout' => null,          // null: the app layout if found, else standalone
    |     'kit' => 'default',        // default, flux or a kit of your own
    |     'package' => null,         // e.g. 'acme/widgets'; its installed version runs examples live
    |     'trusted' => true,         // path sources are trusted; git and disk must opt in
    |     'source' => [
    |         'driver' => 'path',    // a folder of this app
    |         'path' => resource_path('docs/widgets'),
    |     ],
    |     'versions' => null,        // null (unversioned), 'folders', a list of folders,
    |                                // or label => ['status' => ..., 'aliases' => ...]
    |     'default' => null,         // the version at unversioned URLs; null: the highest stable
    | ],
    |
    | Docs that a package's CI publishes with `rubric:publish` use the disk
    | driver, which serves the versions it receives with the options under
    | 'versions'. Docs that `rubric:pull` fetches use git, with each version's
    | label mapped to a 'ref'. Both are kept on the storage disk below, and
    | can take webhook requests signed with a secret of their own in place
    | of the global one:
    |
    | 'gadgets' => [
    |     'source' => [
    |         'driver' => 'disk',    // or git, with 'url' and 'path' => 'docs'
    |         'secret' => env('RUBRIC_GADGETS_SECRET'),
    |     ],
    | ],
    |
    */

    'projects' => [],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | The filesystem disk where pushed bundles and pulled git refs are kept:
    | "local" on a server with a persistent disk, a bucket where the disk
    | resets on deploy or isn't shared between servers, as on Laravel Cloud.
    | Bundles larger than max_bundle_size, in bytes once unpacked, are
    | refused by the webhook and never read from the disk.
    |
    */

    'storage' => [
        'disk' => env('RUBRIC_DISK', 'local'),
        'path' => 'rubric',
        'max_bundle_size' => env('RUBRIC_MAX_BUNDLE_SIZE', 32 * 1024 * 1024),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | Manifests, search indexes, delivered bundles and their rendered pages
    | live in this cache store, never next to the docs files, so a bucket
    | isn't read on every request. `php artisan rubric:cache` builds them
    | during `optimize`. Null uses the application's default store.
    |
    */

    'cache' => [
        'store' => env('RUBRIC_CACHE_STORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook
    |--------------------------------------------------------------------------
    |
    | The webhook accepts bundles from `rubric:publish`, and push events from
    | GitHub or a package's CI that queue `rubric:pull`. It is enabled when a
    | secret is set, and every request must be signed with it. The package's
    | CI keeps the same secret to sign what it sends. A project's own
    | `source.secret` replaces this one for that project, so one leaked
    | secret can't publish to every project.
    |
    */

    'webhook' => [
        'secret' => env('RUBRIC_WEBHOOK_SECRET'),
        'path' => 'rubric/webhook',
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | Where the pulls that the webhook queues run. A pull clones a git ref
    | and may take up to ten minutes, so a connection whose `retry_after`
    | is longer than that keeps a slow pull from being handed to a second
    | worker. Null leaves the choice to the application's defaults.
    |
    */

    'queue' => [
        'connection' => env('RUBRIC_QUEUE_CONNECTION'),
        'queue' => env('RUBRIC_QUEUE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | The driver that searches each version's index: "local" searches on this
    | server with no service to run, or name a class that implements
    | Onelegdev\Rubric\Search\SearchDriver.
    |
    */

    'search' => [
        'driver' => 'local',
    ],

];
