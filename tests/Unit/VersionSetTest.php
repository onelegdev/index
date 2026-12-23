<?php

declare(strict_types=1);

use Onelegdev\Rubric\Versions\Version;
use Onelegdev\Rubric\Versions\VersionSet;
use Onelegdev\Rubric\Versions\VersionStatus;

/**
 * @return array<string, string>
 */
function statuses(VersionSet $versions): array
{
    $statuses = [];

    foreach ($versions as $version) {
        $statuses[$version->label] = $versions->status($version)->value;
    }

    return $statuses;
}

function declareVersions(mixed $declaration, ?string $default = null, string $today = '2026-12-16', array $folders = []): VersionSet
{
    return VersionSet::declare($declaration, $folders, $default, new DateTimeImmutable($today));
}

it('orders the fixture versions newest first and gives each a role', function () {
    $versions = declareVersions([
        '0.x' => ['status' => 'unmaintained'],
        '2.x' => [],
        '3.0.0-beta.2' => [],
        '1.3.x' => ['status' => 'maintained'],
    ]);

    expect(statuses($versions))->toBe([
        '3.0.0-beta.2' => 'next',
        '2.x' => 'latest',
        '1.3.x' => 'maintained',
        '0.x' => 'unmaintained',
    ])
        ->and($versions->latest()?->label)->toBe('2.x')
        ->and($versions->next()?->label)->toBe('3.0.0-beta.2')
        ->and($versions)->toHaveCount(4);
});

it('derives a sort key and stability from each label', function (string $label, string $sortKey, string $stability, bool $branch) {
    $version = Version::fromLabel($label);

    expect($version->sortKey)->toBe($sortKey)
        ->and($version->stability)->toBe($stability)
        ->and($version->isBranch())->toBe($branch)
        ->and($version->isPreRelease())->toBe($stability !== 'stable');
})->with([
    ['3.0.0-beta.2', '3.0.0.0-beta2', 'beta', false],
    ['3.0.0-alpha.1', '3.0.0.0-alpha1', 'alpha', false],
    // Branch lines go through normalizeBranch(), because normalize() rejects them,
    // and count as stable although their key ends in -dev.
    ['2.x', '2.9999999.9999999.9999999-dev', 'stable', true],
    ['2.X', '2.9999999.9999999.9999999-dev', 'stable', true],
    ['2.*', '2.9999999.9999999.9999999-dev', 'stable', true],
    ['1.3.x', '1.3.9999999.9999999-dev', 'stable', true],
    ['0.x', '0.9999999.9999999.9999999-dev', 'stable', true],
    ['2', '2.0.0.0', 'stable', false],
]);

it('lists other pre-releases above latest as pre-releases', function () {
    expect(statuses(declareVersions(['3.0.0-alpha.1', '3.0.0-beta.2', '2.x'])))->toBe([
        '3.0.0-beta.2' => 'next',
        '3.0.0-alpha.1' => 'pre-release',
        '2.x' => 'latest',
    ]);
});

it('serves the version the project names as default', function () {
    $versions = declareVersions(['3.x', '2.x', '1.x'], default: '2.x');

    expect(statuses($versions))->toBe(['3.x' => 'next', '2.x' => 'latest', '1.x' => 'maintained'])
        ->and($versions->alias('next')?->label)->toBe('3.x');
});

it('serves the newest pre-release when there is no stable version', function () {
    expect(statuses(declareVersions(['1.0.0-beta.1', '1.0.0-alpha.3'])))->toBe([
        '1.0.0-beta.1' => 'latest',
        '1.0.0-alpha.3' => 'unmaintained',
    ]);
});

it('has no next alias when latest is the newest version', function () {
    $versions = declareVersions(['2.x', '1.x']);

    expect($versions->next())->toBeNull()
        ->and($versions->alias('latest')?->label)->toBe('2.x');
});

it('stops maintaining a version after its security_until date', function (string $today, string $status) {
    $versions = declareVersions(['2.x' => [], '1.x' => ['security_until' => '2026-06-30']], today: $today);

    expect($versions->status('1.x')->value)->toBe($status);
})->with([
    ['2026-06-29', 'maintained'],
    ['2026-07-01', 'unmaintained'],
]);

