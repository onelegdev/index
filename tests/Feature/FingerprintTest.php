<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Once;
use Onelegdev\Rubric\Cache\Chunked;
use Onelegdev\Rubric\Facades\Rubric;

/*
 * Cached manifests and search indexes are kept under a fingerprint of each
 * version's files. Outside local development a folder is read at most once
 * per request, and not at all once rubric:cache has recorded it.
 */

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
    $before = Rubric::fingerprint('guide', '2.x');
    expect(Rubric::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide');

    ($this->edit)('2.x/guide.md', '# Guide, edited');

    expect(Rubric::fingerprint('guide', '2.x'))->toBe($before)
        ->and(Rubric::fingerprint('guide', '1.x'))->not->toBe($before);

    // The next request reads the folder again.
    Once::flush();

    expect(Rubric::fingerprint('guide', '2.x'))->not->toBe($before)
        ->and(Rubric::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide, edited');
});

it('serves a page and its version menu', function () {
    $this->get('/docs/guide/1.x')->assertOk()->assertSee('One');

    ($this->edit)('1.x/index.md', '# One, edited');
    Once::flush();

    $this->get('/docs/guide/1.x')->assertOk()->assertSee('One, edited');
});

it('trusts the fingerprints rubric:cache recorded until the next rubric:cache or rubric:clear', function () {
    $this->artisan('rubric:cache')->assertSuccessful();

    expect(Cache::get('rubric:fingerprint:guide:2.x'))->toMatchArray(['root' => str_replace('\\', '/', $this->docs).'/2.x']);

    ($this->edit)('2.x/guide.md', '# Guide, edited');
    Once::flush();

    expect(Rubric::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide');
    $this->get('/docs/guide/guide')->assertOk()->assertSee('Guide')->assertDontSee('Guide, edited');

    $this->artisan('rubric:cache')->assertSuccessful();

    expect(Rubric::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide, edited');

    $this->artisan('rubric:clear')->assertSuccessful();

    expect(Cache::get('rubric:fingerprint:guide:2.x'))->toBeNull();

    ($this->edit)('2.x/guide.md', '# Guide, edited again');
    Once::flush();

    expect(Rubric::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide, edited again');
});

it('ignores a fingerprint recorded for another folder', function () {
    $this->artisan('rubric:cache')->assertSuccessful();

    // A new release, deployed to its own folder without running rubric:cache.
    $release = docsFolder(['1.x/index.md' => '# One', '2.x/index.md' => '# Two', '2.x/guide.md' => '# Guide, released']);
    config(['rubric.projects.guide.source.path' => $release]);
    Once::flush();

    expect(Rubric::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide, released');
});

it('reads the folder again when the cached manifest has another shape', function () {
    $this->artisan('rubric:cache')->assertSuccessful();

    // A manifest an earlier release of Rubric cached, under the same fingerprint.
    $cached = Chunked::get(Cache::store(), 'rubric:manifest:guide:2.x');
    unset($cached['manifest']['pages'][0]['slug']);
    Chunked::put(Cache::store(), 'rubric:manifest:guide:2.x', $cached);
    $this->app->forgetScopedInstances();

    expect(Rubric::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide');
    $this->get('/docs/guide/guide')->assertOk()->assertSee('Guide');

    expect(Chunked::get(Cache::store(), 'rubric:manifest:guide:2.x')['manifest']['pages'][0])->toHaveKey('slug');
});

it('keeps a manifest with a redirect from a number in the cache', function () {
    // PHP keeps the path `2024` as an integer key of the manifest's redirects.
    ($this->edit)('2.x/guide.md', "---\nredirect_from: ['2024']\n---\n# Guide");
    $this->artisan('rubric:cache')->assertSuccessful();

    ($this->edit)('2.x/guide.md', "---\nredirect_from: ['2024']\n---\n# Guide, edited");
    $this->app->forgetScopedInstances();
    Once::flush();

    // Read from the cache, so the edit waits for the next rubric:cache.
    expect(Rubric::manifest('guide', '2.x')->page('guide')->title)->toBe('Guide');
    $this->get('/docs/guide/2024')->assertRedirect('http://localhost/docs/guide/guide')->assertStatus(301);
});

it('always reads the folder in local development', function () {
    $this->artisan('rubric:cache')->assertSuccessful();
    $this->app['env'] = 'local';
    $before = Rubric::fingerprint('guide', '2.x');

    ($this->edit)('2.x/guide.md', "# Guide\n\nBravo.");
    Once::flush();

    expect(Rubric::fingerprint('guide', '2.x'))->not->toBe($before)
        ->and(searchDocs('guide', '2.x', 'bravo'))->toHaveCount(1);
});
