<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Onelegdev\Rubric\Versions\Installed;
use Onelegdev\Rubric\Versions\Version;
use Onelegdev\Rubric\Versions\VersionSet;

it('matches installed versions to version labels', function (string $label, string $installed, bool $covers) {
    expect(Version::fromLabel($label)->covers($installed))->toBe($covers);
})->with([
    'release in a branch line' => ['2.x', '2.4.1', true],
    'release in a minor line' => ['1.3.x', '1.3.7', true],
    'release outside a minor line' => ['1.3.x', '1.4.0', false],
    'branch alias' => ['1.x', '1.x-dev', true],
    'v-prefixed tag' => ['3.0.0-beta.2', 'v3.0.0-beta.2', true],
    'other pre-release' => ['3.0.0-beta.2', '3.0.0-beta.3', false],
    'unaliased branch' => ['2.x', 'dev-main', false],
]);

it('picks the most specific version that is installed', function () {
    $versions = VersionSet::declare(['2.x', '1.x', '1.3.x', '1.3.2'], [], null, new DateTimeImmutable);

    expect($versions->installed(['1.3.2'])?->label)->toBe('1.3.2')
        ->and($versions->installed(['1.3.4'])?->label)->toBe('1.3.x')
        ->and($versions->installed(['1.5.0'])?->label)->toBe('1.x')
        ->and($versions->installed(['dev-main', '2.x-dev'])?->label)->toBe('2.x')
        ->and($versions->installed(['3.0.0']))->toBeNull()
        ->and($versions->installed([]))->toBeNull();
});

it('reads the installed version of a package', function () {
    expect(Installed::versions('phiki/phiki'))->toContain(InstalledVersions::getPrettyVersion('phiki/phiki'))
        ->and(Installed::versions('acme/missing'))->toBe([]);
});

it('reads the branch alias of the root package from its composer.json', function (string $branch, array $aliases, array $expected) {
    $root = docsFolder(['composer.json' => json_encode(['name' => 'acme/app', 'extra' => ['branch-alias' => $aliases]])]);
    $real = require __DIR__.'/../../vendor/composer/installed.php';

    InstalledVersions::reload([
        'root' => ['name' => 'acme/app', 'pretty_version' => $branch, 'version' => $branch, 'reference' => null, 'type' => 'project', 'install_path' => $root, 'aliases' => [], 'dev' => true],
        'versions' => [],
    ]);

    try {
        expect(Installed::versions('acme/app'))->toBe($expected);
    } finally {
        InstalledVersions::reload($real);
    }
})->with([
    'on the aliased branch' => ['dev-main', ['dev-main' => '1.x-dev', 'dev-next' => '2.x-dev'], ['dev-main', '1.x-dev']],
    'on an unknown branch with one alias' => ['dev-abc123', ['dev-main' => '1.x-dev'], ['dev-abc123', '1.x-dev']],
    'on an unknown branch with several aliases' => ['dev-abc123', ['dev-main' => '1.x-dev', 'dev-next' => '2.x-dev'], ['dev-abc123']],
]);
