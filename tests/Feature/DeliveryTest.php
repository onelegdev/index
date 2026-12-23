<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Onelegdev\Rubric\Delivery\PullDocs;
use Onelegdev\Rubric\Delivery\Signature;
use Onelegdev\Rubric\Events\CachesCleared;
use Onelegdev\Rubric\Facades\Rubric;
use Onelegdev\Rubric\Http\RateLimits;
use Onelegdev\Rubric\Sources\Bundle;
use Onelegdev\Rubric\Sources\BundleStore;
use Onelegdev\Rubric\Sources\BundleTooLargeException;
use Onelegdev\Rubric\Sources\PathSource;
use Onelegdev\Rubric\Tests\TestCase;

/**
 * Configures this app as a docs site that receives two projects.
 *
 * @param  array<string, mixed>  $widgets  Extra config for the widgets project
 */
function docsSite(TestCase $test, string $disk = 'local', array $widgets = []): void
{
    Storage::fake($disk);

    config(['rubric.storage.disk' => $disk, 'rubric.webhook.secret' => 'secret']);

    $test->withProjects([
        'widgets' => ['title' => 'Widgets', 'source' => ['driver' => 'disk'], ...$widgets],
        'gadgets' => ['title' => 'Gadgets', 'prefix' => 'docs/gadgets', 'source' => ['driver' => 'disk']],
    ]);
}

/**
 * Makes Rubric cache in an array store that, as memcached does, refuses an
 * entry larger than 1 MB without an error.
 */
function memcachedLikeStore(): ArrayStore
{
    $store = new class extends ArrayStore
    {
        public int $largest = 0;

        public function put($key, $value, $seconds)
        {
            $size = strlen(serialize($value));
            $this->largest = max($this->largest, $size);

            return $size > 1024 * 1024 ? false : parent::put($key, $value, $seconds);
        }

        /** @return list<string> */
        public function keys(): array
        {
            return array_map(strval(...), array_keys($this->storage));
        }
    };

    Cache::extend('memcached-like', fn () => Cache::repository($store));
    config(['cache.stores.memcached-like' => ['driver' => 'memcached-like'], 'rubric.cache.store' => 'memcached-like']);

    return $store;
}

/**
 * Makes Rubric cache in an array store that, as the database store does on
 * MySQL and on Postgres, and DynamoDB, refuses an entry that isn't valid
 * UTF-8 with an error: they keep entries as text.
 */
function textOnlyStore(): ArrayStore
{
    $store = new class extends ArrayStore
    {
        public function put($key, $value, $seconds)
        {
            if (! mb_check_encoding(serialize($value), 'UTF-8')) {
                throw new RuntimeException("SQLSTATE[22021]: invalid byte sequence for encoding \"UTF8\" in [{$key}]");
            }

            return parent::put($key, $value, $seconds);
        }
    };

    Cache::extend('text-only', fn () => Cache::repository($store));
    config(['cache.stores.text-only' => ['driver' => 'text-only'], 'rubric.cache.store' => 'text-only']);

    return $store;
}

/**
 * A large docs folder: one page of about 1.5 MB, besides a small home page.
 *
 * @return array{string, string}
 */
function largeDocs(): array
{
    $large = "# Reference\n\n".str_repeat("Every option of every widget, described at length.\n\n", 30_000)."The last line.\n";

    return [docsFolder(['index.md' => "# Widgets 2.x\n\nStart with the reference.", 'reference.md' => $large]), $large];
}

function bundleOf(string $folder, string $project, string $version): Bundle
{
    return Bundle::fromSource(new PathSource($folder), $project, $version);
}

/**
 * A bundle of version folders, as `rubric:publish` builds for a project that
 * keeps its versions as folders.
 *
 * @param  array<string, array<string, string>>  $versions  Each version's files keyed by path, by label
 * @param  array<string, array<string, mixed>>  $options  Each version's options, by label
 */
function foldersOf(string $project, array $versions, array $options = []): Bundle
{
    $files = [];

    foreach ($versions as $label => $own) {
        foreach ($own as $path => $contents) {
            $files[$label.'/'.$path] = $contents;
        }
    }

    return new Bundle($project, null, $files, Bundle::hash($files), versions: array_map(
        fn (string $label): array => $options[$label] ?? [],
        array_combine(array_keys($versions), array_keys($versions)),
    ));
}

/**
 * @param  array<string, string>  $headers
 */
function webhook(TestCase $test, string $event, string $body, ?string $signature = null, array $headers = []): TestResponse
{
    return $test->call('POST', '/rubric/webhook', server: [
        'HTTP_X_RUBRIC_EVENT' => $event,
        'HTTP_X_RUBRIC_SIGNATURE' => $signature ?? Signature::sign($body, 'secret'),
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/octet-stream',
        ...$headers,
    ], content: $body);
}

it('serves two projects delivered from separate repositories on any disk', function (string $disk) {
    docsSite($this, $disk);

    $this->get('/docs/widgets')->assertNotFound();

    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode())
        ->assertOk()
        ->assertJson(['project' => 'widgets', 'version' => '2.x']);

    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/1.3.x'), 'widgets', '1.3.x')->encode())->assertOk();
    webhook($this, 'bundle', bundleOf(TestCase::fixture('handbook'), 'gadgets', '1.x')->encode())->assertOk();

    $this->get('/docs/widgets')->assertOk()->assertSee('Widgets 2.x');
    $this->get('/docs/widgets/getting-started/installation')->assertOk();
    $this->get('/docs/widgets/1.3.x')->assertOk()->assertSee('documentation for an older version');
    $this->get('/docs/gadgets/onboarding/first-day')->assertOk();

    Storage::disk($disk)->assertExists(['rubric/widgets/versions.json', 'rubric/gadgets/versions.json']);
})->with(['one server' => 'local', 'Laravel Cloud' => 's3']);

