<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Onelegdev\Index\Tests\TestCase;

function aboutIndex(): array
{
    Artisan::call('about', ['--only' => 'index', '--json' => true]);

    return json_decode(Artisan::output(), true)['index'];
}

it('shows how each project and the hosting settings are configured', function () {
    config([
        'index.cache.store' => 'array',
        'index.storage.disk' => 's3',
        'index.queue.connection' => 'redis',
        'index.webhook.secret' => 'secret',
    ]);

    $this->withProjects([
        'handbook' => [
            'prefix' => 'handbook',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
        'widgets' => [
            'domain' => 'docs.example.com',
            'prefix' => 'widgets',
            'kit' => 'flux',
            'source' => ['driver' => 'disk', 'secret' => 'own'],
        ],
        'broken' => [
            'prefix' => 'docs/broken',
            'source' => ['driver' => 'ftp'],
        ],
    ]);

    expect(aboutIndex())->toMatchArray([
        'cache_store' => 'array',
        'caching' => 'ON',
        'storage' => 's3 / index',
        'queue' => 'redis / default',
        'search' => 'local',
        'webhook' => 'ENABLED / index/webhook / 1 project secret',
        'project_handbook' => 'path / /handbook / default kit / trusted',
        'project_widgets' => 'disk / docs.example.com/widgets / flux kit',
        'project_broken' => 'INVALID / /docs/broken / The source driver of Index project [broken] must be path, git or disk.',
    ]);
});

it('shows the webhook as off and the queue as the app default when nothing is set', function () {
    expect(aboutIndex())->toMatchArray([
        'webhook' => 'OFF',
        'queue' => 'app default',
    ]);
});

it('shows caching as off in the local environment', function () {
    app()->detectEnvironment(fn () => 'local');

    expect(aboutIndex()['caching'])->toBe('OFF / local');
});

it('never shows a webhook secret', function () {
    config(['index.webhook.secret' => 'global-secret-value']);

    expect(json_encode(aboutIndex()))->not->toContain('global-secret-value');
});

it('reads neither the docs nor the cache store', function () {
    config(['index.cache.store' => 'missing']);

    $this->withProjects([
        'gone' => ['source' => ['driver' => 'path', 'path' => '/nowhere/at/all']],
    ]);

    expect(aboutIndex())->toMatchArray([
        'cache_store' => 'missing',
        'project_gone' => 'path / /docs/gone / default kit / trusted',
    ]);
});
