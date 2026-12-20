<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Once;
use Illuminate\Testing\TestResponse;
use Onelegdev\Index\Cache\Chunked;
use Onelegdev\Index\Index;

/*
 * Rendered pages of a docs folder are cached under the folder's fingerprint,
 * as delivered pages are under their revision, so Markdown and highlighting
 * run once per change rather than once per request (review 3.3).
 */

afterEach(function () {
    File::deleteDirectory($this->docs);
});

beforeEach(function () {
    $this->docs = docsFolder([
        'index.md' => "# Home\n\n::: tip\nAlpha.\n:::",
        'live.md' => "# Live\n\n<x-index::since version=\"1.0\" />\n\n::: tip\nBravo.\n:::",
    ]);

    $this->withProjects(['guide' => [
        'source' => ['driver' => 'path', 'path' => $this->docs],
    ]]);

    // The callout view renders only while a page's Markdown becomes HTML.
    $this->renders = 0;
    View::composer('index::kits.default.callout', function (): void {
        $this->renders++;
    });

    // A new request: the registry is scoped, and once() is forgotten too.
    $this->request = function (string $url): TestResponse {
        Once::flush();
        $this->app->forgetScopedInstances();

        return $this->get($url)->assertOk();
    };
});

it('renders a page once until its docs change', function () {
    ($this->request)('/docs/guide')->assertSee('Alpha.');
    ($this->request)('/docs/guide')->assertSee('Alpha.');

    expect($this->renders)->toBe(1);

    File::put($this->docs.'/index.md', "# Home\n\n::: tip\nAlpha, edited.\n:::");
    touch($this->docs.'/index.md', time() + 5);

    ($this->request)('/docs/guide')->assertSee('Alpha, edited.');

    expect($this->renders)->toBe(2);
});

it('renders pages again after index:cache or index:clear, since views and kits may have changed', function (string $command) {
    ($this->request)('/docs/guide');

    $this->artisan($command)->assertSuccessful();

    ($this->request)('/docs/guide');
    ($this->request)('/docs/guide');

    expect($this->renders)->toBe(2);
})->with(['index:cache', 'index:clear']);

it('renders a page again for another kit or trust, which the docs\' fingerprint doesn\'t show', function () {
    $this->artisan('index:cache')->assertSuccessful();

    ($this->request)('/docs/guide')->assertDontSee('data-flux-callout', false);

    config(['index.projects.guide.trusted' => false]);
    ($this->request)('/docs/guide');

    expect($this->renders)->toBe(2);

    config(['index.projects.guide.kit' => 'flux']);
    ($this->request)('/docs/guide')->assertSee('data-flux-callout', false);
});

it('caches a page once per locale, since kit views translate callout titles while it renders (review 10.2)', function () {
    Lang::addLines(['index.callouts.tip' => 'Tips'], 'sv', 'index');

    ($this->request)('/docs/guide')->assertSee('Tip')->assertDontSee('Tips');

    // The views translate through the translator, which an app may set on its own.
    Lang::setLocale('sv');
    ($this->request)('/docs/guide')->assertSee('Tips');

    app()->setLocale('en');
    ($this->request)('/docs/guide')->assertDontSee('Tips');

    expect($this->renders)->toBe(2);
});

it('renders a version\'s pages again when a newer version takes over, so their links stay in it', function () {
    $docs = docsFolder(['1.x/index.md' => "# One\n\n[Install](/docs/guide/{{version}}/install)"]);
    $this->withProjects(['guide' => [
        'source' => ['driver' => 'path', 'path' => $docs],
        'versions' => 'folders',
    ]]);

    try {
        $this->artisan('index:cache')->assertSuccessful();

        ($this->request)('/docs/guide')->assertSee('href="/docs/guide/install"', false);

        // The 1.x folder, and so its recorded fingerprint, doesn't change.
        File::ensureDirectoryExists($docs.'/2.x');
        File::put($docs.'/2.x/index.md', '# Two');

        ($this->request)('/docs/guide')->assertSee('Two');
        ($this->request)('/docs/guide/1.x')->assertSee('href="/docs/guide/1.x/install"', false);
    } finally {
        File::deleteDirectory($docs);
    }
});

it('keeps fingerprints, manifests and pages in the configured cache store', function () {
    config(['cache.stores.docs' => ['driver' => 'array'], 'index.cache.store' => 'docs']);

    $this->artisan('index:cache')->assertSuccessful();
    ($this->request)('/docs/guide');

    // Nothing in the default store is needed to serve the cached page.
    Cache::store()->flush();
    ($this->request)('/docs/guide')->assertSee('Alpha.');

    expect($this->renders)->toBe(1)
        ->and(Cache::store('docs')->get('index:fingerprint:guide'))->toBeArray()
        ->and(Chunked::get(Cache::store('docs'), 'index:manifest:guide'))->toBeArray()
        ->and(Cache::store('docs')->get(Index::PAGE_GENERATION_KEY))->toBeString()
        ->and(Cache::get('index:fingerprint:guide'))->toBeNull()
        ->and(Chunked::get(Cache::store(), 'index:manifest:guide'))->toBeNull();
});

it('never caches a page where Blade ran', function () {
    ($this->request)('/docs/guide/live')->assertSee('Bravo.');
    ($this->request)('/docs/guide/live')->assertSee('Bravo.');

    expect($this->renders)->toBe(2);
});

it('renders every request in local development', function () {
    $this->app['env'] = 'local';

    ($this->request)('/docs/guide');
    ($this->request)('/docs/guide');

    expect($this->renders)->toBe(2);
});

describe('Markdown twins and llms-full.txt', function () {
    beforeEach(function () {
        // The snippet is read while the page becomes Markdown, so a stale
        // snippet shows that the export came from the cache.
        File::put($this->docs.'/snippet.md', "# Snippet\n\n<<< examples/hello.php");
        File::ensureDirectoryExists($this->docs.'/examples');
        File::put($this->docs.'/examples/hello.php', "<?php echo 'first';");

        $this->editSnippet = fn () => File::put($this->docs.'/examples/hello.php', "<?php echo 'second';");
    });

    it('exports a page once until its docs change', function () {
        ($this->request)('/docs/guide/snippet.md')->assertSee("echo 'first'", false);

        ($this->editSnippet)();
        touch($this->docs.'/examples/hello.php', time() + 5);

        // The fingerprint follows the folder, so the edit shows at once.
        ($this->request)('/docs/guide/snippet.md')->assertSee("echo 'second'", false);
    });

    it('serves cached pages in llms-full.txt and Markdown twins after index:cache', function () {
        $this->artisan('index:cache')->assertSuccessful();

        ($this->request)('/docs/guide/llms-full.txt')->assertSee("echo 'first'", false);

        // index:cache recorded the fingerprint, so the edit isn't read.
        ($this->editSnippet)();

        ($this->request)('/docs/guide/llms-full.txt')->assertSee("echo 'first'", false);
        ($this->request)('/docs/guide/snippet.md')->assertSee("echo 'first'", false);

        $this->artisan('index:cache')->assertSuccessful();

        ($this->request)('/docs/guide/llms-full.txt')->assertSee("echo 'second'", false);
    });

    it('exports every request in local development', function () {
        $this->app['env'] = 'local';

        ($this->request)('/docs/guide/snippet.md')->assertSee("echo 'first'", false);

        ($this->editSnippet)();

        ($this->request)('/docs/guide/snippet.md')->assertSee("echo 'second'", false);
    });
});