it('puts a docs change live without a deploy', function () {
    docsSite($this);

    $first = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x');
    webhook($this, 'bundle', $first->encode())->assertOk();
    $this->get('/docs/widgets')->assertSee('Start with');

    $folder = docsFolder(['index.md' => "# Widgets 2.x\n\nA freshly published introduction."]);
    $second = bundleOf($folder, 'widgets', '2.x');
    webhook($this, 'bundle', $second->encode())->assertOk()->assertJson(['revision' => $second->revision]);

    $this->get('/docs/widgets')->assertSee('A freshly published introduction.')->assertDontSee('Start with');
    $this->get('/docs/widgets/getting-started/installation')->assertNotFound();

    Storage::disk('local')->assertMissing("rubric/widgets/2.x/{$first->revision}.bundle");
    Storage::disk('local')->assertExists("rubric/widgets/2.x/{$second->revision}.bundle");
});

it('tells the app when a delivery or a clear request changed a version', function () {
    docsSite($this);
    Event::fake([CachesCleared::class]);

    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode())->assertOk();

    Event::assertDispatchedTimes(CachesCleared::class, 1);
    Event::assertDispatched(CachesCleared::class, fn (CachesCleared $event): bool => $event->project->handle === 'widgets' && $event->version === '2.x');

    // `rubric:publish --disk` writes into the bucket and then asks for this.
    webhook($this, 'clear', (string) json_encode(['project' => 'gadgets', 'version' => '1.x']))->assertOk();
    webhook($this, 'clear', (string) json_encode(['project' => 'gadgets']))->assertOk();

    Event::assertDispatched(CachesCleared::class, fn (CachesCleared $event): bool => $event->project->handle === 'gadgets' && $event->version === '1.x');
    Event::assertDispatched(CachesCleared::class, fn (CachesCleared $event): bool => $event->project->handle === 'gadgets' && $event->version === null);
    Event::assertDispatchedTimes(CachesCleared::class, 3);
});

it('reads the storage disk once per revision', function () {
    docsSite($this);

    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode())->assertOk();
    $this->get('/docs/widgets/components/modal')->assertOk();

    // The cache still has everything, so the disk isn't read.
    Storage::disk('local')->deleteDirectory('rubric');

    $this->get('/docs/widgets/components/modal')->assertOk();
    $this->get('/docs/widgets/getting-started/configuration')->assertOk();

    webhook($this, 'clear', (string) json_encode(['project' => 'widgets']))->assertOk();

    $this->get('/docs/widgets/components/modal')->assertNotFound();
});

it('caches a large bundle in entries a store limited to 1 MB accepts', function () {
    docsSite($this);
    $store = memcachedLikeStore();
    [$folder, $large] = largeDocs();

    webhook($this, 'bundle', bundleOf($folder, 'widgets', '2.x')->encode())->assertOk();

    // The bundle, the manifest, the search index and the page are each
    // larger than 1 MB, and the store takes every entry Rubric writes.
    $this->get('/docs/widgets/reference')->assertOk()->assertSee('The last line.');
    $this->get('/docs/widgets/reference.md')->assertOk()->assertSee('The last line.');
    expect(searchDocs('widgets', null, 'last line'))->not->toBeEmpty();

    expect($store->largest)->toBeLessThan(1024 * 1024);

    // A later request finds every file in the cache, so the disk isn't read.
    Storage::disk('local')->deleteDirectory('rubric');
    app()->forgetScopedInstances();

    expect(app(BundleStore::class)->files('widgets', '2.x')?->get('reference.md'))->toBe($large);
});

it('caches text and images in entries a store that keeps text accepts', function () {
    docsSite($this);
    textOnlyStore();

    // Larger than a chunk, so the file, the page, its Markdown and the search
    // index are split, and some boundaries fall inside a character.
    $large = "# Reference\n\n".str_repeat("Åsa såg ån — tryck ⌘K.\n\n", 30_000).'Sista raden.';
    $image = random_bytes(300_000);
    $folder = docsFolder(['index.md' => '# Widgets', 'reference.md' => $large, 'images/diagram.png' => $image, 'images/empty.png' => '']);

    webhook($this, 'bundle', bundleOf($folder, 'widgets', '2.x')->encode())->assertOk();

    $this->get('/docs/widgets/reference')->assertOk()->assertSee('Sista raden.');
    $this->get('/docs/widgets/reference.md')->assertOk()->assertSee('Sista raden.');
    expect(searchDocs('widgets', null, 'sista raden'))->not->toBeEmpty();

    // A later request reads every file whole from the cache, not the disk.
    Storage::disk('local')->deleteDirectory('rubric');
    app()->forgetScopedInstances();
    $files = app(BundleStore::class)->files('widgets', '2.x');

    expect($files?->get('reference.md'))->toBe($large)
        ->and($files?->get('images/diagram.png'))->toBe($image)
        ->and($files?->get('images/empty.png'))->toBe('');
});

it('reads no file of a delivered version for a page it has cached', function () {
    docsSite($this);
    $store = memcachedLikeStore();
    [$folder] = largeDocs();

    webhook($this, 'bundle', bundleOf($folder, 'widgets', '2.x')->encode())->assertOk();
    $this->get('/docs/widgets')->assertOk();

    // Without the files, in the cache or on the disk, the page is still served.
    Storage::disk('local')->deleteDirectory('rubric');
    app()->forgetScopedInstances();

    foreach ($store->keys() as $key) {
        if (str_starts_with($key, BundleStore::bundleKey('widgets', '2.x'))) {
            $store->forget($key);
        }
    }

    $this->get('/docs/widgets')->assertOk()->assertSee('Start with the reference.');
});

