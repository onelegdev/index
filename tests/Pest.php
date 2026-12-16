<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Onelegdev\Index\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * Writes a temporary docs folder and returns its path.
 *
 * @param  array<string, string>  $files
 */
function docsFolder(array $files): string
{
    $root = sys_get_temp_dir().'/index-docs-'.bin2hex(random_bytes(6));

    foreach ($files as $path => $contents) {
        File::ensureDirectoryExists(dirname($root.'/'.$path));
        File::put($root.'/'.$path, $contents);
    }

    File::ensureDirectoryExists($root);

    return $root;
}
