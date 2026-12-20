<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Onelegdev\Index\Examples\ExampleResolver;
use Onelegdev\Index\Index;
use Onelegdev\Index\Tests\TestCase;

beforeEach(function () {
    Route::get('pricing', fn () => 'Pricing');

    $this->withProjects([
        'broken' => [
            'prefix' => 'docs/broken',
            'source' => ['driver' => 'ftp'],
        ],
        'handbook' => [
            'prefix' => 'handbook',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);
});

it('keeps the app and the other projects working when one project is misconfigured', function () {
    app(ExampleResolver::class)->registerLive();

    $this->get('/pricing')->assertOk()->assertSee('Pricing');
    $this->get('/handbook')->assertOk()->assertSee('The handbook is unversioned.');

    expect(array_keys(app(Index::class)->projects()))->toBe(['handbook'])
        ->and(array_keys(app(Index::class)->invalidProjects()))->toBe(['broken']);
});

it('answers the misconfigured project\'s URLs with its config error', function (string $uri) {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get($uri))
        ->toThrow(InvalidArgumentException::class, 'The source driver of Index project [broken] must be path, git or disk.');
})->with(['/docs/broken', '/docs/broken/installation', '/docs/broken/installation.md']);

it('reports the config error as a server error', function () {
    $this->get('/docs/broken/installation')->assertServerError();
});

it('raises the config error when the misconfigured project is asked for', function () {
    expect(fn () => app(Index::class)->project('broken'))
        ->toThrow(InvalidArgumentException::class, 'The source driver of Index project [broken] must be path, git or disk.')
        ->and(fn () => app(Index::class)->project('missing'))
        ->toThrow(InvalidArgumentException::class, 'Index project [missing] is not configured.');
});

it('raises the config error for a link to the misconfigured project, with or without a version', function (Closure $link) {
    expect(fn () => $link(app(Index::class)))
        ->toThrow(InvalidArgumentException::class, 'The source driver of Index project [broken] must be path, git or disk.');
})->with([
    'url' => fn (Index $index) => $index->url('broken'),
    'url of a page' => fn (Index $index) => $index->url('broken', 'installation'),
    'url in a version' => fn (Index $index) => $index->url('broken', 'installation', '1.x'),
    'markdown url' => fn (Index $index) => $index->markdownUrl('broken', 'installation'),
]);

it('says a project is not configured when a link asks for it', function () {
    expect(fn () => app(Index::class)->url('missing'))
        ->toThrow(InvalidArgumentException::class, 'Index project [missing] is not configured.')
        ->and(app(Index::class)->url('handbook', 'onboarding'))->toBe('http://localhost/handbook/onboarding');
});

it('fails index:check and index:cache on the misconfigured project and still checks the others', function (string $command) {
    $this->artisan($command)
        ->expectsOutputToContain('[broken] The source driver of Index project [broken] must be path, git or disk.')
        ->assertFailed();
})->with(['index:check', 'index:cache']);

it('lets index:check check a valid project on its own', function () {
    $this->artisan('index:check', ['project' => 'handbook'])->assertSuccessful();
});
