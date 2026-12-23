<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Onelegdev\Rubric\Delivery\PullDocs;
use Onelegdev\Rubric\Events\CachesCleared;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Sources\Bundle;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * Runs git in a repository with a throwaway identity and no signing.
 */
function git(string $repository, string ...$arguments): string
{
    $result = Process::path($repository)->run([
        'git', '-c', 'user.name=Rubric', '-c', 'user.email=rubric@example.com', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false', ...$arguments,
    ]);

    expect($result->successful())->toBeTrue($result->errorOutput());

    return $result->output();
}

/**
 * @param  array<string, string>  $files
 */
function commit(string $repository, array $files, string $message = 'Update docs'): void
{
    foreach ($files as $path => $contents) {
        File::ensureDirectoryExists(dirname($repository.'/'.$path));
        File::put($repository.'/'.$path, $contents);
    }

    git($repository, 'add', '--all');
    git($repository, 'commit', '-m', $message);
}

beforeEach(function () {
    $this->repository = sys_get_temp_dir().'/rubric-repo-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->repository);

    git($this->repository, 'init', '-b', 'main');
    commit($this->repository, [
        'src/Gizmo.php' => '<?php',
        'docs/index.md' => "# Gizmos 2.x\n\nThe current docs.",
        'docs/01-guide/01-start.md' => '# Start',
    ]);
    git($this->repository, 'checkout', '-b', '1.x');
    commit($this->repository, ['docs/index.md' => "# Gizmos 1.x\n\nThe old docs."]);
    git($this->repository, 'checkout', 'main');

    $path = str_replace('\\', '/', $this->repository);
    $this->url = 'file://'.(str_starts_with($path, '/') ? '' : '/').$path;

    Storage::fake('local');

    $this->gizmos = fn (array $versions): static => $this->withProjects(['gizmos' => [
        'title' => 'Gizmos',
        'source' => ['driver' => 'git', 'url' => $this->url, 'path' => 'docs'],
        'versions' => $versions,
    ]]);
});

afterEach(function () {
    File::deleteDirectory($this->repository);
});

it('pulls the docs folder of each configured ref', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main'], '1.x' => ['ref' => '1.x']]);

    $this->artisan('rubric:pull')
        ->expectsOutputToContain('Gizmos 2.x')
        ->expectsOutputToContain('pulled')
        ->assertSuccessful();

    $this->get('/docs/gizmos')->assertOk()->assertSee('The current docs.');
    $this->get('/docs/gizmos/guide/start')->assertOk();
    $this->get('/docs/gizmos/1.x')->assertOk()->assertSee('The old docs.');

    $bundle = Bundle::decode((string) Storage::disk('local')->get(
        json_decode((string) Storage::disk('local')->get('rubric/gizmos/versions.json'), true)['2.x']['file'],
    ));

    expect($bundle->files)->toHaveKeys(['index.md', '01-guide/01-start.md'])
        ->not->toHaveKey('src/Gizmo.php')
        ->and($bundle->revision)->toBe(trim(git($this->repository, 'rev-parse', 'main')))
        ->and($bundle->ref)->toBe('main');
});

it('skips refs whose commit has not moved and pulls the ones that have', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main'], '1.x' => ['ref' => '1.x']]);
    $this->artisan('rubric:pull')->assertSuccessful();

    commit($this->repository, ['docs/index.md' => "# Gizmos 2.x\n\nFreshly pushed."]);

    $this->artisan('rubric:pull', ['project' => 'gizmos'])
        ->expectsOutputToContain('unchanged')
        ->assertSuccessful();

    $this->get('/docs/gizmos')->assertSee('Freshly pushed.');
    $this->get('/docs/gizmos/1.x')->assertSee('The old docs.');
});

it('tells the app when a pull changed something, and keeps every cache when it did not', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main']]);
    Event::fake([CachesCleared::class]);

    $this->artisan('rubric:pull')->assertSuccessful();
    Event::assertDispatchedTimes(CachesCleared::class, 1);
    Event::assertDispatched(CachesCleared::class, fn (CachesCleared $event): bool => $event->project->handle === 'gizmos' && $event->version === null);

    $this->get('/docs/gizmos')->assertOk();
    $generation = app(Rubric::class)->store()->get(Rubric::PAGE_GENERATION_KEY);

    // A scheduled pull that finds no new commit changes nothing.
    $this->artisan('rubric:pull')->expectsOutputToContain('unchanged')->assertSuccessful();

    Event::assertDispatchedTimes(CachesCleared::class, 1);
    expect(app(Rubric::class)->store()->get(Rubric::PAGE_GENERATION_KEY))->toBe($generation);

    // Taking a version out of the config removes it, which is a change.
    ($this->gizmos)(['1.x' => ['ref' => '1.x']]);
    $this->artisan('rubric:pull')->assertSuccessful();

    Event::assertDispatchedTimes(CachesCleared::class, 2);
});

it('pulls only the versions on one ref, as a push to it asks', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main'], '1.x' => ['ref' => '1.x']]);

    PullDocs::dispatchSync('gizmos', '1.x');

    expect(array_keys(json_decode((string) Storage::disk('local')->get('rubric/gizmos/versions.json'), true)))->toBe(['1.x']);
});

