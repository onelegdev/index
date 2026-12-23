<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Str;
use Illuminate\View\Factory as ViewFactory;
use Illuminate\View\FileViewFinder;
use Livewire\Livewire;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Sources\BundleSource;
use Onelegdev\Rubric\Sources\PathSource;
use Onelegdev\Rubric\Versions\Installed;
use Onelegdev\Rubric\Versions\Version;
use Throwable;

/**
 * Decides how a version's examples show, live, as snapshots or as source,
 * and points the view and Livewire namespaces of live ones at their folder.
 * It reads projects and versions from the registry and keeps nothing itself,
 * so it is resolved anew wherever it is used.
 */
final readonly class ExampleResolver
{
    public function __construct(
        private Rubric $rubric,
        private Factory $views,
    ) {}

    /**
     * The examples of one version, and how they show: live when the version's
     * code is installed, otherwise as snapshots or source. Live examples get
     * their view and Livewire namespace registered.
     *
     * @param  ExampleMode|null  $mode  Forces a mode, as `rubric:snapshot` forces live
     */
    public function resolve(Project|string $project, Version|string|null $version = null, ?ExampleMode $mode = null): ExampleRepository
    {
        $project = $this->rubric->project($project);
        $version = $this->rubric->version($project, $version);
        $source = $this->rubric->source($project, $version);

        $mode ??= match (true) {
            ! $project->trusted => ExampleMode::Source,
            $version === null => ExampleMode::Live,
            default => $this->liveVersion($project)?->label === $version->label ? ExampleMode::Live : ExampleMode::Snapshot,
        };

        $namespace = self::namespace($project, $version);

        // Only a folder on this server can be rendered live, so a delivered
        // version's examples are written to one first.
        if ($mode === ExampleMode::Live) {
            match (true) {
                $source instanceof PathSource => $this->register($namespace, $source->root.'/'.ExampleRepository::FOLDER),
                $source instanceof BundleSource => $this->register($namespace, $source->materialize(
                    ExampleRepository::FOLDER,
                    storage_path('framework/rubric/'.$namespace),
                )),
                default => $mode = ExampleMode::Snapshot,
            };
        }

        return new ExampleRepository($source, $mode, $namespace, $project->handle, $version?->label);
    }

    /**
     * The version whose examples run live: the one that covers the installed
     * version of the project's `package`, or latest when no package is set.
     * A delivered project runs examples only for its installed package,
     * because its code isn't part of this app otherwise.
     */
    public function liveVersion(Project|string $project): ?Version
    {
        $project = $this->rubric->project($project);
        $versions = $this->rubric->versions($project);

        return match (true) {
            $project->package !== null => $versions->installed(Installed::versions($project->package)),
            $project->isDelivered() => null,
            default => $versions->latest(),
        };
    }

    /**
     * Registers the namespaces of live versions' examples, so Livewire finds
     * their components again when a reader interacts with them. Given the
     * names of the components in a Livewire update request, only projects
     * whose namespace one of them could be in are registered; without names,
     * every project is. A project whose docs are invalid, or whose storage
     * disk can't be reached, is reported and skipped, so the others still
     * register; without the report, the update would fail only with
     * Livewire's "component not found". Projects with invalid config are
     * never in the registry.
     *
     * A signed snapshot outlives the reader's session, so every update asks
     * the `viewRubric` gate again, as the playground and search do: a version
     * the gate refuses isn't registered, and an update that carries one of
     * its components is refused with 403.
     *
     * @param  list<string>|null  $components
     */
    public function registerLive(?array $components = null): void
    {
        if ($components === []) {
            return;
        }

        $forbidden = false;

        foreach ($this->rubric->projects() as $project) {
            if (! $project->trusted) {
                continue;
            }

            if ($components !== null && ! self::ownsAnyComponent($project, $components)) {
                continue;
            }

            try {
                $versions = $this->rubric->versions($project);
                $live = $versions->isVersioned() ? $this->liveVersion($project) : null;

                if ($versions->isVersioned() && $live === null) {
                    continue;
                }

                if (! $this->rubric->allows($project, $live)) {
                    $forbidden = $forbidden || self::carriesComponentOf(self::namespace($project, $live), $components ?? []);

                    continue;
                }

                $this->resolve($project, $live);
            } catch (Throwable $e) {
                report($e);
            }
        }

        abort_if($forbidden, 403);
    }

    /**
     * The view and Livewire namespace of a version's examples, such as
     * `rubric-widgets-2-x`.
     */
    public static function namespace(Project $project, ?Version $version): string
    {
        return 'rubric-'.Str::slug($project->handle.($version === null ? '' : ' '.str_replace('.', ' ', $version->label)));
    }

    /**
     * The component names in the payload of a Livewire update request. The
     * snapshots aren't verified yet, so a name only picks which projects to
     * register, never what runs.
     *
     * @return list<string>
     */
    public static function componentNames(mixed $components): array
    {
        $names = [];

        foreach (is_array($components) ? $components : [] as $component) {
            $snapshot = is_array($component) && is_string($component['snapshot'] ?? null)
                ? json_decode($component['snapshot'], true)
                : null;
            $name = is_array($snapshot) && is_array($snapshot['memo'] ?? null) ? ($snapshot['memo']['name'] ?? null) : null;

            if (is_string($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Whether one of the components could live in a namespace of the
     * project's examples, such as `rubric-widgets-2-x::counter`. A handle
     * that another one starts with may match too, which only registers
     * one project more than needed.
     *
     * @param  list<string>  $components
     */
    private static function ownsAnyComponent(Project $project, array $components): bool
    {
        $prefix = self::namespace($project, null);

        foreach ($components as $component) {
            if (str_starts_with($component, $prefix.'::') || str_starts_with($component, $prefix.'-')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether one of the components is in exactly this namespace, unlike
     * ownsAnyComponent(), which may match a project whose handle another
     * one starts with.
     *
     * @param  list<string>  $components
     */
    private static function carriesComponentOf(string $namespace, array $components): bool
    {
        foreach ($components as $component) {
            if (str_starts_with($component, $namespace.'::')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Points a version's namespace at its examples. A delivered version's
     * folder changes with each revision, and a process that lives for many
     * requests, under Octane, keeps the view finder, so the namespace is
     * replaced rather than added to, and the views found in the old folder
     * are forgotten.
     */
    private function register(string $namespace, string $path): void
    {
        $finder = $this->views instanceof ViewFactory ? $this->views->getFinder() : null;

        if (! $finder instanceof FileViewFinder) {
            $this->views->replaceNamespace($namespace, $path);
        } elseif (($hints = $finder->getHints()[$namespace] ?? null) !== [realpath($path) ?: $path]) {
            // The finder keeps paths as realpath() gives them.
            $this->views->replaceNamespace($namespace, $path);

            if ($hints !== null) {
                $finder->flush();
            }
        }

        Livewire::addNamespace($namespace, viewPath: $path);
    }
}
