<?php

declare(strict_types=1);

namespace Onelegdev\Index;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Content\Manifest;
use Onelegdev\Index\Content\Page;
use Onelegdev\Index\Examples\ExampleMode;
use Onelegdev\Index\Examples\ExampleRepository;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Markdown\RenderedMarkdown;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Sources\PathSource;
use Onelegdev\Index\Sources\Source;
use Onelegdev\Index\Versions\Installed;
use Onelegdev\Index\Versions\Version;
use Onelegdev\Index\Versions\VersionSet;

/**
 * The registry of documented projects.
 */
class Index
{
    /** @var array<string, true> */
    private array $registered = [];

    public function __construct(
        private readonly Repository $config,
        private readonly Loader $loader,
        private readonly Renderer $renderer,
        private readonly Factory $views,
        private readonly KitResolver $kits,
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

    /**
     * Renders one page of a version through the project's kit: Markdown,
     * examples and snippets, with `{{version}}` links kept in that version.
     */
    public function render(Project|string $project, Version|string|null $version, Page $page): RenderedMarkdown
    {
        $project = is_string($project) ? $this->project($project) : $project;
        $version = $this->version($project, $version);
        $versions = $this->versions($project);

        $examples = $this->examples($project, $version);

        return $this->kits->using($project->kit, fn (): RenderedMarkdown => $this->renderer->render(
            $page->body,
            $project->trusted,
            $version !== null && ! $versions->isLatest($version) ? $version->label : null,
            $examples,
        ));
    }

    /**
     * The examples of one version, and how they show: live when the version's
     * code is installed, otherwise as snapshots or source. Live examples get
     * their view and Livewire namespace registered.
     *
     * @param  ExampleMode|null  $mode  Forces a mode, as `index:snapshot` forces live
     */
    public function examples(Project|string $project, Version|string|null $version = null, ?ExampleMode $mode = null): ExampleRepository
    {
        $project = is_string($project) ? $this->project($project) : $project;
        $version = $this->version($project, $version);
        $source = $this->source($project, $version);

        $mode ??= match (true) {
            ! $project->trusted => ExampleMode::Source,
            $version === null => ExampleMode::Live,
            default => $this->liveVersion($project)?->label === $version->label ? ExampleMode::Live : ExampleMode::Snapshot,
        };

        $namespace = self::namespace($project, $version);

        // Only a folder on this server can be rendered live.
        if ($mode === ExampleMode::Live) {
            $source instanceof PathSource
                ? $this->register($namespace, $source->root.'/'.ExampleRepository::FOLDER)
                : $mode = ExampleMode::Snapshot;
        }

        return new ExampleRepository($source, $mode, $namespace, $project->handle, $version?->label);
    }

    /**
     * The version whose examples run live: the one that covers the installed
     * version of the project's `package`, or latest when no package is set.
     */
    public function liveVersion(Project|string $project): ?Version
    {
        $project = is_string($project) ? $this->project($project) : $project;
        $versions = $this->versions($project);

        return $project->package === null
            ? $versions->latest()
            : $versions->installed(Installed::versions($project->package));
    }

    /**
     * Registers the namespaces of every live version's examples, so Livewire
     * finds their components again when a reader interacts with them.
     * Projects whose config or docs are invalid are skipped here; their
     * pages report the problem.
     */
    public function registerExamples(): void
    {
        foreach ($this->projects() as $project) {
            if (! $project->trusted) {
                continue;
            }

            try {
                $versions = $this->versions($project);
                $live = $versions->isVersioned() ? $this->liveVersion($project) : null;

                if (! $versions->isVersioned() || $live !== null) {
                    $this->examples($project, $live);
                }
            } catch (InvalidArgumentException) {
                continue;
            }
        }
    }

    /**
     * The view and Livewire namespace of a version's examples, such as
     * `index-widgets-2-x`.
     */
    public static function namespace(Project $project, ?Version $version): string
    {
        return 'index-'.Str::slug($project->handle.($version === null ? '' : ' '.str_replace('.', ' ', $version->label)));
    }

    private function register(string $namespace, string $path): void
    {
        if (isset($this->registered[$namespace.'|'.$path])) {
            return;
        }

        $this->views->addNamespace($namespace, $path);
        Livewire::addNamespace($namespace, viewPath: $path);

        $this->registered[$namespace.'|'.$path] = true;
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
