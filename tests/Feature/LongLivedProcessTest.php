<?php

declare(strict_types=1);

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