it('reads a bundle from the disk again when the cache lost part of a file', function () {
    docsSite($this);
    $store = memcachedLikeStore();
    [$folder, $large] = largeDocs();
    $bundle = bundleOf($folder, 'widgets', '2.x');

    webhook($this, 'bundle', $bundle->encode())->assertOk();
    app(BundleStore::class)->bundle('widgets', '2.x');
    app()->forgetScopedInstances();

    $evicted = BundleStore::chunkKey('widgets', '2.x', $bundle->revision, 'reference.md', 3);
    expect($store->forget($evicted))->toBeTrue();

    expect(app(BundleStore::class)->files('widgets', '2.x')?->get('reference.md'))->toBe($large)
        ->and($store->get($evicted))->toBeString();
});

it('forgets the cached files of a revision when a new one arrives', function () {
    docsSite($this);
    $store = memcachedLikeStore();
    [$folder] = largeDocs();
    $first = bundleOf($folder, 'widgets', '2.x');

    webhook($this, 'bundle', $first->encode())->assertOk();
    $this->get('/docs/widgets/reference')->assertOk();

    $cached = fn (string $revision): array => array_values(array_filter($store->keys(), fn (string $key): bool => str_contains($key, ':'.$revision.':')));
    expect($cached($first->revision))->not->toBeEmpty();

    $second = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x');
    webhook($this, 'bundle', $second->encode())->assertOk();
    $this->get('/docs/widgets')->assertOk()->assertSee('Start with');

    expect($cached($first->revision))->toBe([])
        ->and($cached($second->revision))->not->toBeEmpty();
});

it('refuses unsigned, expired and misdirected requests', function () {
    docsSite($this);
    config(['rubric.projects.handbook' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')]]]);

    $body = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode();

    webhook($this, 'bundle', $body, '')->assertUnauthorized();
    webhook($this, 'bundle', $body, Signature::sign($body, 'wrong'))->assertUnauthorized();
    webhook($this, 'bundle', $body, Signature::sign($body, 'secret', time() - 3_600))->assertUnauthorized();
    webhook($this, 'bundle', 'not a bundle')->assertUnprocessable()->assertJson(['message' => 'The payload is not a Rubric bundle of format 1.']);
    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'unknown', '2.x')->encode())->assertUnprocessable()->assertJson(['message' => 'Rubric has no project [unknown].']);
    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'handbook', '2.x')->encode())->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, "doesn't take bundles"));
    webhook($this, 'dance', '{}')->assertUnprocessable();

    Storage::disk('local')->assertMissing('rubric/widgets/versions.json');
});

it('refuses a bundle that keeps its versions as folders', function () {
    docsSite($this);

    $folders = docsFolder([
        'docs.yaml' => "versions: folders\n",
        '1.x/index.md' => '# Widgets 1.x',
        '2.x/index.md' => '# Widgets 2.x',
    ]);

    webhook($this, 'bundle', bundleOf($folders, 'widgets', '2.x')->encode())
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'declares its versions as folders in [docs.yaml]'));

    Storage::disk('local')->assertMissing('rubric/widgets/versions.json');
    $this->get('/docs/widgets')->assertNotFound();
});

it('takes each signed request only once', function () {
    docsSite($this);

    $old = bundleOf(TestCase::fixture('widgets/1.3.x'), 'widgets', '2.x')->encode();
    $new = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode();
    $signedAt = time();
    $captured = Signature::sign($old, 'secret', $signedAt);

    webhook($this, 'bundle', $old, $captured)->assertOk();
    webhook($this, 'bundle', $new)->assertOk();

    // Sent again while fresh, a captured upload can't roll the version back.
    webhook($this, 'bundle', $old, $captured)->assertConflict();
    $this->get('/docs/widgets')->assertOk()->assertSee('Widgets 2.x');

    // A request signed anew goes through.
    webhook($this, 'bundle', $old, Signature::sign($old, 'secret', $signedAt - 1))->assertOk();
});

it('takes Rubric events only with a Rubric signature, so none can be replayed', function () {
    Bus::fake();
    docsSite($this);
    config(['rubric.projects.gizmos' => [
        'source' => ['driver' => 'git', 'url' => 'https://github.com/acme/gizmos.git'],
        'versions' => ['2.x' => ['ref' => 'main']],
    ]]);

    // GitHub's signature has no timestamp and is never deduplicated, so a
    // request signed that way could be captured and sent again for ever.
    $github = fn (string $event, string $body): TestResponse => $this->call('POST', '/rubric/webhook', server: [
        'HTTP_X_GITHUB_EVENT' => $event,
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'secret'),
        'HTTP_ACCEPT' => 'application/json',
    ], content: $body);

    $bundle = bundleOf(TestCase::fixture('widgets/1.3.x'), 'widgets', '2.x')->encode();

    $github('bundle', $bundle)->assertStatus(202)->assertJson(['message' => 'Rubric ignores this event.']);
    $github('clear', (string) json_encode(['project' => 'widgets']))->assertStatus(202)->assertJson(['message' => 'Rubric ignores this event.']);
    $github('pull', (string) json_encode(['project' => 'gizmos']))->assertStatus(202)->assertJson(['message' => 'Rubric ignores this event.']);

    expect(Cache::get(BundleStore::versionsKey('widgets')))->toBeNull();
    Bus::assertNothingDispatched();

    // GitHub's events, in turn, need GitHub's signature.
    $push = (string) json_encode(['ref' => 'refs/heads/main', 'repository' => ['clone_url' => 'https://github.com/acme/gizmos.git']]);

    webhook($this, 'push', $push)->assertUnprocessable();
    webhook($this, 'ping', '{}')->assertUnprocessable();
    Bus::assertNothingDispatched();
});

