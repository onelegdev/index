<?php

declare(strict_types=1);

namespace Onelegdev\Index;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Content\Manifest;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Sources\Source;
use Onelegdev\Index\Versions\Version;
use Onelegdev\Index\Versions\VersionSet;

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

    /**
     * The project's versions, from its config or else from the docs.yaml at
     * its docs root. Unversioned projects return an empty set.
     */
    public function versions(Project|string $project): VersionSet
    {
        $project = is_string($project) ? $this->project($project) : $project;

        [$declaration, $where] = $project->versions !== null
            ? [$project->versions, "config index.projects.{$project->handle}"]
            : [$this->loader->versions($project->source), 'docs.yaml'];

        return VersionSet::declare(
            $declaration,
            $declaration === 'folders' ? $project->source->folders() : [],
            $project->default,
            Date::now(),
            $where,
        );
    }

    /**
     * The pages and navigation of one version; latest when none is given.
     */
    public function manifest(Project|string $project, Version|string|null $version = null): Manifest
    {
        $project = is_string($project) ? $this->project($project) : $project;

        return $this->loader->load($this->source($project, $version));
    }

    /**
     * Where one version's docs are read from; latest when none is given.
     */
    public function source(Project|string $project, Version|string|null $version = null): Source
    {
        $project = is_string($project) ? $this->project($project) : $project;
        $version = $this->version($project, $version);

        return $version === null ? $project->source : $project->source->folder($version->path);
    }

    /**
     * The URL of a page, addressed by its path below the project's prefix.
     * Latest pages use unversioned URLs; other versions add their label.
     */
    public function url(string $project, string $path = '', Version|string|null $version = null): string
    {
        $path = trim($path, '/');

        if ($version !== null) {
            $versions = $this->versions($project);
            $version = $versions->find($version instanceof Version ? $version->label : $version)
                ?? throw new InvalidArgumentException("Index project [{$project}] has no version [".($version instanceof Version ? $version->label : $version).'].');

            if (! $versions->isLatest($version)) {
                $path = trim($version->label.'/'.$path, '/');
            }
        }

        return route("index.{$project}.page", $path === '' ? [] : ['path' => $path]);
    }

    private function version(Project $project, Version|string|null $version): ?Version
    {
        $versions = $this->versions($project);

        if (! $versions->isVersioned()) {
            return null;
        }

        if ($version === null) {
            return $versions->latest();
        }

        return $versions->find($version instanceof Version ? $version->label : $version)
            ?? throw new InvalidArgumentException("Index project [{$project->handle}] has no version [".($version instanceof Version ? $version->label : $version).'].');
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
