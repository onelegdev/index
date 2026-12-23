<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Onelegdev\Rubric\Tests\TestCase;

function aboutRubric(): array
{
    Artisan::call('about', ['--only' => 'rubric', '--json' => true]);

    return json_decode(Artisan::output(), true)['rubric'];
}

it('shows how each project and the hosting settings are configured', function () {
    config([
        'rubric.cache.store' => 'array',
        'rubric.storage.disk' => 's3',
        'rubric.queue.connection' => 'redis',
        'rubric.webhook.secret' => 'secret',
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

    expect(aboutRubric())->toMatchArray([
        'cache_store' => 'array',
        'caching' => 'ON',
        'storage' => 's3 / rubric',
        'queue' => 'redis / default',
        'search' => 'local',
        'webhook' => 'ENABLED / rubric/webhook / 1 project secret',
        'project_handbook' => 'path / /handbook / default kit / trusted',
        'project_widgets' => 'disk / docs.example.com/widgets / flux kit',
        'project_broken' => 'INVALID / /docs/broken / The source driver of Rubric project [broken] must be path, git or disk.',
    ]);
});

it('shows the webhook as off and the queue as the app default when nothing is set', function () {
    expect(aboutRubric())->toMatchArray([
        'webhook' => 'OFF',
        'queue' => 'app default',
    ]);
});

it('shows caching as off in the local environment', function () {
    app()->detectEnvironment(fn () => 'local');

    expect(aboutRubric()['caching'])->toBe('OFF / local');
});

it('never shows a webhook secret', function () {
    config(['rubric.webhook.secret' => 'global-secret-value']);

    expect(json_encode(aboutRubric()))->not->toContain('global-secret-value');
});

it('reads neither the docs nor the cache store', function () {
    config(['rubric.cache.store' => 'missing']);

    $this->withProjects([
        'gone' => ['source' => ['driver' => 'path', 'path' => '/nowhere/at/all']],
    ]);

    expect(aboutRubric())->toMatchArray([
        'cache_store' => 'missing',
        'project_gone' => 'path / /docs/gone / default kit / trusted',
    ]);
});
