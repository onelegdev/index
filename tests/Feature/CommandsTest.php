<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Onelegdev\Rubric\Events\CachesCleared;
use Onelegdev\Rubric\Tests\TestCase;

function copiedWidgets(): string
{
    $root = sys_get_temp_dir().'/rubric-widgets-'.bin2hex(random_bytes(6));

    File::copyDirectory(TestCase::fixture('widgets'), $root);

    return $root;
}

beforeEach(function () {
    $this->root = copiedWidgets();

    $this->withProjects(['widgets' => [
        'title' => 'Widgets',
        'source' => ['driver' => 'path', 'path' => $this->root],
        'versions' => 'folders',
    ]]);
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('snapshots every example and live block of a version', function () {
    File::ensureDirectoryExists($this->root.'/2.x/.snapshots');
    File::put($this->root.'/2.x/.snapshots/stale.html', 'old');

    $this->artisan('rubric:snapshot', ['project' => 'widgets', 'version' => '2.x'])
        ->expectsOutputToContain('Stored 3 snapshots for Widgets 2.x')
        ->assertSuccessful();

    $files = collect(File::allFiles($this->root.'/2.x/.snapshots', true))
        ->map(fn (SplFileInfo $file): string => str_replace('\\', '/', $file->getRelativePathname()))
        ->sort()->values()->all();

    expect($files)->toHaveCount(3)
        ->toContain('button-variants.html', 'counter.html')
        ->and(File::get($this->root.'/2.x/.snapshots/counter.html'))
        ->toContain('Clicked 0 times')
        ->not->toContain('wire:');
});

it('freezes a version so its examples show as static previews', function () {
    File::deleteDirectory($this->root.'/1.3.x/.snapshots');

    $this->get('/docs/widgets/1.3.x/components/button')->assertDontSee('data-rubric-static', false);

    $this->artisan('rubric:snapshot', ['project' => 'widgets', 'version' => '1.3.x'])->assertSuccessful();

    $this->get('/docs/widgets/1.3.x/components/button')->assertSee('data-rubric-static', false)->assertSee('Delete');
});

it('tells the app when a snapshot or rubric:clear changed docs, but not on rubric:cache', function () {
    Event::fake([CachesCleared::class]);

    // A deploy runs rubric:cache, and the app knows about its own deploys.
    $this->artisan('rubric:cache')->assertSuccessful();
    Event::assertNotDispatched(CachesCleared::class);

    $this->artisan('rubric:snapshot', ['project' => 'widgets', 'version' => '1.3.x'])->assertSuccessful();
    Event::assertDispatched(CachesCleared::class, fn (CachesCleared $event): bool => $event->project->handle === 'widgets' && $event->version === '1.3.x');

    $this->artisan('rubric:clear')->assertSuccessful();
    Event::assertDispatched(CachesCleared::class, fn (CachesCleared $event): bool => $event->project->handle === 'widgets' && $event->version === null);
    Event::assertDispatchedTimes(CachesCleared::class, 2);
});

it('refuses to snapshot unknown versions', function () {
    $this->artisan('rubric:snapshot', ['project' => 'widgets', 'version' => '9.x'])
        ->expectsOutputToContain('has no version [9.x]')
        ->assertFailed();
});

it('passes on docs without problems and warns about versions without snapshots', function () {
    $this->artisan('rubric:check')
        ->expectsOutputToContain('[widgets 3.0.0-beta.2] is not installed and has no snapshots')
        ->expectsOutputToContain('Checked 18 pages in 1 project.')
        ->assertSuccessful();
});

it('fails on broken links, broken redirects and examples that throw', function () {
    File::put($this->root.'/2.x/broken.md', "# Broken\n\n[Gone](/docs/widgets/nope) and [Old](/docs/widgets/{{version}}/getting-started/installation) and [Elsewhere](/pricing).\n\n<x-rubric::example file=\"missing\" />");
    File::put($this->root.'/2.x/02-components/throws.md', "# Throws\n\n```blade +live\n{{ throw new RuntimeException('Example exploded') }}\n```");
    File::put($this->root.'/2.x/docs.yaml', "redirects:\n  old: nowhere\n");

    $this->artisan('rubric:check', ['project' => 'widgets'])
        ->expectsOutputToContain('The example [missing] does not exist')
        ->expectsOutputToContain('Example exploded')
        ->expectsOutputToContain('The redirect from [old] points at [nowhere]')
        ->doesntExpectOutputToContain('links to [/docs/widgets/getting-started/installation]')
        ->doesntExpectOutputToContain('/pricing')
        ->assertFailed();
});

it('fails on redirects off the site in untrusted projects', function () {
    File::put($this->root.'/2.x/docs.yaml', "redirects:\n  old: https://example.com\n");

    $this->withProjects(['widgets' => [
        'trusted' => false,
        'source' => ['driver' => 'path', 'path' => $this->root],
        'versions' => 'folders',
    ]]);

    $this->artisan('rubric:check', ['project' => 'widgets'])
        ->expectsOutputToContain('The redirect from [old] points at [https://example.com], which leaves the site.')
        ->assertFailed();
});

it('reports links to missing pages', function () {
    File::put($this->root.'/2.x/links.md', "# Links\n\n[Gone](/docs/widgets/nope) and [Older](/docs/widgets/1.3.x/components/modal) and [Alias](/docs/widgets/next/getting-started/installation)");

    $this->artisan('rubric:check', ['project' => 'widgets'])
        ->expectsOutputToContain('[widgets 2.x] [links.md] links to [/docs/widgets/nope], which is not a page.')
        ->expectsOutputToContain('links to [/docs/widgets/1.3.x/components/modal], which is not a page.')
        ->doesntExpectOutputToContain('/next/')
        ->assertFailed();
});