it('keeps everything a delivery caches in the configured store', function () {
    docsSite($this);
    config(['cache.stores.docs' => ['driver' => 'array'], 'rubric.cache.store' => 'docs']);

    $body = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode();
    $signature = Signature::sign($body, 'secret');

    // The project lock is taken in the configured store, so one held there
    // keeps the delivery waiting, while one in the default store doesn't.
    Sleep::fake(syncWithCarbon: true);
    $lock = Cache::store('docs')->lock(BundleStore::lockKey('widgets'), BundleStore::LOCK_SECONDS);
    $lock->get();
    webhook($this, 'bundle', $body, $signature)->assertServiceUnavailable();
    $lock->release();

    webhook($this, 'bundle', $body, $signature)->assertOk();
    webhook($this, 'bundle', $body, $signature)->assertConflict();
    $this->get('/docs/widgets')->assertOk()->assertSee('Widgets 2.x');

    expect(Cache::store('docs')->get(BundleStore::versionsKey('widgets')))->toHaveKey('2.x')
        ->and(Cache::store('docs')->get(Onelegdev\Rubric\Rubric::PAGE_GENERATION_KEY))->toBeString()
        ->and(Cache::get(BundleStore::versionsKey('widgets')))->toBeNull()
        ->and(Cache::get(Onelegdev\Rubric\Rubric::PAGE_GENERATION_KEY))->toBeNull()
        ->and(Cache::get('rubric:webhook:'.hash('sha256', $signature)))->toBeNull()
        ->and(Cache::store('docs')->get('rubric:webhook:'.hash('sha256', $signature)))->toBeTrue();
});

it('takes a signed request again after it failed on the server', function () {
    docsSite($this);
    config(['rubric.projects.gizmos' => [
        'source' => ['driver' => 'git', 'url' => 'git@github.com:acme/gizmos.git'],
        'versions' => ['2.x' => ['ref' => 'main']],
    ]]);

    $body = (string) json_encode(['project' => 'gizmos']);
    $signature = Signature::sign($body, 'secret');

    $bus = Mockery::mock(Dispatcher::class);
    $bus->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('The queue is down.'));
    $bus->shouldReceive('dispatch')->once()->andReturnNull();
    $this->app->instance(Dispatcher::class, $bus);

    webhook($this, 'pull', $body, $signature)->assertServerError();
    webhook($this, 'pull', $body, $signature)->assertStatus(202);
    webhook($this, 'pull', $body, $signature)->assertConflict();
});

it('asks a delivery to come back while another holds the project lock', function () {
    docsSite($this);
    Sleep::fake(syncWithCarbon: true);

    $body = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode();
    $signature = Signature::sign($body, 'secret');
    $lock = Cache::lock(BundleStore::lockKey('widgets'), BundleStore::LOCK_SECONDS);
    $lock->get();

    webhook($this, 'bundle', $body, $signature)
        ->assertServiceUnavailable()
        ->assertHeader('Retry-After', (string) BundleStore::WAIT_SECONDS)
        ->assertJsonPath('message', 'Another delivery to this project is still being stored. Try again shortly.');

    expect(app(BundleStore::class)->versions('widgets'))->toBe([]);

    // Once the other delivery is done, the same signed request is taken.
    $lock->release();

    webhook($this, 'bundle', $body, $signature)->assertOk();
});

it('slows down a sender whose requests it refuses, but never one that signs them', function () {
    docsSite($this);

    $body = (string) json_encode(['project' => 'widgets']);

    // Signed requests don't count, however many there are.
    foreach (range(1, 12) as $i) {
        webhook($this, 'clear', (string) json_encode(['project' => 'widgets', 'version' => "1.{$i}.x"]))->assertOk();
    }

    foreach (range(1, 10) as $i) {
        webhook($this, 'clear', $body, Signature::sign($body, 'wrong'))->assertUnauthorized();
    }

    webhook($this, 'clear', $body, Signature::sign($body, 'wrong'))
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');

    // Another sender is unaffected.
    webhook($this, 'clear', $body, Signature::sign($body, 'wrong'), ['REMOTE_ADDR' => '10.0.0.2'])->assertUnauthorized();

    $this->travel(61)->seconds();

    webhook($this, 'clear', $body)->assertOk();
});

it('counts oversized bodies as refused requests', function () {
    docsSite($this);
    config(['rubric.storage.max_bundle_size' => 10]);
    RateLimiter::for(RateLimits::WEBHOOK, fn (Request $request): Limit => Limit::perMinute(1)->by((string) $request->ip()));

    webhook($this, 'clear', str_repeat('x', 11))->assertStatus(413);
    webhook($this, 'clear', '{}')->assertTooManyRequests();
});

it('refuses bundles larger than the size limit', function () {
    docsSite($this);

    $body = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode();
    config(['rubric.storage.max_bundle_size' => strlen((string) gzdecode($body)) - 1]);

    // Unpacked past the limit.
    webhook($this, 'bundle', $body)->assertStatus(413)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'rubric.storage.max_bundle_size'));

    // A gzip bomb, signed with the secret.
    $bomb = (string) gzencode(str_repeat(' ', 8 * 1024 * 1024), 9);
    webhook($this, 'bundle', $bomb)->assertStatus(413);

    // A body larger than the limit is refused before its signature is checked.
    config(['rubric.storage.max_bundle_size' => 1024]);
    webhook($this, 'bundle', str_repeat('x', 2048), 'unsigned')->assertStatus(413);
    webhook($this, 'bundle', 'x', 'unsigned', ['CONTENT_LENGTH' => '4096'])->assertStatus(413);

    Storage::disk('local')->assertMissing('rubric/widgets/versions.json');
});