it('reads security_until as YAML writes an unquoted date', function () {
    $version = Version::fromLabel('1.x', ['security_until' => mktime(0, 0, 0, 6, 30, 2026)]);

    expect($version->securityUntil?->format('Y-m-d'))->toBe('2026-06-30');
});

it('resolves custom aliases', function () {
    $versions = declareVersions(['3.0.0-beta.2' => ['aliases' => ['beta']], '2.x' => ['aliases' => 'stable']]);

    expect($versions->alias('beta')?->label)->toBe('3.0.0-beta.2')
        ->and($versions->alias('stable')?->label)->toBe('2.x')
        ->and($versions->alias('missing'))->toBeNull();
});

it('rejects an alias that is already taken', function () {
    declareVersions(['3.x' => ['aliases' => ['next']], '2.x' => [], '1.x' => ['aliases' => ['next']]]);
})->throws(InvalidArgumentException::class, 'The alias [next] of version [1.x] in [config] is already a version or another alias.');

it('declares versions as folders, a list or a map', function (mixed $declaration) {
    expect(array_map(fn (Version $version): string => $version->label, declareVersions($declaration, folders: ['1.x', '2.x'])->all()))
        ->toBe(['2.x', '1.x']);
})->with([
    'folders' => ['folders'],
    'list' => [['1.x', '2.x']],
    'map' => [['1.x' => [], '2.x' => null]],
]);

it('declares versions whose labels are plain numbers', function (mixed $declaration) {
    // PHP keeps `2` as an integer key, in a map and in folders turned into one.
    $versions = declareVersions($declaration, folders: ['1', '2']);

    expect(array_map(fn (Version $version): string => $version->label, $versions->all()))->toBe(['2', '1'])
        ->and($versions->latest()?->label)->toBe('2');
})->with([
    'folders' => ['folders'],
    'list' => [['1', '2']],
    'map' => [['2' => [], '1' => null]],
]);

it('rejects a list of options that names no version', function () {
    declareVersions([['status' => 'maintained']]);
})->throws(InvalidArgumentException::class, "The [versions] key in [config] must be null, 'folders', a list of folders or a map of versions to options.");

it('is unversioned without a declaration', function () {
    expect(declareVersions(null)->isVersioned())->toBeFalse()
        ->and(declareVersions(null)->latest())->toBeNull();
});

it('reads each version from a folder named after its label unless given a path', function () {
    expect(Version::fromLabel('2.x')->path)->toBe('2.x')
        ->and(Version::fromLabel('2.x', ['path' => '/v2/'])->path)->toBe('v2');
});

it('rejects labels that are not version numbers', function () {
    Version::fromLabel('main');
})->throws(InvalidArgumentException::class, 'Version [main] in [config] is not a version number such as 2.x, 1.3.x or 3.0.0-beta.2.');

it('rejects unknown options and statuses', function (array $options, string $message) {
    expect(fn () => Version::fromLabel('1.x', $options, 'docs.yaml'))->toThrow(InvalidArgumentException::class, $message);
})->with([
    [['statuss' => 'maintained'], 'Unknown option [statuss] for version [1.x] in [docs.yaml].'],
    [['status' => 'latest'], 'The [status] of version [1.x] in [docs.yaml] must be one of: maintained, unmaintained.'],
    [['security_until' => 'someday'], 'The [security_until] of version [1.x] in [docs.yaml] must be a date such as 2027-06-30.'],
    [['aliases' => ['a/b']], 'The [aliases] of version [1.x] in [docs.yaml] must be a list of URL segments.'],
]);

it('rejects a default that is not one of the versions', function () {
    declareVersions(['2.x', '1.x'], default: '3.x');
})->throws(InvalidArgumentException::class, 'The default version [3.x] in [config] is not one of its versions: 2.x, 1.x.');

it('rejects a malformed declaration', function () {
    declareVersions('all');
})->throws(InvalidArgumentException::class, "The [versions] key in [config] must be null, 'folders', a list of folders or a map of versions to options.");

it('marks only unmaintained versions as not indexable', function () {
    expect(VersionStatus::Unmaintained->isIndexable())->toBeFalse()
        ->and(VersionStatus::Maintained->isIndexable())->toBeTrue()
        ->and(VersionStatus::Latest->hasBanner())->toBeFalse()
        ->and(VersionStatus::Next->hasBanner())->toBeTrue();
});
