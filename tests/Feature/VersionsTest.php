<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Onelegdev\Index\Content\InvalidContent;
use Onelegdev\Index\Facades\Index;
use Onelegdev\Index\Livewire\LiveReload;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Tests\TestCase;
use Onelegdev\Index\Versions\Version;

/*
 * M2 is done when a fixture with 0.x, 1.3.x, 2.x and 3.0.0-beta.2 routes,
 * orders and switches correctly (PLAN.md §14).
 */

beforeEach(function () {
    $this->withProjects([
        'widgets' => [
            'title' => 'Widgets',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
            'versions' => [
                '3.0.0-beta.2' => [],
                '2.x' => [],
                '1.3.x' => ['status' => 'maintained'],
                '0.x' => ['status' => 'unmaintained'],
            ],
        ],
        'handbook' => [
            'title' => 'Handbook',
            'prefix' => 'handbook',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);
});

afterEach(function () {
    if (isset($this->docs)) {
        File::deleteDirectory($this->docs);
    }
});

/**
 * The version menu's links, keyed by version label.
 *
 * @return array<string, string>
 */
function versionMenu(string $html): array
{
    preg_match_all('#<a\s+href="([^"]+)"\s+wire:navigate\s+data-version="([^"]+)"#', $html, $matches);

    return array_combine($matches[2], $matches[1]);
}

it('serves latest at unversioned URLs', function () {
    $this->get('/docs/widgets')
        ->assertOk()
        ->assertSee('<title>Widgets</title>', false)
        ->assertSee('<h1>Widgets 2.x</h1>', false)
        ->assertSee('data-index-version="2.x"', false)
        ->assertDontSee('role="status"', false)
        ->assertHeaderMissing('X-Robots-Tag');
});

it('serves every version at its label', function (string $label) {
    $this->get("/docs/widgets/{$label}")
        ->assertOk()
        ->assertSee("<h1>Widgets {$label}</h1>", false)
        ->assertSee("data-index-version=\"{$label}\"", false);

    $this->get("/docs/widgets/{$label}/getting-started/installation")
        ->assertOk()
        ->assertSee("<title>Installation · Widgets {$label}</title>", false);
})->with(['3.0.0-beta.2', '1.3.x', '0.x']);

it('keeps serving latest at its label', function () {
    $this->get('/docs/widgets/2.x/components/modal')->assertOk()->assertSee('<title>Modal · Widgets</title>', false);
});

it('lists every version newest first in the version menu', function () {
    expect(array_keys(versionMenu($this->get('/docs/widgets')->getContent())))
        ->toBe(['3.0.0-beta.2', '2.x', '1.3.x', '0.x']);
});

it('keeps the reader on the same page when switching versions', function () {
    expect(versionMenu($this->get('/docs/widgets/getting-started/installation')->getContent()))->toBe([
        '3.0.0-beta.2' => 'http://localhost/docs/widgets/3.0.0-beta.2/getting-started/installation',
        '2.x' => 'http://localhost/docs/widgets/getting-started/installation',
        '1.3.x' => 'http://localhost/docs/widgets/1.3.x/getting-started/installation',
        '0.x' => 'http://localhost/docs/widgets/0.x/getting-started/installation',
    ]);
});

it('follows redirect_from when a page moved between versions', function () {
    // 2.x renamed components/buttons to components/button.
    expect(versionMenu($this->get('/docs/widgets/components/button')->getContent())['0.x'])
        ->toBe('http://localhost/docs/widgets/0.x/components/buttons')
        ->and(versionMenu($this->get('/docs/widgets/0.x/components/buttons')->getContent())['2.x'])
        ->toBe('http://localhost/docs/widgets/components/button');
});

it('opens the landing page of a version that lacks the page', function () {
    expect(versionMenu($this->get('/docs/widgets/components/modal')->getContent()))
        ->toMatchArray(['1.3.x' => 'http://localhost/docs/widgets/1.3.x', '0.x' => 'http://localhost/docs/widgets/0.x']);
});

it('shows a banner for every version but latest', function (string $label, string $status, string $message) {
    $this->get("/docs/widgets/{$label}/getting-started/configuration")
        ->assertOk()
        ->assertSee("data-status=\"{$status}\"", false)
        ->assertSee($message)
        ->assertSee('href="http://localhost/docs/widgets/getting-started/configuration"', false);
})->with([
    ['3.0.0-beta.2', 'next', 'You are reading the documentation for an upcoming release.'],
    ['1.3.x', 'maintained', 'You are reading the documentation for an older version.'],
    ['0.x', 'unmaintained', 'This version is no longer maintained.'],
]);

it('keeps unmaintained versions out of search engines', function () {
    $this->get('/docs/widgets/0.x')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('<meta name="robots" content="noindex">', false);

    $this->get('/docs/widgets/1.3.x')->assertOk()->assertHeaderMissing('X-Robots-Tag');
});

it('redirects aliases to a concrete version', function (string $uri, string $target) {
    $this->get($uri)->assertRedirect($target);
})->with([
    ['/docs/widgets/next', 'http://localhost/docs/widgets/3.0.0-beta.2'],
    ['/docs/widgets/next/components/modal', 'http://localhost/docs/widgets/3.0.0-beta.2/components/modal'],
    ['/docs/widgets/latest/components/modal', 'http://localhost/docs/widgets/components/modal'],
]);

it('fills {{version}} links with the reader\'s version', function () {
    $this->get('/docs/widgets/1.3.x')->assertSee('href="/docs/widgets/1.3.x/getting-started/installation"', false);
    $this->get('/docs/widgets')->assertSee('href="/docs/widgets/getting-started/installation"', false);
});

it('links the sidebar and pager within the reader\'s version', function () {
    $html = $this->get('/docs/widgets/1.3.x/getting-started/installation')->assertOk()->getContent();

    expect($html)
        ->toMatch('#href="http://localhost/docs/widgets/1.3.x/getting-started/installation"\s+wire:navigate\s+data-current#')
        ->toContain('href="http://localhost/docs/widgets/1.3.x/getting-started/configuration" wire:navigate rel="next"')
        ->toContain('x-persist="index-sidebar-widgets-1.3.x"');
});

it('redirects moved pages within a version', function () {
    $this->get('/docs/widgets/components/buttons')->assertRedirect('http://localhost/docs/widgets/components/button')->assertStatus(301);
    $this->get('/docs/widgets/1.3.x/components/buttons')->assertRedirect('http://localhost/docs/widgets/1.3.x/components/button');
    $this->get('/handbook/welcome')->assertRedirect('http://localhost/handbook/onboarding/first-day')->assertStatus(301);
});

it('returns 404 for pages missing from a version', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with([
    '/docs/widgets/1.3.x/components/modal',
    '/docs/widgets/4.x',
    '/docs/widgets/2.x/missing',
]);

it('builds versioned URLs with the facade', function () {
    expect(Index::url('widgets', 'components/button', '1.3.x'))->toBe('http://localhost/docs/widgets/1.3.x/components/button')
        ->and(Index::url('widgets', 'components/button', '2.x'))->toBe('http://localhost/docs/widgets/components/button')
        ->and(Index::url('widgets', 'components/button'))->toBe('http://localhost/docs/widgets/components/button')
        ->and(fn () => Index::url('widgets', '', '9.x'))->toThrow(InvalidArgumentException::class, 'Index project [widgets] has no version [9.x].');
});

it('keeps an unversioned project unversioned', function () {
    expect(Index::versions('handbook')->isVersioned())->toBeFalse();

    $this->get('/handbook/2024/retro')->assertOk()->assertDontSee('data-index-version', false)->assertDontSee('data-version=', false);
});

it('asks the viewIndex gate for each project and version', function () {
    Gate::define('viewIndex', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $version?->label !== '3.0.0-beta.2');

    $this->get('/docs/widgets/3.0.0-beta.2')->assertForbidden();
    $this->get('/handbook')->assertOk();

    expect(array_keys(versionMenu($this->get('/docs/widgets')->assertOk()->getContent())))
        ->toBe(['2.x', '1.3.x', '0.x']);
});

it('lets the gate require sign-in', function () {
    Gate::define('viewIndex', fn (Authenticatable $user): bool => true);

    $this->get('/handbook')->assertForbidden();
});

it('makes every top-level folder a version with versions: folders', function () {
    $this->withProjects(['widgets' => [
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => 'folders',
    ]]);

    expect(array_keys(versionMenu($this->get('/docs/widgets')->assertSee('<h1>Widgets 2.x</h1>', false)->getContent())))
        ->toBe(['3.0.0-beta.2', '2.x', '1.3.x', '0.x']);
});

it('reads a version declaration from the docs.yaml at the docs root', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "versions:\n  2.x: { aliases: [stable] }\n  1.x: { status: unmaintained }\n",
        '1.x/index.md' => '# One',
        '2.x/index.md' => '# Two',
        '2.x/docs.yaml' => "groups:\n  guide: Guide\n",
    ]);

    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    $this->get('/docs/guide')->assertOk()->assertSee('<h1>Two</h1>', false);
    $this->get('/docs/guide/1.x')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/docs/guide/stable')->assertRedirect('http://localhost/docs/guide');
});

