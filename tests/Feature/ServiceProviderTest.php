<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Onelegdev\Index\Facades\Index as IndexFacade;
use Onelegdev\Index\Index;
use Onelegdev\Index\IndexServiceProvider;

it('registers Index as a singleton', function () {
    expect(app(Index::class))
        ->toBeInstanceOf(Index::class)
        ->toBe(app(Index::class));
});

it('resolves the facade to the singleton', function () {
    expect(IndexFacade::getFacadeRoot())->toBe(app(Index::class));
});

it('merges the default config', function () {
    expect(config('index'))->toBe([
        'projects' => [],
        'storage' => ['disk' => 'local', 'path' => 'index', 'max_bundle_size' => 32 * 1024 * 1024],
        'cache' => ['store' => null],
        'webhook' => ['secret' => null, 'path' => 'index/webhook'],
        'queue' => ['connection' => null, 'queue' => null],
        'search' => ['driver' => 'local'],
    ]);
});

it('lets the host app override config', function () {
    config(['index.storage.disk' => 's3']);

    expect(config('index.storage.disk'))->toBe('s3')
        ->and(config('index.storage.path'))->toBe('index');
});

it('loads the package translations', function () {
    expect(trans('index::index.on_this_page'))->toBe('On this page');
});

it('registers the index publish tags', function (string $tag) {
    expect(ServiceProvider::pathsToPublish(IndexServiceProvider::class, $tag))->not->toBeEmpty();
})->with(['index', 'index-config', 'index-views', 'index-lang', 'index-assets']);

it('does not publish migrations', function () {
    expect(ServiceProvider::pathsToPublish(IndexServiceProvider::class, 'index-migrations'))->toBeEmpty();
});

it('publishes the config file to the app config path', function () {
    $paths = ServiceProvider::pathsToPublish(IndexServiceProvider::class, 'index-config');

    expect($paths)->toHaveCount(1)
        ->and(array_values($paths))->toBe([config_path('index.php')])
        ->and(array_key_first($paths))->toBeFile();
});

it('no longer ships the placeholder command', function () {
    expect(Artisan::all())->not->toHaveKey('index:placeholder');
});
