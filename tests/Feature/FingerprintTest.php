<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Once;
use Onelegdev\Index\Cache\Chunked;
use Onelegdev\Index\Facades\Index;

/*
 * Cached manifests and search indexes are kept under a fingerprint of each
 * version's files. Outside local development a folder is read at most once
 * per request, and not at all once index:cache has recorded it (review 3.2).
 */

afterEach(function () {
    File::deleteDirectory($this->docs);
});

beforeEach(function () {
    $this->docs = docsFolder([
        '1.x/index.md' => '# One',
        '2.x/index.md' => '# Two',
        '2.x/guide.md' => '# Guide',
    ]);

    $this->withProjects(['guide' => [
        'source' => ['driver' => 'path', 'path' => $this->docs],
        'versions' => 'folders',
    ]]);

    $this->edit = function (string $path, string $contents): void {
        File::put($this->docs.'/'.$path, $contents);
        touch($this->docs.'/'.$path, time() + 5);
    };
});

it('reads each version\'s folder once per request', function () {
    $before = Index::fingerprint('guide', '2.x');
    expect(Index::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide');

    ($this->edit)('2.x/guide.md', '# Guide, edited');

    expect(Index::fingerprint('guide', '2.x'))->toBe($before)
        ->and(Index::fingerprint('guide', '1.x'))->not->toBe($before);

    // The next request reads the folder again.
    Once::flush();

    expect(Index::fingerprint('guide', '2.x'))->not->toBe($before)
        ->and(Index::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide, edited');
});

it('serves a page and its version menu', function () {
    $this->get('/docs/guide/1.x')->assertOk()->assertSee('One');

    ($this->edit)('1.x/index.md', '# One, edited');
    Once::flush();

    $this->get('/docs/guide/1.x')->assertOk()->assertSee('One, edited');
});

it('trusts the fingerprints index:cache recorded until the next index:cache or index:clear', function () {
    $this->artisan('index:cache')->assertSuccessful();

    expect(Cache::get('index:fingerprint:guide:2.x'))->toMatchArray(['root' => str_replace('\\', '/', $this->docs).'/2.x']);

    ($this->edit)('2.x/guide.md', '# Guide, edited');
    Once::flush();

    expect(Index::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide');
    $this->get('/docs/guide/guide')->assertOk()->assertSee('Guide')->assertDontSee('Guide, edited');

    $this->artisan('index:cache')->assertSuccessful();

    expect(Index::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide, edited');

    $this->artisan('index:clear')->assertSuccessful();

    expect(Cache::get('index:fingerprint:guide:2.x'))->toBeNull();

    ($this->edit)('2.x/guide.md', '# Guide, edited again');
    Once::flush();

    expect(Index::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide, edited again');
});

it('ignores a fingerprint recorded for another folder', function () {
    $this->artisan('index:cache')->assertSuccessful();

    // A new release, deployed to its own folder without running index:cache.
    $release = docsFolder(['1.x/index.md' => '# One', '2.x/index.md' => '# Two', '2.x/guide.md' => '# Guide, released']);
    config(['index.projects.guide.source.path' => $release]);
    Once::flush();

    try {
        expect(Index::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide, released');
    } finally {
        File::deleteDirectory($release);
    }
});

it('reads the folder again when the cached manifest has another shape', function () {
    $this->artisan('index:cache')->assertSuccessful();

    // A manifest an earlier release of Index cached, under the same fingerprint.
    $cached = Chunked::get(Cache::store(), 'index:manifest:guide:2.x');
    unset($cached['manifest']['pages'][0]['slug']);
    Chunked::put(Cache::store(), 'index:manifest:guide:2.x', $cached);
    $this->app->forgetScopedInstances();

    expect(Index::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide');
    $this->get('/docs/guide/guide')->assertOk()->assertSee('Guide');

    expect(Chunked::get(Cache::store(), 'index:manifest:guide:2.x')['manifest']['pages'][0])->toHaveKey('slug');
});

it('keeps a manifest with a redirect from a number in the cache', function () {
    // PHP keeps the path `2024` as an integer key of the manifest's redirects.
    ($this->edit)('2.x/guide.md', "---\nredirect_from: ['2024']\n---\n# Guide");
    $this->artisan('index:cache')->assertSuccessful();

    ($this->edit)('2.x/guide.md', "---\nredirect_from: ['2024']\n---\n# Guide, edited");
    $this->app->forgetScopedInstances();
    Once::flush();

    // Read from the cache, so the edit waits for the next index:cache.
    expect(Index::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide');
    $this->get('/docs/guide/2024')->assertRedirect('http://localhost/docs/guide/guide')->assertStatus(301);
});

it('always reads the folder in local development', function () {
    $this->artisan('index:cache')->assertSuccessful();
    $this->app['env'] = 'local';
    $before = Index::fingerprint('guide', '2.x');

    ($this->edit)('2.x/guide.md', "# Guide\n\nBravo.");
    Once::flush();

    expect(Index::fingerprint('guide', '2.x'))->not->toBe($before)
        ->and(searchDocs('guide', '2.x', 'bravo'))->toHaveCount(1);
});