it('serves the default version the project names', function () {
    $this->withProjects(['widgets' => [
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => 'folders',
        'default' => '1.3.x',
    ]]);

    $this->get('/docs/widgets')->assertSee('<h1>Widgets 1.3.x</h1>', false);
    $this->get('/docs/widgets/next')->assertRedirect('http://localhost/docs/widgets/3.0.0-beta.2');
});

it('reloads the page of the version being read', function () {
    $this->app['env'] = 'local';
    $component = Livewire::test(LiveReload::class, ['project' => 'widgets', 'version' => '1.3.x', 'url' => 'http://localhost/docs/widgets/1.3.x']);

    $component->call('check')->assertNoRedirect();

    expect($component->get('version'))->toBe('1.3.x');
});

/*
 * A page asks for its project's versions many times, so they're read once
 * per request, also under Octane and between queued jobs (review 3.4).
 */

it('reads a project\'s versions once per request', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "versions: [2.x, 1.x]\n",
        '1.x/index.md' => '# One',
        '2.x/index.md' => '# Two',
        '3.x/index.md' => '# Three',
    ]);

    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    $this->get('/docs/guide/1.x')->assertOk();
    $versions = Index::versions('guide');

    File::put($this->docs.'/docs.yaml', "versions: folders\n");

    expect(Index::versions('guide'))->toBe($versions)
        ->and(Index::versions(Index::project('guide')))->toBe($versions);

    // Octane and the queue worker forget scoped instances between requests and jobs.
    $this->app->forgetScopedInstances();

    expect(Index::versions('guide'))->not->toBe($versions)
        ->and(Index::versions('guide')->latest()?->label)->toBe('3.x');
});

it('reads a project\'s versions again when its caches are forgotten', function () {
    $this->docs = docsFolder(['1.x/index.md' => '# One']);

    $this->withProjects(['guide' => [
        'source' => ['driver' => 'path', 'path' => $this->docs],
        'versions' => 'folders',
    ]]);

    expect(Index::versions('guide')->latest()?->label)->toBe('1.x');

    File::ensureDirectoryExists($this->docs.'/2.x');
    File::put($this->docs.'/2.x/index.md', '# Two');
    Index::forget('guide');

    expect(Index::versions('guide')->latest()?->label)->toBe('2.x');
});

it('doesn\'t remember docs.yaml that fails', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "versions: [\n",
        '1.x/index.md' => '# One',
    ]);

    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    expect(fn () => Index::versions('guide'))->toThrow(InvalidContent::class);

    File::put($this->docs.'/docs.yaml', "versions: [1.x]\n");

    expect(Index::versions('guide')->latest()?->label)->toBe('1.x');
});
