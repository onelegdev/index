<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Onelegdev\Index\Content\InvalidContent;
use Onelegdev\Index\Examples\ExampleMode;
use Onelegdev\Index\Examples\ExampleResolver;
use Onelegdev\Index\Tests\TestCase;

/*
 * M3 is done when a Livewire counter works in the workbench and appears as
 * a static preview for a version that isn't installed (PLAN.md §14).
 */

function widgets(array $config = []): array
{
    return ['widgets' => [
        'title' => 'Widgets',
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => 'folders',
        ...$config,
    ]];
}

it('runs the examples of the latest version live', function () {
    $this->withProjects(widgets());

    $html = $this->get('/docs/widgets/components/button')->assertOk()->getContent();

    expect($html)
        ->toContain('<button type="button" data-widgets-button="primary" >Save</button>')
        ->toContain('<button type="button" data-widgets-button="secondary" >Inline</button>')
        ->toContain('wire:snapshot')
        ->toMatch('/<button type="button" data-widgets-button="primary" wire:click="increment">\s*Clicked 0 times/')
        ->not->toContain('data-index-static');
});

it('runs a live Livewire example', function () {
    $this->withProjects(widgets());

    expect(app(ExampleResolver::class)->resolve('widgets')->mode)->toBe(ExampleMode::Live);

    Livewire::test('index-widgets-2-x::counter')
        ->assertSee('Clicked 0 times')
        ->call('increment')
        ->call('increment')
        ->assertSee('Clicked 2 times');
});

/**
 * The snapshot of the first Livewire component on the page whose name starts with the given one.
 */
function snapshotOf(string $html, string $name): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $snapshot) {
        $snapshot = html_entity_decode($snapshot, ENT_QUOTES);

        if (str_starts_with(json_decode($snapshot, true)['memo']['name'], $name)) {
            return $snapshot;
        }
    }

    throw new RuntimeException("No [{$name}] component on the page.");
}

function updateLivewire(string $snapshot, array $calls = []): TestResponse
{
    return test()->withHeader('X-Livewire', 'true')->postJson(Livewire::getUpdateUri(), ['components' => [
        ['snapshot' => $snapshot, 'updates' => [], 'calls' => $calls],
    ]]);
}

it('registers a live example on the update request that carries it', function () {
    $this->withProjects(widgets());
    $snapshot = snapshotOf($this->get('/docs/widgets/components/button')->getContent(), 'index-widgets-2-x::counter');

    // A later request reaches a worker that has never rendered the page.
    $this->projectsAtBoot = widgets();
    $this->refreshApplication();
    Blade::anonymousComponentPath(TestCase::fixture('../components/widgets'), 'widgets');

    expect(app('view')->getFinder()->getHints())->not->toHaveKey('index-widgets-2-x');

    updateLivewire($snapshot, [['path' => '', 'method' => 'increment', 'params' => []]])
        ->assertOk()
        ->assertSee('Clicked 1 times');
});

it('asks the viewIndex gate on every update of a live example', function () {
    $allowed = true;
    Gate::define('viewIndex', function (?Authenticatable $user) use (&$allowed): bool {
        return $allowed;
    });
    $this->withProjects(widgets());
    $snapshot = snapshotOf($this->get('/docs/widgets/components/button')->getContent(), 'index-widgets-2-x::counter');
    $increment = [['path' => '', 'method' => 'increment', 'params' => []]];

    updateLivewire($snapshot, $increment)->assertOk();

    $allowed = false;

    updateLivewire($snapshot, $increment)->assertForbidden();
});

it('skips a version the gate refuses when an update carries none of its components', function () {
    Gate::define('viewIndex', fn (?Authenticatable $user, $project): bool => $project->handle !== 'handbook');
    config(['index.projects' => [
        ...widgets(),
        'handbook' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')]],
    ]]);

    app(ExampleResolver::class)->registerLive();

    expect(app('view')->getFinder()->getHints())->toHaveKey('index-widgets-2-x')->not->toHaveKey('index-handbook');
});

it('loads no docs on requests that update no example', function () {
    $this->withProjects(widgets());
    $search = snapshotOf($this->get('/docs/widgets/components/button')->getContent(), 'index-search');

    // A worker boots with the docs configured.
    $this->projectsAtBoot = widgets();
    $this->refreshApplication();
    Route::get('pricing', fn () => 'Pricing');

    $this->get('/pricing')->assertOk();
    updateLivewire($search)->assertOk();

    expect(app('view')->getFinder()->getHints())->not->toHaveKey('index-widgets-2-x');
});