it('never reads a bundle from the disk that is larger than the size limit', function () {
    docsSite($this);

    // As rubric:publish --disk writes it, past the webhook.
    $store = app(BundleStore::class);
    $store->put(bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x'));
    config(['rubric.storage.max_bundle_size' => 1024]);
    app()->forgetScopedInstances();

    app(BundleStore::class)->bundle('widgets', '2.x');
})->throws(BundleTooLargeException::class);

it('has no webhook without a secret', function () {
    Storage::fake('local');
    config(['rubric.webhook.secret' => null]);
    $this->withProjects(['widgets' => ['source' => ['driver' => 'disk']]]);

    webhook($this, 'bundle', 'x')->assertNotFound();
});

it('lets a project with its own secret be reached only with that secret', function () {
    docsSite($this, widgets: ['source' => ['driver' => 'disk', 'secret' => 'widgets-secret']]);

    $widgets = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode();
    $gadgets = bundleOf(TestCase::fixture('handbook'), 'gadgets', '1.x')->encode();

    // The global secret still signs for projects without one of their own.
    webhook($this, 'bundle', $widgets)->assertForbidden()
        ->assertJson(['message' => 'The request is not signed with the webhook secret of Rubric project [widgets].']);
    webhook($this, 'bundle', $gadgets)->assertOk();

    // A project's secret signs for that project and no other.
    webhook($this, 'bundle', $widgets, Signature::sign($widgets, 'widgets-secret'))->assertOk();
    webhook($this, 'bundle', $gadgets, Signature::sign($gadgets, 'widgets-secret'))->assertForbidden();
    webhook($this, 'clear', $clear = (string) json_encode(['project' => 'gadgets']), Signature::sign($clear, 'widgets-secret'))->assertForbidden();

    Storage::disk('local')->assertExists('rubric/widgets/versions.json');
});

it('has a webhook when only a project has a secret', function () {
    Storage::fake('local');
    config(['rubric.webhook.secret' => null]);
    $this->withProjects(['widgets' => ['source' => ['driver' => 'disk', 'secret' => 'widgets-secret']]]);

    $body = bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode();

    webhook($this, 'bundle', $body)->assertUnauthorized();
    webhook($this, 'bundle', $body, Signature::sign($body, 'widgets-secret'))->assertOk();
});

it('queues pulls on a GitHub push only for projects the secret signs for', function () {
    Bus::fake();
    docsSite($this);
    config(['rubric.projects.gizmos' => [
        'source' => ['driver' => 'git', 'url' => 'https://github.com/acme/gizmos.git', 'secret' => 'gizmos-secret'],
        'versions' => ['2.x' => ['ref' => 'main']],
    ]]);

    $push = fn (string $secret): TestResponse => $this->call('POST', '/rubric/webhook', server: [
        'HTTP_X_GITHUB_EVENT' => 'push',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body = (string) json_encode(['ref' => 'refs/heads/main', 'repository' => ['clone_url' => 'https://github.com/acme/gizmos.git']]), $secret),
        'CONTENT_TYPE' => 'application/json',
    ], content: $body);

    $push('secret')->assertStatus(202)->assertJson(['projects' => []]);
    $push('gizmos-secret')->assertStatus(202)->assertJson(['projects' => ['gizmos']]);

    Bus::assertDispatchedTimes(PullDocs::class, 1);
});

it('queues pulls when asked and when GitHub reports a push', function () {
    Bus::fake();
    docsSite($this);
    config(['rubric.projects.gizmos' => [
        'source' => ['driver' => 'git', 'url' => 'git@github.com:acme/gizmos.git'],
        'versions' => ['2.x' => ['ref' => 'main'], '1.x' => ['ref' => '1.x']],
    ]]);

    webhook($this, 'pull', (string) json_encode(['project' => 'gizmos']))->assertStatus(202);
    Bus::assertDispatched(PullDocs::class, fn (PullDocs $job): bool => $job->project === 'gizmos' && $job->ref === null);

    webhook($this, 'pull', (string) json_encode(['project' => 'widgets']))->assertUnprocessable();

    $push = fn (string $ref, string $url): TestResponse => $this->call('POST', '/rubric/webhook', server: [
        'HTTP_X_GITHUB_EVENT' => 'push',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body = (string) json_encode(['ref' => $ref, 'repository' => ['clone_url' => $url]]), 'secret'),
        'CONTENT_TYPE' => 'application/json',
    ], content: $body);

    $push('refs/heads/1.x', 'https://github.com/acme/gizmos.git')->assertStatus(202)->assertJson(['projects' => ['gizmos']]);
    Bus::assertDispatched(PullDocs::class, fn (PullDocs $job): bool => $job->ref === '1.x');

    $push('refs/heads/feature', 'https://github.com/acme/gizmos.git')->assertStatus(202)->assertJson(['projects' => []]);
    $push('refs/heads/main', 'https://github.com/acme/other.git')->assertStatus(202)->assertJson(['projects' => []]);

    Bus::assertDispatchedTimes(PullDocs::class, 2);

    $this->call('POST', '/rubric/webhook', server: [
        'HTTP_X_GITHUB_EVENT' => 'ping',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', '{}', 'secret'),
    ], content: '{}')->assertOk();
});

