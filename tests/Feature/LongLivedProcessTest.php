<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Onelegdev\Index\Facades\Index;
use Onelegdev\Index\Index as IndexRegistry;
use Onelegdev\Index\Tests\TestCase;

/*
 * Octane and the queue worker keep one app for many requests and jobs, and
 * forget its scoped instances between them (review 4.1). A test reuses its
 * app the same way, so forgetScopedInstances() starts the next request.
 */

it('gives every request its own registry, also through the facade', function () {
    $index = app(IndexRegistry::class);

    expect(app(IndexRegistry::class))->toBe($index)
        ->and(Index::getFacadeRoot())->toBe($index);

    $this->app->forgetScopedInstances();

    expect(app(IndexRegistry::class))->not->toBe($index)
        ->and(Index::getFacadeRoot())->toBe(app(IndexRegistry::class));
});

it('builds the projects once per request, and again when their config changes', function () {
    $this->withProjects(['handbook' => [
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
    ]]);
    $index = app(IndexRegistry::class);
    $project = $index->project('handbook');

    expect($index->project('handbook'))->toBe($project)
        ->and($index->projects()['handbook'])->toBe($project);

    config(['index.projects.handbook.title' => 'Manual']);

    expect($index->project('handbook'))->not->toBe($project)
        ->and($index->project('handbook')->title)->toBe('Manual');
});

it('registers a version\'s examples once, however many requests render them', function () {
    $this->withProjects(['widgets' => [
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => 'folders',
    ]]);

    foreach (range(1, 3) as $request) {
        $this->get('/docs/widgets/components/button')->assertOk()->assertSee('Clicked 0 times');
        $this->app->forgetScopedInstances();
    }

    expect(app('view')->getFinder()->getHints()['index-widgets-2-x'])->toHaveCount(1);
});

it('serves a version that arrives after a route first ran, though the route keeps its controller', function () {
    $docs = docsFolder(['1.x/index.md' => '# One']);
    $this->withProjects(['guide' => [
        'source' => ['driver' => 'path', 'path' => $docs],
        'versions' => 'folders',
    ]]);
    $urls = ['/docs/guide', '/docs/guide/index.md', '/docs/guide/llms.txt', '/docs/guide/sitemap.xml'];

    try {
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertDontSee('2.x');
        }

        File::ensureDirectoryExists($docs.'/2.x');
        File::put($docs.'/2.x/index.md', '# Two');
        File::put($docs.'/2.x/new.md', '# New');
        $this->app->forgetScopedInstances();

        $this->get('/docs/guide')->assertSee('Two');
        $this->get('/docs/guide/index.md')->assertSee('# Two');
        $this->get('/docs/guide/llms.txt')->assertSee('/docs/guide/1.x/llms.txt');
        $this->get('/docs/guide/sitemap.xml')->assertSee('/docs/guide/new');
    } finally {
        File::deleteDirectory($docs);
    }
});
