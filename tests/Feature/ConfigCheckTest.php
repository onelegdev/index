<?php

declare(strict_types=1);

use Onelegdev\Index\Index;
use Onelegdev\Index\Tests\TestCase;

/*
 * Review 7.4: a misspelled or mistyped setting fails index:check before a
 * deploy, instead of silently doing nothing (design/design.md §5).
 */

function checkedHandbook(array $config = [], array $source = []): array
{
    return ['handbook' => [
        'prefix' => 'handbook',
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook'), ...$source],
        ...$config,
    ]];
}

it('marks a project with an unknown or mistyped key as invalid', function (array $projects, string $error) {
    $this->withProjects($projects);

    expect(app(Index::class)->projects())->toBe([])
        ->and(fn () => app(Index::class)->project('handbook'))->toThrow(InvalidArgumentException::class, $error);

    $this->artisan('index:check')->expectsOutputToContain($error)->assertFailed();
    $this->artisan('index:cache')->expectsOutputToContain($error)->assertFailed();
})->with([
    'misspelled key' => [checkedHandbook(['trust' => true]), 'Unknown key [trust] in Index project [handbook]. Known keys: title, domain, prefix,'],
    'source key the driver ignores' => [checkedHandbook(source: ['secret' => 'shh']), 'Unknown key [secret] in the path source of Index project [handbook]. Known keys: driver, path.'],
    'misspelled secret' => [['handbook' => ['source' => ['driver' => 'disk', 'secrit' => 'shh']]], 'Unknown key [secrit] in the disk source of Index project [handbook].'],
    'trusted as a string' => [checkedHandbook(['trusted' => 'no']), 'The [trusted] option of Index project [handbook] must be true or false.'],
    'middleware as a string' => [checkedHandbook(['middleware' => 'auth']), "The [middleware] of Index project [handbook] must be a list of middleware names, such as ['web']."],
    'middleware with a closure' => [checkedHandbook(['middleware' => ['web', fn () => null]]), 'The [middleware] of Index project [handbook] must be a list'],
    'kit as an array' => [checkedHandbook(['kit' => ['flux']]), 'The [kit] option of Index project [handbook] must be a string.'],
    'prefix as a number' => [checkedHandbook(['prefix' => 5]), 'The [prefix] option of Index project [handbook] must be a string.'],
    'git project without a url' => [['handbook' => ['source' => ['driver' => 'git']]], 'Index project [handbook] needs the [url] of its git repository.'],
    'source as a string' => [checkedHandbook(['source' => 'docs']), 'The [source] of Index project [handbook] must be an array with a [driver].'],
    'version folders in a disk project' => [['handbook' => ['source' => ['driver' => 'disk'], 'versions' => 'folders']], 'Index project [handbook] receives one version at a time, so its [versions] must map labels to options.'],
    'a list of version folders in a git project' => [['handbook' => ['source' => ['driver' => 'git', 'url' => 'https://github.com/acme/handbook.git'], 'versions' => ['2.x', '1.x']]], 'Index project [handbook] receives one version at a time, so its [versions] must map labels to options.'],
]);

it('still reads empty strings as unset, as unset environment variables leave them', function () {
    $this->withProjects(checkedHandbook(['domain' => '', 'layout' => '', 'package' => null, 'trusted' => null]));

    expect(app(Index::class)->project('handbook'))
        ->domain->toBeNull()
        ->layout->toBeNull()
        ->trusted->toBeTrue();

    $this->artisan('index:check')->assertSuccessful();
});

