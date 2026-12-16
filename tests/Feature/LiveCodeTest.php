<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Onelegdev\Index\Examples\ExampleMode;
use Onelegdev\Index\Facades\Index;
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

    expect(Index::examples('widgets')->mode)->toBe(ExampleMode::Live);

    Livewire::test('index-widgets-2-x::counter')
        ->assertSee('Clicked 0 times')
        ->call('increment')
        ->call('increment')
        ->assertSee('Clicked 2 times');
});

it('registers live examples while booting, so Livewire finds them on later requests', function () {
    config(['index.projects' => widgets()]);

    app(Onelegdev\Index\Index::class)->registerExamples();

    Livewire::test('index-widgets-2-x::counter')->call('increment')->assertSee('Clicked 1 times');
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

    expect(Index::liveVersion('widgets')?->label)->toBe('2.x')
        ->and(Index::examples('widgets', '2.x')->mode)->toBe(ExampleMode::Live)
        ->and(Index::examples('widgets', '1.3.x')->mode)->toBe(ExampleMode::Snapshot);

    $this->get('/docs/widgets/2.x/components/button')->assertOk()->assertDontSee('data-index-static', false);
    $this->get('/docs/widgets/components/button')->assertOk()->assertSee('data-index-static', false);
});

it('runs no version live when the package is not installed', function () {
    $this->withProjects(widgets(['package' => 'acme/widgets']));

    expect(Index::liveVersion('widgets'))->toBeNull()
        ->and(Index::examples('widgets', '2.x')->mode)->toBe(ExampleMode::Snapshot);
});

it('shows examples of untrusted projects as source only', function () {
    $this->withProjects(widgets(['trusted' => false]));

    $html = $this->get('/docs/widgets/1.3.x/components/button')->assertOk()->getContent();

    expect($html)->not->toContain('data-index-example')
        ->not->toContain('data-widgets-button')
        ->and(Index::examples('widgets')->mode)->toBe(ExampleMode::Source);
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
