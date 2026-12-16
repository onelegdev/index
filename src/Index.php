<?php

declare(strict_types=1);

namespace Onelegdev\Index;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Content\Manifest;
use Onelegdev\Index\Projects\Project;

/**
 * The registry of documented projects.
 */
class Index
{
    public function __construct(
        private readonly Repository $config,
        private readonly Loader $loader,
    ) {}

    /**
     * Every configured project, keyed by handle. Inside a Testbench workbench
     * with no projects configured, the package's own docs/ folder is one.
     *
     * @return array<string, Project>
     */
    public function projects(): array
    {
        $configured = $this->config->get('index.projects', []);
        $projects = [];

        foreach (is_array($configured) ? $configured : [] as $handle => $config) {
            $projects[(string) $handle] = Project::fromConfig((string) $handle, is_array($config) ? $config : []);
        }

        if ($projects === [] && ($workbench = $this->workbenchProject()) !== null) {
            $projects[$workbench->handle] = $workbench;
        }

        return $projects;
    }

    public function project(string $handle): Project
    {
        return $this->projects()[$handle]
            ?? throw new InvalidArgumentException("Index project [{$handle}] is not configured.");
    }

    public function manifest(Project|string $project): Manifest
    {
        $project = is_string($project) ? $this->project($project) : $project;

        return $this->loader->load($project->source);
    }

    /**
     * The URL of a page, addressed by its path below the project's prefix.
     */
    public function url(string $project, string $path = ''): string
    {
        $path = trim($path, '/');

        return route("index.{$project}.page", $path === '' ? [] : ['path' => $path]);
    }

    private function workbenchProject(): ?Project
    {
        if (! defined('TESTBENCH_WORKING_PATH')) {
            return null;
        }

        $root = constant('TESTBENCH_WORKING_PATH');

        if (! is_dir($root.'/docs')) {
            return null;
        }

        $composer = is_file($root.'/composer.json')
            ? json_decode((string) file_get_contents($root.'/composer.json'), true)
            : null;

        $name = is_array($composer) && is_string($composer['name'] ?? null) ? $composer['name'] : basename($root);
        $handle = Str::afterLast($name, '/');

        return Project::fromConfig($handle, [
            'title' => Str::headline($handle),
            'prefix' => 'docs',
            'layout' => 'index::layouts.standalone',
            'source' => ['driver' => 'path', 'path' => $root.'/docs'],
        ]);
    }
}