it('reports a project whose refs are misconfigured on a GitHub push and still queues the others', function () {
    Bus::fake();
    Exceptions::fake();
    docsSite($this);
    config(['rubric.projects.gizmos' => [
        'source' => ['driver' => 'git', 'url' => 'https://github.com/acme/gizmos.git'],
        'versions' => ['2.x' => ['ref' => 'main']],
    ], 'rubric.projects.gadgets' => [
        'source' => ['driver' => 'git', 'url' => 'https://github.com/acme/gizmos.git', 'path' => 'gadgets'],
        'versions' => ['2.x' => ['ref' => '--upload-pack=x']],
    ]]);

    $this->call('POST', '/rubric/webhook', server: [
        'HTTP_X_GITHUB_EVENT' => 'push',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body = (string) json_encode(['ref' => 'refs/heads/main', 'repository' => ['clone_url' => 'https://github.com/acme/gizmos.git']]), 'secret'),
        'CONTENT_TYPE' => 'application/json',
    ], content: $body)->assertStatus(202)->assertJson(['projects' => ['gizmos']]);

    Bus::assertDispatchedTimes(PullDocs::class, 1);
    Exceptions::assertReported(fn (InvalidArgumentException $e): bool => str_contains($e->getMessage(), '[gadgets]'));
});

it('runs the examples of the installed version and shows snapshots for the others', function () {
    // Livewire 4 is installed, so delivered 4.x docs run their examples here.
    docsSite($this, widgets: ['trusted' => true, 'package' => 'livewire/livewire']);

    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '4.x')->encode())->assertOk();
    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/1.3.x'), 'widgets', '3.x')->encode())->assertOk();

    $this->get('/docs/widgets/components/button')
        ->assertOk()
        ->assertSee('wire:click="increment"', false)
        ->assertSee('Clicked 0 times')
        ->assertDontSee('data-rubric-static', false);

    $this->get('/docs/widgets/3.x/components/button')
        ->assertOk()
        ->assertSee('data-rubric-static', false)
        ->assertDontSee('wire:click="increment"', false);
});

/*
 * Octane and the queue worker keep one app for many requests and forget its
 * scoped instances between them.
 */
it('runs the examples of each new revision in a process that ran an earlier one', function () {
    docsSite($this, widgets: ['trusted' => true, 'package' => 'livewire/livewire']);

    $folders = [];

    foreach (['one', 'two', 'three'] as $revision) {
        $folders[] = $folder = docsFolder([
            'index.md' => "# Widgets\n\n<x-rubric::example file=\"hello\" />\n",
            // The output differs from the source, which the page shows too.
            'examples/hello.blade.php' => "<p>Hello from revision {{ strtoupper('{$revision}') }}</p>\n",
        ]);

        // Livewire 4 is installed, so delivered 4.x docs run their examples here.
        webhook($this, 'bundle', bundleOf($folder, 'widgets', '4.x')->encode())->assertOk();
        $this->app->forgetScopedInstances();

        $this->get('/docs/widgets')
            ->assertOk()
            ->assertSee('Hello from revision '.strtoupper($revision));

        $this->app->forgetScopedInstances();
    }

    // The examples' view namespace points at the current revision only.
    expect(app('view')->getFinder()->getHints()['rubric-widgets-4-x'])->toHaveCount(1);
});

it('shows the examples of untrusted delivered docs as source', function () {
    docsSite($this, widgets: ['package' => 'livewire/livewire']);

    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '4.x')->encode())->assertOk();

    $this->get('/docs/widgets/components/button')
        ->assertOk()
        ->assertDontSee('Clicked 0 times')
        ->assertDontSee('data-rubric-static', false);
});

it('publishes a version with fresh snapshots that the docs site serves', function () {
    config(['rubric.webhook.secret' => 'secret']);
    $this->withProjects(['widgets' => ['title' => 'Widgets', 'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')]]]);

    Http::fake(['docs.test/*' => Http::response(['message' => 'Stored.'])]);

    $this->artisan('rubric:publish', ['project' => 'widgets', '--label' => '2.x', '--url' => 'https://docs.test/rubric/webhook'])
        ->expectsOutputToContain('Captured 3 snapshots.')
        ->expectsOutputToContain('Published Widgets 2.x')
        ->assertSuccessful();

    $sent = null;

    Http::assertSent(function (ClientRequest $request) use (&$sent): bool {
        $sent = $request->body();

        return $request->url() === 'https://docs.test/rubric/webhook'
            && $request->header('X-Rubric-Event') === ['bundle']
            && Signature::verify($request->header(Signature::HEADER)[0], $request->body(), 'secret');
    });

    $bundle = Bundle::decode((string) $sent);

    expect($bundle->version)->toBe('2.x')
        ->and($bundle->files)->toHaveKeys(['index.md', 'examples/counter.blade.php', '.snapshots/counter.html'])
        ->and($bundle->files['.snapshots/counter.html'])->toContain('Clicked 0 times')->not->toContain('wire:');

    // The docs site has no package installed for widgets, so it shows the snapshots.
    docsSite($this, widgets: ['trusted' => true]);
    webhook($this, 'bundle', (string) $sent)->assertOk();

    $this->get('/docs/widgets/components/button')
        ->assertOk()
        ->assertSee('data-rubric-static', false)
        ->assertSee('Clicked 0 times');
});

