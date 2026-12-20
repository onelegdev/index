<?php

declare(strict_types=1);

use Composer\Semver\VersionParser;

/*
 * Pins the composer/semver behaviour that version ordering (PLAN.md §8)
 * builds on, against the labels in the widgets fixture.
 */

/**
 * @return list<string>
 */
function widgetsVersions(): array
{
    $folders = glob(__DIR__.'/../Fixtures/projects/widgets/*', GLOB_ONLYDIR) ?: [];

    return array_map(basename(...), $folders);
}

it('ships a fixture with every kind of version label', function () {
    expect(widgetsVersions())->toEqualCanonicalizing(['0.x', '1.3.x', '2.x', '3.0.0-beta.2']);
});

it('rejects branch lines in normalize()', function () {
    (new VersionParser)->normalize('2.x');
})->throws(UnexpectedValueException::class);

it('reports branch lines as stable although their key ends in -dev', function () {
    expect(VersionParser::parseStability('2.x'))->toBe('stable')
        ->and(VersionParser::parseStability('3.0.0-beta.2'))->toBe('beta');
});

it('turns main into a dev branch that needs an explicit role', function () {
    expect((new VersionParser)->normalizeBranch('main'))->toBe('dev-main');
});
