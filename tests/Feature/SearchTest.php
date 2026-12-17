<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Once;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Onelegdev\Index\Cache\Chunked;
use Onelegdev\Index\Facades\Index;
use Onelegdev\Index\Http\RateLimits;
use Onelegdev\Index\Livewire\Search;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Search\SearchDriver;
use Onelegdev\Index\Search\SearchResult;
use Onelegdev\Index\Tests\TestCase;
use Onelegdev\Index\Versions\Version;

/*
 * M5 is done when search finds a heading in an older version and llms.txt
 * lists every page of the latest one (PLAN.md §14).
 */

function searchWidgets(): array
{
    return ['widgets' => [
        'title' => 'Widgets',
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => [
            '3.0.0-beta.2' => [],
            '2.x' => [],
            '1.3.x' => ['status' => 'maintained'],
            '0.x' => ['status' => 'unmaintained'],
        ],
    ]];
}

afterEach(function () {
    if (isset($this->docs)) {
        File::deleteDirectory($this->docs);
    }
});

it('finds a heading in an older version', function () {
    $this->withProjects(searchWidgets());

    $results = Index::search('widgets', '1.3.x', 'legacy themes');

    expect($results)->toHaveCount(1)
        ->and($results[0])->toBeInstanceOf(SearchResult::class)
        ->and($results[0]->title)->toBe('Configuration')
        ->and($results[0]->heading)->toBe('Legacy themes')
        ->and($results[0]->url)->toBe('http://localhost/docs/widgets/1.3.x/getting-started/configuration#legacy-themes')
        ->and($results[0]->excerpt->toHtml())->toContain('<mark>Themes</mark> from 1.2');

    expect(Index::search('widgets', '2.x', 'legacy themes'))->toBe([])
        ->and(Index::search('widgets', null, 'legacy'))->toBe([]);
});

it('links latest results to unversioned URLs', function () {
    $this->withProjects(searchWidgets());

    expect(array_map(fn (SearchResult $result): string => $result->url, Index::search('widgets', null, 'modal')))
        ->toContain('http://localhost/docs/widgets/components/modal');
});

it('ranks titles and headings above text, and needs every word', function () {
    $this->docs = docsFolder([
        'index.md' => "# Home\n\nInstall the package, then configure it.",
        'installation.md' => "# Installation\n\nRun composer.\n\n## Requirements\n\nPHP 8.3 or later.",
        'configuration.md' => "# Configuration\n\n## Install a theme\n\nThemes are optional.",
    ]);

    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    $results = Index::search('guide', null, 'install');

    expect(array_map(fn (SearchResult $result): string => $result->title.' › '.$result->heading, $results))
        ->toBe(['Installation › ', 'Configuration › Install a theme', 'Home › ']);

    expect(Index::search('guide', null, 'install requirements')[0]->heading)->toBe('Requirements')
        ->and(Index::search('guide', null, 'install unrelated'))->toBe([])
        ->and(Index::search('guide', null, 'php later')[0]->heading)->toBe('Requirements')
        ->and(Index::search('guide', null, '   '))->toBe([]);
});

it('indexes prose but not code, examples or raw HTML', function () {
    $this->docs = docsFolder([
        'index.md' => "---\ndescription: Welcome to the guide.\n---\n\n# Home\n\n```php\nsecretFunction();\n```\n\n<div>hiddenmarkup</div>\n\nUse `inlineCode` here.\n\n::: tip\nContainers count too.\n:::",
    ]);

    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    expect(Index::search('guide', null, 'secretfunction'))->toBe([])
        ->and(Index::search('guide', null, 'hiddenmarkup'))->toBe([])
        ->and(Index::search('guide', null, 'inlinecode'))->toHaveCount(1)
        ->and(Index::search('guide', null, 'containers'))->toHaveCount(1)
        ->and(Index::search('guide', null, 'welcome'))->toHaveCount(1);
});

it('caches the index and rebuilds it when a page changes', function () {
    $this->docs = docsFolder(['index.md' => "# Home\n\nAlpha."]);
    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    expect(Index::search('guide', null, 'alpha'))->toHaveCount(1)
        ->and(Cache::get('index:search:guide'))->toBeArray();

    File::put($this->docs.'/index.md', "# Home\n\nBravo, a longer text.");
    touch($this->docs.'/index.md', time() + 5);

    // The next request reads the folder again.
    Once::flush();

    expect(Index::search('guide', null, 'alpha'))->toBe([])
        ->and(Index::search('guide', null, 'bravo'))->toHaveCount(1);
});

it('normalizes the words of each section when it builds the index, not on every search', function () {
    $this->docs = docsFolder(['index.md' => "# Café\n\nCrème brûlée.\n\n## Über alles\n\nNaïve text."]);
    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    Index::search('guide', null, 'cafe');
    $cached = Chunked::get(Cache::store(), 'index:search:guide');

    expect($cached['sections'][1])->toMatchArray([
        'heading' => 'Über alles',
        'titleWords' => ' cafe ',
        'headingWords' => ' uber alles ',
        'textWords' => ' naive text ',
    ]);

    // A search matches the stored words and never normalizes the text again.
    $cached['sections'][1]['textWords'] = ' stored words ';
    Chunked::put(Cache::store(), 'index:search:guide', $cached);

    expect(Index::search('guide', null, 'naive'))->toBe([])
        ->and(Index::search('guide', null, 'stored'))->toHaveCount(1)
        ->and(Index::search('guide', null, 'creme brulee')[0]->title)->toBe('Café');
});

