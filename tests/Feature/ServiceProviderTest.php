<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;
use Onelegdev\Index\IndexServiceProvider;

it('merges the defaults that the configuration page documents', function () {
    // Every global key is a documented setting: the configuration page lists
    // each one with its default, so a new key changes this test and the page.
    expect(config('index'))->toBe([
        'projects' => [],
        'storage' => ['disk' => 'local', 'path' => 'index', 'max_bundle_size' => 32 * 1024 * 1024],
        'cache' => ['store' => null],
        'webhook' => ['secret' => null, 'path' => 'index/webhook'],
        'queue' => ['connection' => null, 'queue' => null],
        'search' => ['driver' => 'local'],
    ]);

    $page = file_get_contents(dirname(__DIR__, 2).'/docs/01-getting-started/02-configuration.md');
    preg_match_all('/^\| `([a-z_]+\.[a-z_]+)` \|/m', $page, $documented);

    expect($documented[1])->toBe(array_keys(Arr::dot(Arr::except(config('index'), 'projects'))));
});

it('loads the package translations', function () {
    expect(trans('index::index.on_this_page'))->toBe('On this page');
});

it('registers the index publish tags', function (string $tag) {
    expect(ServiceProvider::pathsToPublish(IndexServiceProvider::class, $tag))->not->toBeEmpty();
})->with(['index', 'index-config', 'index-views', 'index-lang', 'index-assets']);

it('publishes the config file to the app config path', function () {
    $paths = ServiceProvider::pathsToPublish(IndexServiceProvider::class, 'index-config');

    expect($paths)->toHaveCount(1)
        ->and(array_values($paths))->toBe([config_path('index.php')])
        ->and(array_key_first($paths))->toBeFile();
});
