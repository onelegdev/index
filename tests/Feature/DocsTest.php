<?php

declare(strict_types=1);

use Onelegdev\Rubric\Content\Loader;
use Onelegdev\Rubric\Sources\PathSource;
use Symfony\Component\Process\Process;

/*
 * This repository's docs/ render at /docs under `composer serve`. The workbench
 * runs in its own process, which is slow, but nothing else covers that path.
 */

function docsPath(): string
{
    return dirname(__DIR__, 2).'/docs';
}

it('renders every page of the package docs', function () {
    $this->withProjects(['rubric' => ['prefix' => 'docs', 'source' => ['driver' => 'path', 'path' => docsPath()]]]);

    $slugs = array_keys((new Loader)->load(new PathSource(docsPath()))->pages);

    expect($slugs)->toContain('', 'getting-started/installation', 'writing-docs/markdown');

    foreach ($slugs as $slug) {
        $this->get('/docs/'.$slug)->assertOk();
    }
});

it('registers the package docs at /docs inside the Testbench workbench', function () {
    $process = new Process([PHP_BINARY, 'vendor/bin/testbench', 'route:list', '--name=rubric.', '--json'], dirname(__DIR__, 2));
    $process->mustRun();

    $routes = collect(json_decode($process->getOutput(), true))->pluck('uri', 'name');

    expect($routes->get('rubric.rubric.page'))->toBe('docs/{path?}');
});