it('builds an index again when it was cached without its words', function () {
    $this->docs = docsFolder(['index.md' => "# Home\n\nAlpha."]);
    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs]]]);

    Index::search('guide', null, 'alpha');
    $cached = Chunked::get(Cache::store(), 'index:search:guide');
    $cached['sections'] = array_map(fn (array $section): array => array_diff_key($section, array_flip(['titleWords', 'headingWords', 'textWords'])), $cached['sections']);
    Chunked::put(Cache::store(), 'index:search:guide', $cached);

    expect(Index::search('guide', null, 'alpha'))->toHaveCount(1)
        ->and(Chunked::get(Cache::store(), 'index:search:guide')['sections'][0]['textWords'])->toBe(' alpha ');
});

it('builds and clears search indexes with index:cache and index:clear', function () {
    $this->withProjects(searchWidgets());

    $this->artisan('index:cache')->expectsOutputToContain('Cached the manifest and search index of 4 versions.')->assertSuccessful();

    expect(Cache::get('index:search:widgets:1.3.x'))->toBeArray()
        ->and(Cache::get('index:search:widgets:0.x'))->toBeArray();

    $this->artisan('index:clear')->assertSuccessful();

    expect(Cache::get('index:search:widgets:1.3.x'))->toBeNull();
});

it('runs index:cache and index:clear with optimize', function () {
    // Running optimize itself would cache the shared Testbench app's config.
    expect(ServiceProvider::$optimizeCommands['index'] ?? null)->toBe('index:cache')
        ->and(ServiceProvider::$optimizeClearCommands['index'] ?? null)->toBe('index:clear');
});

it('compiles every view in the index namespace without Flux Pro, as view:cache does', function () {
    foreach (File::allFiles(__DIR__.'/../../resources/views') as $file) {
        expect(Blade::compileString($file->getContents()))->toBeString();
    }
});

it('uses the configured cache store', function () {
    config(['cache.stores.docs' => ['driver' => 'array'], 'index.cache.store' => 'docs']);
    $this->withProjects(searchWidgets());

    $this->artisan('index:cache')->assertSuccessful();

    expect(Cache::store('docs')->get('index:search:widgets:2.x'))->toBeArray()
        ->and(Cache::get('index:search:widgets:2.x'))->toBeNull();
});

it('searches from the dialog in the reader\'s version', function () {
    $this->withProjects(searchWidgets());

    Livewire::test(Search::class, ['project' => 'widgets', 'version' => '1.3.x'])
        ->assertDontSee('data-index-search-result', false)
        ->set('query', 'legacy')
        ->assertSee('Legacy themes')
        ->assertSee('href="http://localhost/docs/widgets/1.3.x/getting-started/configuration#legacy-themes"', false)
        ->set('query', 'nothing matches this')
        ->assertSee('No results for “nothing matches this”');
});

it('renders the search dialog and its triggers on every page', function () {
    $this->withProjects(searchWidgets());

    $html = $this->get('/docs/widgets/1.3.x')->assertOk()->getContent();

    expect(substr_count($html, 'data-index-search-trigger'))->toBe(2)
        ->and(substr_count($html, 'data-index-search>'))->toBe(1)
        ->and($html)->toContain('x-on:keydown.window.meta.k.prevent');
});

it('asks the viewIndex gate before searching', function () {
    Gate::define('viewIndex', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $version?->label !== '3.0.0-beta.2');
    $this->withProjects(searchWidgets());

    Livewire::test(Search::class, ['project' => 'widgets', 'version' => '3.0.0-beta.2'])
        ->set('query', 'button')
        ->assertForbidden();
});

it('limits how often a reader searches', function () {
    $this->withProjects(searchWidgets());

    $search = Livewire::test(Search::class, ['project' => 'widgets', 'version' => '1.3.x']);

    foreach (range(1, 120) as $i) {
        $search->set('query', 'legacy '.str_repeat('a', $i % 2 + 1));
    }

    $search->set('query', 'legacy')
        ->assertDontSee('Legacy themes')
        ->assertSee('Too many searches. Try again in');

    $this->travel(61)->seconds();

    $search->set('query', 'legacy ')->assertSee('Legacy themes');
});

it('takes a search rate limit the app defines', function () {
    RateLimiter::for(RateLimits::SEARCH, fn (): Limit => Limit::perMinute(1));
    $this->withProjects(searchWidgets());

    Livewire::test(Search::class, ['project' => 'widgets', 'version' => '1.3.x'])
        ->set('query', 'legacy')
        ->assertSee('Legacy themes')
        ->set('query', 'legacy themes')
        ->assertSee('Too many searches.');
});

it('uses a search driver of your own', function () {
    config(['index.search.driver' => FakeSearchDriver::class]);
    $this->withProjects(searchWidgets());

    expect(Index::search('widgets', '1.3.x', 'anything')[0]->title)->toBe('widgets 1.3.x anything');

    config(['index.search.driver' => stdClass::class]);

    expect(fn () => Index::search('widgets', null, 'x'))->toThrow(InvalidArgumentException::class, 'must be [local] or the class of a');
});

final class FakeSearchDriver implements SearchDriver
{
    public function search(Project $project, ?Version $version, string $query, int $limit = 10): array
    {
        return [new SearchResult('/x', "{$project->handle} {$version?->label} {$query}", null, new HtmlString(''), 1.0)];
    }
}