it('writes a bundle straight into a bucket and asks the docs site to clear its cache', function () {
    Storage::fake('s3');
    config(['rubric.webhook.secret' => 'secret']);
    $this->withProjects(['widgets' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')]]]);

    Http::fake(['docs.test/*' => Http::response(['message' => 'Cleared.'])]);

    $this->artisan('rubric:publish', ['project' => 'widgets', '--label' => '2.x', '--disk' => 's3', '--url' => 'https://docs.test/rubric/webhook'])
        ->expectsOutputToContain('to the [s3] disk')
        ->assertSuccessful();

    Storage::disk('s3')->assertExists('rubric/widgets/versions.json');

    Http::assertSent(fn (ClientRequest $request): bool => $request->header('X-Rubric-Event') === ['clear']
        && $request->data() === ['project' => 'widgets', 'version' => '2.x']);
});

it('tries a delivery again, signed anew, when the docs site or the network fails', function () {
    Sleep::fake(syncWithCarbon: true);
    config(['rubric.webhook.secret' => 'secret']);
    $this->withProjects(['widgets' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')]]]);

    Http::fakeSequence('docs.test/*')
        ->pushStatus(503)
        ->pushStatus(429)
        ->push(['message' => 'Stored.']);

    $this->artisan('rubric:publish', ['project' => 'widgets', '--label' => '2.x', '--url' => 'https://docs.test/rubric/webhook'])
        ->assertSuccessful();

    $signatures = Http::recorded()->map(fn (array $pair): string => $pair[0]->header(Signature::HEADER)[0]);

    expect($signatures)->toHaveCount(3)
        ->and($signatures->unique())->toHaveCount(3)
        ->and($signatures->every(fn (string $signature, int $i): bool => Signature::verify($signature, Http::recorded()[$i][0]->body(), 'secret')))->toBeTrue();
});

it('gives up on a delivery the docs site refuses', function () {
    Sleep::fake();
    config(['rubric.webhook.secret' => 'secret']);
    $this->withProjects(['widgets' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')]]]);

    Http::fake(['docs.test/*' => Http::response(['message' => 'Rubric has no project [widgets].'], 422)]);

    $this->artisan('rubric:publish', ['project' => 'widgets', '--label' => '2.x', '--url' => 'https://docs.test/rubric/webhook'])
        ->expectsOutputToContain('The docs site answered 422: Rubric has no project [widgets].')
        ->assertFailed();

    Http::assertSentCount(1);
});

it('names the limits to raise when the web server or PHP refuses a large bundle', function (string|array $answer) {
    Sleep::fake();
    config(['rubric.webhook.secret' => 'secret']);
    $this->withProjects(['widgets' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')]]]);

    Http::fake(['docs.test/*' => Http::response($answer, 413)]);

    // The error is one write, and Laravel 12 matches each write with only one
    // expected string, so the test reads the whole output.
    $this->withoutMockingConsoleOutput();

    expect($this->artisan('rubric:publish', ['project' => 'widgets', '--label' => '2.x', '--url' => 'https://docs.test/rubric/webhook']))->toBe(1)
        ->and(Artisan::output())->toContain('The docs site answered 413', 'client_max_body_size', 'post_max_size', 'upload_max_filesize', '--disk');

    Http::assertSentCount(1);
})->with([
    'nginx' => ['<html><head><title>413 Request Entity Too Large</title></head></html>'],
    'Laravel, past post_max_size' => [['message' => 'The POST data is too large.']],
]);

it('leaves out the web server\'s limits when the bundle is past Rubric\'s own', function () {
    config(['rubric.webhook.secret' => 'secret']);
    $this->withProjects(['widgets' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')]]]);

    Http::fake(['docs.test/*' => Http::response(['message' => BundleTooLargeException::of(1024)->getMessage()], 413)]);

    $this->artisan('rubric:publish', ['project' => 'widgets', '--label' => '2.x', '--url' => 'https://docs.test/rubric/webhook'])
        ->expectsOutputToContain('rubric.storage.max_bundle_size')
        ->doesntExpectOutputToContain('client_max_body_size')
        ->assertFailed();
});

it('tells the publisher what is missing', function (array $options, array $config, string $message) {
    config(['rubric.webhook.secret' => null, ...$config]);
    $this->withProjects([
        'widgets' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets/2.x')]],
        'versioned' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')], 'versions' => 'folders'],
    ]);

    $this->artisan('rubric:publish', $options)->expectsOutputToContain($message)->assertFailed();
})->with([
    'nowhere to deliver' => [['project' => 'widgets', '--label' => '2.x'], [], 'Give the docs site\'s webhook with --url'],
    'no secret' => [['project' => 'widgets', '--label' => '2.x', '--url' => 'https://docs.test/rubric/webhook'], [], 'Set RUBRIC_WEBHOOK_SECRET'],
    'a label for version folders' => [['project' => 'versioned', '--label' => '2.x', '--disk' => 'local'], [], 'which name them: leave out --label'],
    'no version number' => [['project' => 'widgets', '--label' => 'main', '--disk' => 'local'], [], 'is not a version number'],
]);

it('publishes every version folder in one bundle, with fresh snapshots for the installed version only', function () {
    config(['rubric.webhook.secret' => 'secret']);
    $this->withProjects(['widgets' => ['title' => 'Widgets', 'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')], 'versions' => 'folders']]);

    Http::fake(['docs.test/*' => Http::response(['message' => 'Stored.'])]);

    // Without a package, the latest version is the one that runs here.
    $this->artisan('rubric:publish', ['project' => 'widgets', '--url' => 'https://docs.test/rubric/webhook'])
        ->expectsOutputToContain('Captured 3 snapshots of 2.x.')
        ->expectsOutputToContain('Published Widgets 3.0.0-beta.2, 2.x, 1.3.x, 0.x')
        ->assertSuccessful();

    $sent = null;

    Http::assertSent(function (ClientRequest $request) use (&$sent): bool {
        $sent = $request->body();

        return $request->header('X-Rubric-Event') === ['bundle'];
    });

    $bundle = Bundle::decode((string) $sent);

    expect($bundle->version)->toBeNull()
        ->and(array_keys($bundle->versions))->toBe(['3.0.0-beta.2', '2.x', '1.3.x', '0.x'])
        ->and($bundle->files)->toHaveKeys(['2.x/index.md', '2.x/.snapshots/counter.html', '1.3.x/index.md'])
        ->and($bundle->files['2.x/.snapshots/counter.html'])->toContain('Clicked 0 times')
        // A version whose code isn't installed keeps the snapshots committed with it.
        ->and($bundle->files['1.3.x/.snapshots/button-variants.html'])->toBe(file_get_contents(TestCase::fixture('widgets/1.3.x/.snapshots/button-variants.html')));

    docsSite($this, widgets: ['trusted' => true]);

    webhook($this, 'bundle', (string) $sent)
        ->assertOk()
        ->assertJson(['message' => 'Stored Widgets 3.0.0-beta.2, 2.x, 1.3.x, 0.x.', 'versions' => ['3.0.0-beta.2', '2.x', '1.3.x', '0.x']]);

    $this->get('/docs/widgets/components/button')->assertOk()->assertSee('data-rubric-static', false)->assertSee('Clicked 0 times');
    $this->get('/docs/widgets/1.3.x')->assertOk();
    $this->get('/docs/widgets/3.0.0-beta.2')->assertOk();
});

it('replaces every delivered version with the folders of a new bundle', function () {
    docsSite($this);

    webhook($this, 'bundle', foldersOf('widgets', ['1.x' => ['index.md' => '# Widgets 1.x'], '2.x' => ['index.md' => '# Widgets 2.x']])->encode())->assertOk();

    $this->get('/docs/widgets/1.x')->assertOk()->assertSee('Widgets 1.x');

    $kept = Rubric::versions('widgets')->find('2.x');
    $file = app(BundleStore::class)->versions('widgets')['2.x']['file'];

    webhook($this, 'bundle', foldersOf('widgets', ['2.x' => ['index.md' => '# Widgets 2.x'], '3.x' => ['index.md' => '# Widgets 3.x']])->encode())->assertOk();
    $this->app->forgetScopedInstances();

    // The deleted folder's version is gone, and the unchanged one kept its file.
    $this->get('/docs/widgets/1.x')->assertNotFound();
    $this->get('/docs/widgets')->assertOk()->assertSee('Widgets 3.x');
    $this->get('/docs/widgets/2.x')->assertOk()->assertSee('Widgets 2.x');

    expect($kept)->not->toBeNull()
        ->and(app(BundleStore::class)->versions('widgets')['2.x']['file'])->toBe($file);

    Storage::disk('local')->assertExists($file);
    Storage::disk('local')->assertMissing('rubric/widgets/1.x');
});

it('serves the options a bundle of version folders carries, with the config overriding them', function () {
    docsSite($this, widgets: ['versions' => ['1.x' => ['status' => 'maintained']]]);

    $bundle = foldersOf(
        'widgets',
        ['1.x' => ['index.md' => '# Widgets 1.x'], '0.x' => ['index.md' => '# Widgets 0.x'], '2.x' => ['index.md' => '# Widgets 2.x']],
        ['1.x' => ['status' => 'unmaintained'], '0.x' => ['status' => 'unmaintained'], '2.x' => ['aliases' => ['current']]],
    );

    webhook($this, 'bundle', $bundle->encode())->assertOk();

    $versions = Rubric::versions('widgets');

    expect($versions->find('1.x')?->declaredStatus?->value)->toBe('maintained')
        ->and($versions->find('0.x')?->declaredStatus?->value)->toBe('unmaintained')
        ->and($versions->alias('current')?->label)->toBe('2.x');
});

it('keeps one layout for a project, whichever way its versions came first', function () {
    docsSite($this);

    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'widgets', '2.x')->encode())->assertOk();
    webhook($this, 'bundle', foldersOf('widgets', ['2.x' => ['index.md' => '# Widgets 2.x']])->encode())
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, "receives each version from its own branch, such as 2.x, so it can't take a bundle of version folders"));

    webhook($this, 'bundle', foldersOf('gadgets', ['1.x' => ['index.md' => '# Gadgets 1.x']])->encode())->assertOk();
    webhook($this, 'bundle', bundleOf(TestCase::fixture('widgets/2.x'), 'gadgets', '2.x')->encode())
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, "receives all its versions at once, as folders, so it can't take 2.x on its own"));

    expect(array_keys(app(BundleStore::class)->versions('gadgets')))->toBe(['1.x']);
});

it('writes a bundle of version folders into a bucket and asks the docs site to clear the whole project', function () {
    Storage::fake('s3');
    config(['rubric.webhook.secret' => 'secret']);
    $this->withProjects(['widgets' => ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')], 'versions' => 'folders']]);

    Http::fake(['docs.test/*' => Http::response(['message' => 'Cleared.'])]);

    $this->artisan('rubric:publish', ['project' => 'widgets', '--disk' => 's3', '--url' => 'https://docs.test/rubric/webhook'])->assertSuccessful();

    $stored = json_decode((string) Storage::disk('s3')->get('rubric/widgets/versions.json'), true);

    expect(array_keys($stored))->toBe(['0.x', '1.3.x', '2.x', '3.0.0-beta.2'])
        ->and(array_column($stored, 'folders'))->toBe([true, true, true, true]);

    Http::assertSent(fn (ClientRequest $request): bool => $request->header('X-Rubric-Event') === ['clear']
        && $request->data() === ['project' => 'widgets', 'version' => null]);
});