it('registers only the projects whose examples an update request carries', function () {
    config(['index.projects' => [
        ...widgets(),
        'handbook' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')]],
    ]]);

    app(ExampleResolver::class)->registerLive(['index-widgets-2-x::counter']);

    expect(app('view')->getFinder()->getHints())->toHaveKey('index-widgets-2-x')->not->toHaveKey('index-handbook');

    Livewire::test('index-widgets-2-x::counter')->call('increment')->assertSee('Clicked 1 times');
});

it('reports a project whose docs break while registering an update request and still registers the others', function () {
    Exceptions::fake();
    config(['index.projects' => [
        ...widgets(),
        'broken' => ['source' => ['driver' => 'path', 'path' => docsFolder(['docs.yaml' => "versions: [\n", 'index.md' => '# Broken'])]],
    ]]);

    app(ExampleResolver::class)->registerLive(['index-broken::counter', 'index-widgets-2-x::counter']);

    // Without the report, the update would fail only with "component not found".
    Exceptions::assertReported(fn (InvalidContent $e): bool => str_contains($e->getMessage(), 'docs.yaml'));
    expect(app('view')->getFinder()->getHints())->toHaveKey('index-widgets-2-x');
});

it('shows snapshots for versions that are not installed', function () {
    $this->withProjects(widgets());

    $html = $this->get('/docs/widgets/1.3.x/components/button')->assertOk()->getContent();

    expect($html)
        ->toContain('data-index-static')
        ->toContain('Static preview')
        ->toContain('<button type="button" data-widgets-button="danger" >Delete</button>')
        ->toContain('<button type="button" data-widgets-button="secondary" >Inline</button>');

    // The page's only Livewire component is its search dialog.
    expect(Str::between($html, '<article>', '</article>'))->not->toContain('wire:snapshot');
});

it('shows the source of examples without a snapshot', function () {
    $this->withProjects(widgets());

    $html = $this->get('/docs/widgets/3.0.0-beta.2/components/button')->assertOk()->getContent();

    expect($html)->not->toContain('data-index-example')
        ->not->toContain('data-widgets-button')
        ->and(strip_tags($html))->toContain('&lt;x-widgets::button variant=&quot;primary&quot;&gt;Save');
});

it('runs the examples of the installed version of the project package live', function () {
    // phiki/phiki 2.x is installed with Index, so the 2.x fixture is the installed version.
    $this->withProjects(widgets(['package' => 'phiki/phiki', 'default' => '1.3.x']));

    expect(app(ExampleResolver::class)->liveVersion('widgets')?->label)->toBe('2.x')
        ->and(app(ExampleResolver::class)->resolve('widgets', '2.x')->mode)->toBe(ExampleMode::Live)
        ->and(app(ExampleResolver::class)->resolve('widgets', '1.3.x')->mode)->toBe(ExampleMode::Snapshot);

    $this->get('/docs/widgets/2.x/components/button')->assertOk()->assertDontSee('data-index-static', false);
    $this->get('/docs/widgets/components/button')->assertOk()->assertSee('data-index-static', false);
});

it('runs no version live when the package is not installed', function () {
    $this->withProjects(widgets(['package' => 'acme/widgets']));

    expect(app(ExampleResolver::class)->liveVersion('widgets'))->toBeNull()
        ->and(app(ExampleResolver::class)->resolve('widgets', '2.x')->mode)->toBe(ExampleMode::Snapshot);
});

it('shows examples of untrusted projects as source only', function () {
    $this->withProjects(widgets(['trusted' => false]));

    $html = $this->get('/docs/widgets/1.3.x/components/button')->assertOk()->getContent();

    expect($html)->not->toContain('data-index-example')
        ->not->toContain('data-widgets-button')
        ->and(app(ExampleResolver::class)->resolve('widgets')->mode)->toBe(ExampleMode::Source);
});

it('shows the since badge from frontmatter', function () {
    $this->withProjects(widgets());

    $this->get('/docs/widgets/components/button')->assertOk()->assertSee('data-index-since="1.3"', false)->assertSee('Since 1.3');
});

it('keeps Blade in docs inert on a page with live examples', function () {
    $docs = docsFolder([
        'index.md' => "# Home\n\n<x-index::since version=\"2.0\" />\n\nShow `{{ \$user->name }}` and @tailwindcss/vite.\n\n```blade +live\n<p>{{ 6 * 7 }}</p>\n```",
    ]);

    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $docs]]]);

    $this->get('/docs/guide')->assertOk()
        ->assertSee('<p>42</p>', false)
        ->assertSee('<code>{{ $user-&gt;name }}</code>', false)
        ->assertSee('@tailwindcss/vite', false)
        ->assertSee('Since 2.0');

    File::deleteDirectory($docs);
});
