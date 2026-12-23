<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;
use Onelegdev\Rubric\RubricServiceProvider;

it('merges the defaults that the configuration page documents', function () {
    // Every global key is a documented setting: the configuration page lists
    // each one with its default, so a new key changes this test and the page.
    expect(config('rubric'))->toBe([
        'projects' => [],
        'storage' => ['disk' => 'local', 'path' => 'rubric', 'max_bundle_size' => 32 * 1024 * 1024],
        'cache' => ['store' => null],
        'webhook' => ['secret' => null, 'path' => 'rubric/webhook'],
        'queue' => ['connection' => null, 'queue' => null],
        'search' => ['driver' => 'local'],
    ]);

    $page = file_get_contents(dirname(__DIR__, 2).'/docs/01-getting-started/02-configuration.md');
    preg_match_all('/^\| `([a-z_]+\.[a-z_]+)` \|/m', $page, $documented);

    expect($documented[1])->toBe(array_keys(Arr::dot(Arr::except(config('rubric'), 'projects'))));
});

it('loads the package translations', function () {
    expect(trans('rubric::rubric.on_this_page'))->toBe('On this page');
});

it('registers the rubric publish tags', function (string $tag) {
    expect(ServiceProvider::pathsToPublish(RubricServiceProvider::class, $tag))->not->toBeEmpty();
})->with(['rubric', 'rubric-config', 'rubric-views', 'rubric-lang', 'rubric-assets']);

it('publishes the config file to the app config path', function () {
    $paths = ServiceProvider::pathsToPublish(RubricServiceProvider::class, 'rubric-config');

    expect($paths)->toHaveCount(1)
        ->and(array_values($paths))->toBe([config_path('rubric.php')])
        ->and(array_key_first($paths))->toBeFile();
});
