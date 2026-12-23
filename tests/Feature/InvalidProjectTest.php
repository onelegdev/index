<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Onelegdev\Rubric\Examples\ExampleResolver;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Tests\TestCase;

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

    expect(array_keys(app(Rubric::class)->projects()))->toBe(['handbook'])
        ->and(array_keys(app(Rubric::class)->invalidProjects()))->toBe(['broken']);
});

it('answers the misconfigured project\'s URLs with its config error', function (string $uri) {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get($uri))
        ->toThrow(InvalidArgumentException::class, 'The source driver of Rubric project [broken] must be path, git or disk.');
})->with(['/docs/broken', '/docs/broken/installation', '/docs/broken/installation.md']);

it('reports the config error as a server error', function () {
    $this->get('/docs/broken/installation')->assertServerError();
});

it('raises the config error when the misconfigured project is asked for', function () {
    expect(fn () => app(Rubric::class)->project('broken'))
        ->toThrow(InvalidArgumentException::class, 'The source driver of Rubric project [broken] must be path, git or disk.')
        ->and(fn () => app(Rubric::class)->project('missing'))
        ->toThrow(InvalidArgumentException::class, 'Rubric project [missing] is not configured.');
});

it('raises the config error for a link to the misconfigured project, with or without a version', function (Closure $link) {
    expect(fn () => $link(app(Rubric::class)))
        ->toThrow(InvalidArgumentException::class, 'The source driver of Rubric project [broken] must be path, git or disk.');
})->with([
    'url' => fn (Rubric $rubric) => $rubric->url('broken'),
    'url of a page' => fn (Rubric $rubric) => $rubric->url('broken', 'installation'),
    'url in a version' => fn (Rubric $rubric) => $rubric->url('broken', 'installation', '1.x'),
    'markdown url' => fn (Rubric $rubric) => $rubric->markdownUrl('broken', 'installation'),
]);

it('says a project is not configured when a link asks for it', function () {
    expect(fn () => app(Rubric::class)->url('missing'))
        ->toThrow(InvalidArgumentException::class, 'Rubric project [missing] is not configured.')
        ->and(app(Rubric::class)->url('handbook', 'onboarding'))->toBe('http://localhost/handbook/onboarding');
});

it('fails rubric:check and rubric:cache on the misconfigured project and still checks the others', function (string $command) {
    $this->artisan($command)
        ->expectsOutputToContain('[broken] The source driver of Rubric project [broken] must be path, git or disk.')
        ->assertFailed();
})->with(['rubric:check', 'rubric:cache']);

it('lets rubric:check check a valid project on its own', function () {
    $this->artisan('rubric:check', ['project' => 'handbook'])->assertSuccessful();
});
