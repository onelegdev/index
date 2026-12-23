<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Search\SearchDriver;
use Onelegdev\Rubric\Search\SearchResult;
use Onelegdev\Rubric\Tests\TestCase;

uses(TestCase::class)
    ->afterEach(function () {
        foreach (docsFolders() as $root) {
            File::deleteDirectory($root);
        }

        docsFolders(clear: true);
    })
    ->in(__DIR__);

/**
 * The docs folders written by the running test, removed after it.
 *
 * @return list<string>
 */
function docsFolders(?string $add = null, bool $clear = false): array
{
    static $roots = [];

    if ($clear) {
        $roots = [];
    }

    if ($add !== null) {
        $roots[] = $add;
    }

    return $roots;
}

/**
 * Writes a temporary docs folder and returns its path.
 *
 * @param  array<string, string>  $files
 */
function docsFolder(array $files): string
{
    $root = sys_get_temp_dir().'/rubric-docs-'.bin2hex(random_bytes(6));
    docsFolders(add: $root);

    foreach ($files as $path => $contents) {
        File::ensureDirectoryExists(dirname($root.'/'.$path));
        File::put($root.'/'.$path, $contents);
    }

    File::ensureDirectoryExists($root);

    return $root;
}

/**
 * Searches one version of a project through the configured driver, as the
 * search dialog does: latest when no version is given.
 *
 * @return list<SearchResult>
 */
function searchDocs(string $project, ?string $version, string $query, int $limit = 10): array
{
    $registry = app(Rubric::class);
    $project = $registry->project($project);

    return app(SearchDriver::class)->search($project, $registry->version($project, $version), $query, $limit);
}
