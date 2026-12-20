<?php

declare(strict_types=1);

use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Sources\PathSource;
use Symfony\Component\Process\Process;

/*
 * M1 is done when this repository's docs/ renders at /docs under
 * `composer serve` (design/decisions.md).
 */

function docsPath(): string
{
    return dirname(__DIR__, 2).'/docs';
}

it('renders every page of the package docs', function () {
    $this->withProjects(['index' => ['prefix' => 'docs', 'source' => ['driver' => 'path', 'path' => docsPath()]]]);

    $slugs = array_keys((new Loader)->load(new PathSource(docsPath()))->pages);

    expect($slugs)->toContain('', 'getting-started/installation', 'writing-docs/markdown');

    foreach ($slugs as $slug) {
        $this->get('/docs/'.$slug)->assertOk();
    }
});

it('registers the package docs at /docs inside the Testbench workbench', function () {
    $process = new Process([PHP_BINARY, 'vendor/bin/testbench', 'route:list', '--name=index.', '--json'], dirname(__DIR__, 2));
    $process->mustRun();

    $routes = collect(json_decode($process->getOutput(), true))->pluck('uri', 'name');

    expect($routes->get('index.index.page'))->toBe('docs/{path?}');
});