it('queues a push that arrives while a pull runs, and pulls it after', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main']]);
    $this->loadLaravelMigrations();
    config(['queue.default' => 'database']);

    // A push lands once the running pull has read its commit.
    $pushed = false;
    Process::fake(['*rev-parse*' => function (PendingProcess $process) use (&$pushed): ProcessResult {
        $result = new ProcessResult(tap(new SymfonyProcess((array) $process->command))->run());

        if (! $pushed) {
            $pushed = true;
            commit($this->repository, ['docs/index.md' => "# Gizmos 2.x\n\nPushed during the pull."]);
            PullDocs::dispatch('gizmos', 'main');
        }

        return $result;
    }]);

    PullDocs::dispatch('gizmos', 'main');
    PullDocs::dispatch('gizmos', 'main');
    expect(Queue::size())->toBe(1);

    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
    $this->get('/docs/gizmos')->assertSee('The current docs.');
    expect(Queue::size())->toBe(1);

    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
    $this->get('/docs/gizmos')->assertSee('Pushed during the pull.');
    expect(Queue::size())->toBe(0);
});

it('queues pulls on the configured connection and queue', function () {
    $this->loadLaravelMigrations();
    config(['queue.default' => 'sync', 'rubric.queue' => ['connection' => 'database', 'queue' => 'docs']]);

    PullDocs::dispatch('gizmos', 'main');

    expect(Queue::connection('database')->size('docs'))->toBe(1)
        ->and(Queue::connection('database')->size('default'))->toBe(0);
});

it('leaves the connection and queue to the app when none is configured', function () {
    $job = new PullDocs('gizmos', 'main');

    expect($job->connection)->toBeNull()->and($job->queue)->toBeNull();
});

it('waits before trying a failed pull again', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main']]);
    $this->loadLaravelMigrations();
    config(['queue.default' => 'database']);
    // The queue stores whole seconds, so a real clock crossing a second would make the job due early.
    $this->freezeTime();
    $tries = 0;
    Process::fake(['*' => function () use (&$tries) {
        $tries++;

        return Process::result(errorOutput: 'Could not resolve host', exitCode: 128);
    }]);

    PullDocs::dispatch('gizmos', 'main');
    $this->artisan('queue:work', ['--once' => true]);

    expect(Queue::size())->toBe(1);

    $this->travel(29)->seconds();
    $this->artisan('queue:work', ['--once' => true]);
    expect($tries)->toBe(1);

    $this->travel(2)->seconds();
    $this->artisan('queue:work', ['--once' => true]);
    expect($tries)->toBe(2);
});

it('lets pulls of one project take turns', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main'], '1.x' => ['ref' => '1.x']]);
    $this->loadLaravelMigrations();
    config(['queue.default' => 'database']);

    $running = Cache::lock((new WithoutOverlapping('gizmos'))->getLockKey(new PullDocs('gizmos')), 60);
    $running->get();

    PullDocs::dispatch('gizmos', '1.x');
    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

    Storage::disk('local')->assertMissing('rubric/gizmos/versions.json');
    expect(Queue::size())->toBe(1);

    $running->release();
    $this->travel(15)->seconds();
    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

    expect(array_keys(json_decode((string) Storage::disk('local')->get('rubric/gizmos/versions.json'), true)))->toBe(['1.x']);
});

it('pulls and serves versions whose labels are plain numbers', function () {
    // PHP keeps `1` and `0` as integer keys, and the stored labels, sorted,
    // as the positions of a list.
    ($this->gizmos)(['1' => ['ref' => 'main'], '0' => ['ref' => '1.x']]);

    $this->artisan('rubric:pull')->assertSuccessful();

    $this->get('/docs/gizmos')->assertOk()->assertSee('The current docs.');
    $this->get('/docs/gizmos/0')->assertOk()->assertSee('The old docs.');

    $this->artisan('rubric:pull', ['project' => 'gizmos', '--ref' => '0'])
        ->expectsOutputToContain('unchanged')
        ->assertSuccessful();
});

it('stops serving versions taken out of the config', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main'], '1.x' => ['ref' => '1.x']]);
    $this->artisan('rubric:pull')->assertSuccessful();

    ($this->gizmos)(['2.x' => ['ref' => 'main']]);
    $this->artisan('rubric:pull')->expectsOutputToContain('removed')->assertSuccessful();

    $this->get('/docs/gizmos/1.x')->assertNotFound();
    Storage::disk('local')->assertMissing('rubric/gizmos/1.x');
});

it('reports refs that do not exist and refs without docs', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'nope']]);
    $this->artisan('rubric:pull')->expectsOutputToContain('Git could not clone [nope]')->assertFailed();

    commit($this->repository, ['other/readme.md' => '# Hi']);
    git($this->repository, 'checkout', '-b', '3.x');
    git($this->repository, 'rm', '-r', '--quiet', 'docs');
    git($this->repository, 'commit', '-m', 'Remove docs');

    ($this->gizmos)(['3.x' => ['ref' => '3.x']]);
    $this->artisan('rubric:pull')->expectsOutputToContain('has no docs in [docs]')->assertFailed();
});

it('refuses a ref whose docs keep their versions as folders', function () {
    ($this->gizmos)(['2.x' => ['ref' => 'main']]);
    $this->artisan('rubric:pull')->assertSuccessful();

    commit($this->repository, ['docs/docs.yaml' => "versions: [2.x, 1.x]\n", 'docs/2.x/index.md' => '# Gizmos 2.x']);

    $this->artisan('rubric:pull')->expectsOutputToContain('declares its versions as folders in [docs.yaml]')->assertFailed();

    $this->get('/docs/gizmos')->assertOk()->assertSee('The current docs.');
    $this->get('/docs/gizmos/2.x')->assertOk()->assertSee('The current docs.');
});

it('needs versions mapped to refs', function () {
    ($this->gizmos)(['2.x' => ['ref' => '--upload-pack=touch /tmp/x']]);

    $this->artisan('rubric:pull')->expectsOutputToContain('is not a branch or tag name')->assertFailed();
});
