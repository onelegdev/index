<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Onelegdev\Index\Facades\Index;
use Onelegdev\Index\Tests\TestCase;

beforeEach(function () {
    $this->withProjects([
        'handbook' => [
            'title' => 'Handbook',
            'prefix' => 'handbook',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
        'widgets' => [
            'title' => 'Widgets',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')],
        ],
    ]);
});

it('renders a project home page in the standalone layout', function () {
    $this->get('/handbook')
        ->assertOk()
        ->assertSee('<title>Handbook</title>', false)
        ->assertSee('vendor/index/index.css?v=', false)
        ->assertSee('The handbook is unversioned.');
});

it('renders nested pages at URLs without prefixes', function () {
    $this->get('/handbook/onboarding/first-day')
        ->assertOk()
        ->assertSee('<title>Your first day · Handbook</title>', false)
        ->assertSee('<h1>Your first day</h1>', false);
});

it('returns 404 for missing, prefixed and underscore paths', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with([
    '/handbook/missing',
    '/handbook/01-onboarding/01-first-day',
    '/docs/widgets/components/_partials/props',
    '/docs/widgets/examples/button-variants',
]);

it('renders the sidebar with pinned links, groups and the current page', function () {
    $response = $this->get('/handbook/onboarding/tools')->assertOk();

    $response
        ->assertSee('href="https://status.example.com"', false)
        ->assertSee('target="_blank"', false)
        ->assertSeeInOrder(['Handbook', 'Getting started', 'Your first day', 'Tools', '2024', '2024 retro'])
        ->assertSee('x-persist="index-sidebar-handbook"', false);

    expect($response->getContent())->toMatch('#href="http://localhost/handbook/onboarding/tools"\s+wire:navigate\s+data-current#');
});

it('renders the table of contents and pager', function () {
    $this->get('/docs/widgets/getting-started/installation')
        ->assertOk()
        ->assertSee('rel="prev"', false)
        ->assertSee('rel="next"', false)
        ->assertSeeInOrder(['Previous', 'Widgets 2.x', 'Next', 'Configuration']);
});

it('keeps Blade in docs inert', function () {
    $this->get('/docs/widgets/components/modal')
        ->assertOk()
        ->assertSee('<code>{{ $user-&gt;name }}</code>', false)
        ->assertSee('hello@example.com');
});

it('renders a frontmatter badge in the sidebar', function () {
    expect($this->get('/docs/widgets')->getContent())->toMatch('#<span>Modal</span>\s+<span[^>]*>New</span>#');
});

it('names routes per project and builds URLs with the facade', function () {
    expect(Route::has('index.handbook.page'))->toBeTrue()
        ->and(Route::has('index.widgets.page'))->toBeTrue()
        ->and(Index::url('handbook'))->toBe('http://localhost/handbook')
        ->and(Index::url('handbook', '/onboarding/tools/'))->toBe('http://localhost/handbook/onboarding/tools')
        ->and(Index::url('widgets', 'components/button'))->toBe('http://localhost/docs/widgets/components/button');
});

it('places a project on a domain', function () {
    $this->withProjects([
        'handbook' => [
            'domain' => 'docs.example.test',
            'prefix' => '',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);

    $this->get('http://docs.example.test/onboarding/tools')->assertOk()->assertSee('Tools');
    $this->get('http://localhost/onboarding/tools')->assertNotFound();
});

it('escapes raw HTML in untrusted projects', function () {
    $docs = docsFolder(['index.md' => '<div class="raw">Hi</div>']);

    $this->withProjects(['guide' => ['trusted' => false, 'source' => ['driver' => 'path', 'path' => $docs]]]);

    $this->get('/docs/guide')->assertOk()->assertSee('&lt;div class="raw"&gt;', false);

    File::deleteDirectory($docs);
});

it('serves the prebuilt stylesheet', function () {
    $response = $this->get(route('index.assets.css'))->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/css')
        ->and($response->headers->get('Cache-Control'))->toContain('immutable');
});

it('rejects unknown source drivers', function () {
    config(['index.projects' => ['remote' => ['source' => ['driver' => 'ftp', 'url' => 'ftp://example.com/docs']]]]);

    app(Onelegdev\Index\Index::class)->projects();
})->throws(InvalidArgumentException::class, 'The source driver of Index project [remote] must be path, git or disk.');

it('needs the url of a git project', function () {
    config(['index.projects' => ['remote' => ['source' => ['driver' => 'git']]]]);

    app(Onelegdev\Index\Index::class)->projects();
})->throws(InvalidArgumentException::class, 'Index project [remote] needs the [url] of its git repository.');