it('fails index:check on a global setting that is misspelled, mistyped or names nothing', function (string $key, mixed $value, string $error) {
    $this->withProjects(checkedHandbook());
    config([$key => $value]);

    $this->artisan('index:check')->expectsOutputToContain($error)->assertFailed();
})->with([
    'unknown section' => ['index.webhooks', ['secret' => 'shh'], 'Unknown key [index.webhooks]. Known keys: projects, storage, cache, webhook, queue, search.'],
    'unknown option' => ['index.storage.disc', 's3', 'Unknown key [index.storage.disc]. Known keys: disk, path, max_bundle_size.'],
    'undefined disk' => ['index.storage.disk', 'bucket', '[index.storage.disk] names [bucket], which is not defined in [filesystems.disks].'],
    'undefined cache store' => ['index.cache.store', 'memcache', '[index.cache.store] names [memcache], which is not defined in [cache.stores].'],
    'undefined queue connection' => ['index.queue.connection', 'sqs-long', '[index.queue.connection] names [sqs-long], which is not defined in [queue.connections].'],
    'bundle size that is not a number' => ['index.storage.max_bundle_size', '32M', '[index.storage.max_bundle_size] must be a number of bytes'],
    'bundle size of zero' => ['index.storage.max_bundle_size', 0, '[index.storage.max_bundle_size] must be a number of bytes'],
    'webhook path as an array' => ['index.webhook.path', ['index'], '[index.webhook.path] must be a string.'],
    'unknown search driver' => ['index.search.driver', 'meilisearch', '[index.search.driver] must be [local] or the class of a'],
]);

it('accepts the example projects in the published config', function () {
    // Review 10.4: whoever copies an example from config/index.php gets a
    // project that passes the checks above.
    $config = file_get_contents(dirname(__DIR__, 2).'/config/index.php');
    preg_match_all("/^ *\| ('\w+' => \[$.*?^ *\| \],)$/ms", $config, $examples);
    $file = tempnam(sys_get_temp_dir(), 'index-config');
    file_put_contents($file, "<?php\n\nreturn [".preg_replace('/^ *\| ?/m', '', implode("\n", $examples[1])).'];');
    $projects = require $file;
    unlink($file);

    $this->withProjects($projects);

    expect(array_keys($projects))->toBe(['widgets', 'gadgets'])
        ->and(array_map(fn (Throwable $error): string => $error->getMessage(), app(Index::class)->invalidProjects()))->toBe([])
        ->and(array_keys(app(Index::class)->projects()))->toBe(['widgets', 'gadgets']);
});

it('accepts the default settings and values read from the environment', function () {
    $this->withProjects(checkedHandbook());
    config([
        'index.storage.max_bundle_size' => '1048576',
        'index.cache.store' => 'array',
        'index.queue.connection' => 'sync',
        'index.webhook.secret' => null,
    ]);

    $this->artisan('index:check')->assertSuccessful();
});

it('checks the global settings when checking one project', function () {
    $this->withProjects(checkedHandbook());
    config(['index.storage.disk' => 'bucket']);

    $this->artisan('index:check', ['project' => 'handbook'])
        ->expectsOutputToContain('[index.storage.disk] names [bucket]')
        ->assertFailed();
});

it('fails index:check on a layout that does not exist', function () {
    $this->withProjects(checkedHandbook(['layout' => 'layouts.docs']));

    $this->artisan('index:check')
        ->expectsOutputToContain('[handbook] The layout [layouts.docs] does not exist.')
        ->assertFailed();
});

function checkedWidgets(string $package): array
{
    return ['widgets' => [
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => 'folders',
        'package' => $package,
    ]];
}

it('warns when no version runs the installed package live', function (string $package, string $warning) {
    $this->withProjects(checkedWidgets($package));

    $this->artisan('index:check')->expectsOutputToContain($warning);
})->with([
    'not installed' => ['acme/widgets', '[widgets] The package [acme/widgets] is not installed, so no version runs its examples live.'],
    'no matching version' => ['composer/semver', '[widgets] No version matches the installed version of [composer/semver] ('],
]);

it('does not warn when a version runs the installed package live', function () {
    $this->withProjects(checkedWidgets('phiki/phiki'));

    $this->artisan('index:check')->doesntExpectOutputToContain('runs its examples live');
});
