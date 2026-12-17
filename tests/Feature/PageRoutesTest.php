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

it('only lets trusted projects redirect off the site', function (bool $trusted, int $status) {
    $docs = docsFolder([
        'index.md' => '# Guide',
        'docs.yaml' => "redirects:\n  url: https://evil.example.com\n  relative: //evil.example.com\n  backslash: /\\evil.example.com\n  local: /pricing\n",
    ]);

    $this->withProjects(['guide' => ['trusted' => $trusted, 'source' => ['driver' => 'path', 'path' => $docs]]]);

    $this->get('/docs/guide/url')->assertStatus($status);
    $this->get('/docs/guide/relative')->assertStatus($status);
    $this->get('/docs/guide/backslash')->assertStatus($status);
    $this->get('/docs/guide/local')->assertRedirect('/pricing')->assertStatus(301);

    File::deleteDirectory($docs);
})->with([
    'trusted' => [true, 301],
    'untrusted' => [false, 404],
]);

it('serves the prebuilt stylesheet', function () {
    $response = $this->get(route('index.assets.css'))->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/css')
        ->and($response->headers->get('Cache-Control'))->toContain('immutable');
});

it('rejects unknown source drivers', function () {
    config(['index.projects' => ['remote' => ['source' => ['driver' => 'ftp', 'url' => 'ftp://example.com/docs']]]]);

    app(Onelegdev\Index\Index::class)->project('remote');
})->throws(InvalidArgumentException::class, 'The source driver of Index project [remote] must be path, git or disk.');

it('needs the url of a git project', function () {
    config(['index.projects' => ['remote' => ['source' => ['driver' => 'git']]]]);

    app(Onelegdev\Index\Index::class)->project('remote');
})->throws(InvalidArgumentException::class, 'Index project [remote] needs the [url] of its git repository.');

it('opens the collapsible group around the current page and links its index', function () {
    $this->docs = docsFolder([
        'index.md' => '# Home',
        '01-guides/01-intro.md' => '# Intro',
        '01-guides/02-forms/index.md' => "---\nsidebar_label: Forms\n---\n# Working with forms",
        '01-guides/02-forms/01-inputs.md' => '# Inputs',
        '01-guides/03-tables/01-sorting.md' => '# Sorting',
        '01-guides/03-tables/02-secret.md' => "---\nhidden: true\n---\n# Secret",
    ]);

    $this->withProjects(['nested' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    $html = (string) $this->get('/docs/nested/guides/forms/inputs')->assertOk()->getContent();

    // The desktop sidebar: forms is open, tables stays closed.
    expect($html)->toMatch('#<details\s+data-index-nav-group\s+open\b(?:(?!</summary>).)*<a\s+href="http://localhost/docs/nested/guides/forms"#s')
        ->and($html)->toMatch('#<details\s+data-index-nav-group\s+x-data(?:(?!</summary>).)*>Tables</span>#s')
        ->and($html)->not->toContain('Secret');

    $this->get('/docs/nested/guides/tables/secret')->assertOk()->assertSee('Secret')->assertDontSee('rel="prev"', false);

    File::deleteDirectory($this->docs);
});

it('shows the tab that holds the page and lists only its sidebar', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "tabs:\n  Guide: [guides]\n  API: [api]\n",
        'index.md' => '# Home',
        'guides/setup.md' => '# Setup',
        'api/client.md' => '# Client',
        'api/legacy.md' => "---\nhidden: true\n---\n# Legacy",
    ]);

    $this->withProjects(['tabbed' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    $html = (string) $this->get('/docs/tabbed/api/legacy')->assertOk()->getContent();

    expect($html)->toMatch('#<a\s+href="http://localhost/docs/tabbed"\s+wire:navigate\s+wire:current.ignore\s+class#')
        ->and($html)->toMatch('#href="http://localhost/docs/tabbed/api/client"\s+wire:navigate\s+wire:current.ignore\s+data-current aria-current="page"#')
        ->and($html)->toContain('x-persist="index-sidebar-tabbed-1"')
        ->and($html)->not->toContain('<span>Setup</span>');

    $this->get('/docs/tabbed/llms.txt')->assertOk()->assertSeeInOrder(['## Guide', '- [Home]', '### Guides', '- [Setup]', '## API', '### Api', '- [Client]'], false);

    File::deleteDirectory($this->docs);
});

it('lets the app\'s own routes win over a project at the site root', function () {
    $this->withProjects([
        'handbook' => [
            'prefix' => '',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);

    Route::get('pricing', fn () => 'Pricing page');
    Route::get('onboarding/tools', fn () => 'App tools');

    $this->get('/pricing')->assertOk()->assertSee('Pricing page');
    $this->get('/onboarding/tools')->assertOk()->assertSee('App tools');
    $this->get('/onboarding/first-day')->assertOk()->assertSee('Your first day');
    $this->get('/')->assertOk()->assertSee('The handbook is unversioned.');
});

it('keeps a project on its own domain ahead of the app\'s routes', function () {
    $this->withProjects([
        'handbook' => [
            'domain' => 'docs.example.test',
            'prefix' => '',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);

    Route::get('/', fn () => 'Welcome');

    $this->get('http://docs.example.test/')->assertOk()->assertSee('The handbook is unversioned.');
    $this->get('http://localhost/')->assertOk()->assertSee('Welcome');
});

it('routes a nested prefix to its own project whatever the config order', function () {
    $this->withProjects([
        'root' => [
            'prefix' => '',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')],
        ],
        'docs' => [
            'prefix' => 'docs',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')],
        ],
        'handbook' => [
            'prefix' => 'docs/handbook',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);

    $this->get('/docs/handbook/onboarding/tools')->assertOk()->assertSee('Tools');
    $this->get('/docs/handbook/onboarding/tools.md')->assertOk()->assertSee('# Tools', false);
});

it('fails index:check on a page the app\'s own routes hide', function () {
    $this->withProjects([
        'root' => [
            'prefix' => '',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);

    $this->artisan('index:check')->assertSuccessful();

    Route::get('onboarding/{page}', fn () => 'App onboarding');
    Route::get('pricing', fn () => 'Pricing page');
    $this->app['router']->getRoutes()->refreshNameLookups();

    $this->artisan('index:check')
        ->expectsOutputToContain("is hidden by the app's route [onboarding/{page}]")
        ->doesntExpectOutputToContain('pricing')
        ->assertFailed();
});
