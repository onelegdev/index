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
    |         'driver' => 'path',    // path, git or disk
    |         'path' => resource_path('docs/widgets'),
    |     ],
    |     'versions' => null,        // null (unversioned), 'folders', a list of folders,
    |                                // or label => ['ref' => ..., 'status' => ...] for git
    | ],
    |
    */

    'projects' => [],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | The filesystem disk where pushed bundles and pulled git refs are kept.
    | Use "local" on a server with a persistent disk and a bucket elsewhere.
    |
    */

    'storage' => [
        'disk' => env('INDEX_DISK', 'local'),
        'path' => 'index',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | Search indexes live in this cache store, never next to the docs files;
    | `php artisan index:cache` builds them during `optimize`. Null uses the
    | application's default store.
    |
    */

    'cache' => [
        'store' => env('INDEX_CACHE_STORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook
    |--------------------------------------------------------------------------
    |
    | The webhook accepts bundles and pull requests from a package's CI. It
    | is enabled when a secret is set, and every request must be signed.
    |
    */

    'webhook' => [
        'secret' => env('INDEX_WEBHOOK_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | The driver that searches each version's index: "local" searches on this
    | server with no service to run, or name a class that implements
    | Onelegdev\Index\Search\SearchDriver.
    |
    */

    'search' => [
        'driver' => 'local',
    ],

];
