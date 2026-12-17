<?php

declare(strict_types=1);

namespace Onelegdev\Index;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Cache\Factory as Cache;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\View\Factory as ViewFactory;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;
use Livewire\Livewire;
use Onelegdev\Index\Cache\Chunked;
use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Content\Location;
use Onelegdev\Index\Content\Manifest;
use Onelegdev\Index\Content\Page;
use Onelegdev\Index\Examples\ExampleMode;
use Onelegdev\Index\Examples\ExampleRepository;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Markdown\RenderedMarkdown;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Projects\InvalidProjectException;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Search\Indexer;
use Onelegdev\Index\Search\SearchDriver;
use Onelegdev\Index\Search\SearchResult;
use Onelegdev\Index\Sources\BundleSource;
use Onelegdev\Index\Sources\BundleStore;
use Onelegdev\Index\Sources\PathSource;
use Onelegdev\Index\Sources\Source;
use Onelegdev\Index\Versions\Installed;
use Onelegdev\Index\Versions\Version;
use Onelegdev\Index\Versions\VersionSet;
use Throwable;

/**
 * The registry of documented projects. It is bound `scoped`, so it remembers
 * what it read for one request, also under Octane and between queued jobs.
 */
class Index
{
    /** @var array<string, Manifest> */
    private array $manifests = [];

    /**
     * Each project's versions, for this request: see versions().
     *
     * @var array<string, VersionSet>
     */
    private array $versionSets = [];

    public function __construct(
        private readonly Repository $config,
        private readonly Loader $loader,
        private readonly Renderer $renderer,
        private readonly Factory $views,
        private readonly KitResolver $kits,
        private readonly Gate $gate,
        private readonly Container $container,
        private readonly Cache $cache,
    ) {}

    /**
     * Every configured project, keyed by handle. Inside a Testbench workbench
     * with no projects configured, the package's own docs/ folder is one.
     * Projects whose config can't be read are left out: see invalidProjects().
     *
     * @return array<string, Project>
     */
    public function projects(): array
    {
        return array_filter($this->configured(), fn (Project|InvalidProjectException $project): bool => $project instanceof Project);
    }

    /**
     * The configured projects whose config can't be read, keyed by handle.
     * One broken project must not take the app's other routes, or the other
     * projects, down with it, so its error is raised only where that project
     * is used: its URLs, project(), index:check and index:cache.
     *
     * @return array<string, InvalidProjectException>
     */
    public function invalidProjects(): array
    {
        return array_filter($this->configured(), fn (Project|InvalidProjectException $project): bool => $project instanceof InvalidProjectException);
    }

    public function project(string $handle): Project
    {
        $project = $this->configured()[$handle]
            ?? throw new InvalidArgumentException("Index project [{$handle}] is not configured.");

        return $project instanceof Project ? $project : throw $project;
    }

    /**
     * @return array<string, Project|InvalidProjectException>
     */
    private function configured(): array
    {
        $configured = $this->config->get('index.projects', []);
        $projects = [];

        foreach (is_array($configured) ? $configured : [] as $handle => $config) {
            $handle = (string) $handle;
            $config = is_array($config) ? $config : [];

            try {
                $projects[$handle] = Project::fromConfig($handle, $config, $this->bundles());
            } catch (InvalidArgumentException $e) {
                $projects[$handle] = new InvalidProjectException($handle, Project::prefix($handle, $config), Project::domain($config), $e);
            }
        }

        if ($projects === [] && ($workbench = $this->workbenchProject()) !== null) {
            $projects[$workbench->handle] = $workbench;
        }

        return $projects;
    }

    /**
     * The project's versions, from its config or else from the docs.yaml at
     * its docs root. Unversioned projects return an empty set. Delivered
     * projects serve the versions that have been delivered, with options
     * from their config.
     *
     * A page asks for them many times, so they're read once per request.
     * forget() reads them again.
     */
    public function versions(Project|string $project): VersionSet
    {
        $project = is_string($project) ? $this->project($project) : $project;

        return $this->versionSets[$project->handle] ??= $this->declareVersions($project);
    }

    private function declareVersions(Project $project): VersionSet
    {
        if ($project->isDelivered()) {
            $options = is_array($project->versions) ? $project->versions : [];
            $declaration = [];

            foreach ($project->source->folders() as $label) {
                $declaration[$label] = is_array($options[$label] ?? null) ? $options[$label] : [];
            }

            return VersionSet::declare($declaration, [], $project->default, Date::now(), "config index.projects.{$project->handle}");
        }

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
        $version = $this->version($project, $version);
        $source = $this->source($project, $version);

        // Local development reads the docs on every request.
        if ($this->container instanceof Application && $this->container->environment('local')) {
            return $this->loader->load($source);
        }

        $key = self::manifestKey($project, $version);
        $fingerprint = $this->fingerprintOf($project, $version, $source);

        if (isset($this->manifests[$key.'|'.$fingerprint])) {
            return $this->manifests[$key.'|'.$fingerprint];
        }

        $cached = Chunked::get($this->store(), $key);

        if (is_array($cached) && ($cached['fingerprint'] ?? null) === $fingerprint && is_array($cached['manifest'] ?? null)) {
            $manifest = Manifest::fromArray($cached['manifest'], fn (string $file): string => $this->loader->body($source, $file));
        } else {
            $manifest = $this->loader->load($source);

            // Plain arrays, because the cache store may refuse to unserialize objects.
            Chunked::put($this->store(), $key, ['fingerprint' => $fingerprint, 'manifest' => $manifest->toArray()]);
        }

        return $this->manifests[$key.'|'.$fingerprint] = $manifest;
    }

    /**
     * Forgets the cached manifests, search indexes, rendered pages and
     * delivered bundles of a project, or of one of its versions.
     */
    public function forget(Project|string $project, ?string $version = null): void
    {
        $project = is_string($project) ? $this->project($project) : $project;

        if ($project->isDelivered()) {
            $this->bundles()->forget($project->handle, $version);
        }

        // A delivery or pull may have added or removed versions.
        unset($this->versionSets[$project->handle]);

        try {
            $versions = $this->versions($project);
            $targets = match (true) {
                ! $versions->isVersioned() => [null],
                $version !== null => [$versions->find($version) ?? Version::fromLabel($version)],
                default => $versions->all(),
            };
        } catch (InvalidArgumentException) {
            // Versions that no longer resolve have nothing cached under a known key.
            $targets = [null];
        }

        $indexer = $this->container->make(Indexer::class);

        foreach ($targets as $target) {
            Chunked::forget($this->store(), self::manifestKey($project, $target));
            $this->store()->forget(self::fingerprintKey($project, $target));
            $indexer->forget($project, $target);
        }

        $this->manifests = [];
        $this->flushPages();
    }

    /**
     * Rendered pages are cached under a generation, so all of them can be
     * dropped at once when views or kits may have changed.
     */
    public function flushPages(): void
    {
        $this->store()->forever('index:pages:generation', bin2hex(random_bytes(8)));
    }

    public static function manifestKey(Project $project, ?Version $version): string
    {
        return 'index:manifest:'.$project->handle.($version === null ? '' : ':'.$version->label);
    }

    /**
     * A fingerprint of one version's docs that changes whenever they do;
     * cached manifests and search indexes are kept under it. Delivered docs
     * name their revision. A folder on this server is read once per request,
     * a stat of every file, unless `index:cache` recorded its fingerprint:
     * that holds until the next `index:cache` or `index:clear`, as a cached
     * config does, so a deploy that runs `optimize` reads no folder at all.
     * Local development always reads the folder.
     */
    public function fingerprint(Project|string $project, Version|string|null $version = null): string
    {
        $project = is_string($project) ? $this->project($project) : $project;
        $version = $this->version($project, $version);

        return $this->fingerprintOf($project, $version, $this->source($project, $version));
    }

    /**
     * Records the fingerprint of one version's folder for `fingerprint()`,
     * read from the folder now. Delivered docs need no record.
     */
    public function recordFingerprint(Project $project, ?Version $version): void
    {
        $source = $this->source($project, $version);

        if ($source instanceof PathSource) {
            $this->store()->forever(self::fingerprintKey($project, $version), [
                'root' => $source->root,
                'fingerprint' => $source->fingerprint(),
            ]);
        }
    }

    public static function fingerprintKey(Project $project, ?Version $version): string
    {
        return 'index:fingerprint:'.$project->handle.($version === null ? '' : ':'.$version->label);
    }

    private function fingerprintOf(Project $project, ?Version $version, Source $source): string
    {
        if (! $source instanceof PathSource) {
            return $source->fingerprint();
        }

        $local = $this->container instanceof Application && $this->container->environment('local');
        $recorded = $local ? null : $this->store()->get(self::fingerprintKey($project, $version));

        // A record from another folder, such as an earlier release's, doesn't count.
        if (is_array($recorded) && ($recorded['root'] ?? null) === $source->root && is_string($recorded['fingerprint'] ?? null)) {
            return $recorded['fingerprint'];
        }

        // Once per request and folder; Octane forgets it between requests.
        $root = $source->root;

        return once(fn (): string => (new PathSource($root))->fingerprint());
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
     * The URL of a page's Markdown twin: its URL plus `.md`, or `index.md`
     * below the project's or version's root for a home page.
     */
    public function markdownUrl(string $project, string $path = '', Version|string|null $version = null): string
    {
        $path = trim($path, '/');

        return $this->url($project, $path === '' ? 'index.md' : $path.'.md', $version);
    }

    /**
     * Finds the version and page a path below the project's prefix points
     * at: its first segment picks a version or an alias, and anything else
     * is a page of latest.
     */
    public function locate(Project|string $project, string $path): Location
    {
        $project = is_string($project) ? $this->project($project) : $project;
        $versions = $this->versions($project);
        $slug = trim($path, '/');

        if (! $versions->isVersioned()) {
            return new Location(null, $slug);
        }

        $segment = Str::before($slug, '/');
        $rest = str_contains($slug, '/') ? Str::after($slug, '/') : '';

        if (($found = $versions->find($segment)) !== null) {
            return new Location($found, $rest);
        }

        if (($aliased = $versions->alias($segment)) !== null) {
            return new Location($aliased, $rest, aliased: true);
        }

        return new Location($versions->latest(), $slug);
    }

    /**
     * Asks the `viewIndex` gate, when the app defines one, whether the reader
     * may see this project and version. Without a gate, docs are public.
     */
    public function allows(Project|string $project, ?Version $version): bool
    {
        $project = is_string($project) ? $this->project($project) : $project;

        return ! $this->gate->has('viewIndex') || $this->gate->allows('viewIndex', [$project, $version]);
    }

    /**
     * Searches one version of a project with the configured driver.
     *
     * @return list<SearchResult>
     */
    public function search(Project|string $project, Version|string|null $version, string $query, int $limit = 10): array
    {
        $project = is_string($project) ? $this->project($project) : $project;

        return $this->container->make(SearchDriver::class)->search($project, $this->version($project, $version), $query, $limit);
    }

    /**
     * One page of a version as Markdown, for `.md` URLs and `llms.txt`:
     * examples, snippets and playgrounds become their source, so nothing
     * runs, and `{{version}}` links stay in the version.
     */
    public function markdown(Project|string $project, Version|string|null $version, Page $page): string
    {
        $project = is_string($project) ? $this->project($project) : $project;
        $version = $this->version($project, $version);
        $examples = $this->examples($project, $version, ExampleMode::Source);
        $linkVersion = $version !== null && ! $this->versions($project)->isLatest($version) ? $version->label : null;

        $export = fn (): string => $this->renderer->export($page->body(), $linkVersion, $examples, $page->title);

        // Cached as rendered pages are, so `llms-full.txt` doesn't parse every page on every request.
        $key = $this->pageKey('markdown', $project, $version, $examples, $linkVersion, $page);

        if ($key === null) {
            return $export();
        }

        $cached = Chunked::get($this->store(), $key);

        if (is_string($cached)) {
            return $cached;
        }

        $markdown = $export();
        Chunked::put($this->store(), $key, $markdown, now()->addWeek());

        return $markdown;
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
        $linkVersion = $version !== null && ! $versions->isLatest($version) ? $version->label : null;

        $render = fn (): RenderedMarkdown => $this->kits->using($project->kit, fn (): RenderedMarkdown => $this->renderer->render(
            $page->body(),
            $project->trusted,
            $linkVersion,
            $examples,
        ));

        // Pages where Blade ran are rendered on every request.
        $key = $this->pageKey('page', $project, $version, $examples, $linkVersion, $page);

        if ($key === null) {
            return $render();
        }

        $cached = Chunked::get($this->store(), $key);

        if (is_array($cached) && ($rendered = RenderedMarkdown::fromArray($cached)) !== null) {
            return $rendered;
        }

        $rendered = $render();

        if (! $rendered->live) {
            Chunked::put($this->store(), $key, $rendered->toArray(), now()->addWeek());
        }

        return $rendered;
    }

    /**
     * Where one page's HTML or Markdown is cached: under the fingerprint of
     * its version's docs, as manifests are (a delivered revision, or a
     * folder's files), and under the generation `index:cache` and
     * `index:clear` replace. Null in local development, which renders every
     * request.
     */
    private function pageKey(string $kind, Project $project, ?Version $version, ExampleRepository $examples, ?string $linkVersion, Page $page): ?string
    {
        $source = $examples->source;
        $local = $this->container instanceof Application && $this->container->environment('local');

        if (! $source instanceof BundleSource && ! ($source instanceof PathSource && ! $local)) {
            return null;
        }

        $generation = $this->store()->get('index:pages:generation');

        return 'index:'.$kind.':'.hash('xxh128', implode('|', [
            is_string($generation) ? $generation : '',
            $project->handle,
            // A folder's root too, so a release deployed to its own folder renders afresh.
            $source instanceof PathSource ? $source->root : '',
            $this->fingerprintOf($project, $version, $source),
            $project->kit,
            $project->trusted ? 'trusted' : 'untrusted',
            $examples->mode->name,
            $linkVersion ?? '',
            $page->slug,
        ]));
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

        // Only a folder on this server can be rendered live, so a delivered
        // version's examples are written to one first.
        if ($mode === ExampleMode::Live) {
            match (true) {
                $source instanceof PathSource => $this->register($namespace, $source->root.'/'.ExampleRepository::FOLDER),
                $source instanceof BundleSource => $this->register($namespace, $source->materialize(
                    ExampleRepository::FOLDER,
                    storage_path('framework/index/'.$namespace),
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
        $project = is_string($project) ? $this->project($project) : $project;
        $versions = $this->versions($project);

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
     * every project is. Projects whose config or docs are invalid, or whose
     * storage disk can't be reached, are skipped here; their pages report
     * the problem.
     *
     * @param  list<string>|null  $components
     */
    public function registerExamples(?array $components = null): void
    {
        if ($components === []) {
            return;
        }

        foreach ($this->projects() as $project) {
            if (! $project->trusted) {
                continue;
            }

            if ($components !== null && ! self::ownsAnyComponent($project, $components)) {
                continue;
            }

            try {
                $versions = $this->versions($project);
                $live = $versions->isVersioned() ? $this->liveVersion($project) : null;

                if (! $versions->isVersioned() || $live !== null) {
                    $this->examples($project, $live);
                }
            } catch (Throwable) {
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
     * project's examples, such as `index-widgets-2-x::counter`. A handle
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

    /**
     * Resolved on use, because the store remembers what it read for one
     * request only.
     */
    private function bundles(): BundleStore
    {
        return $this->container->make(BundleStore::class);
    }

    private function store(): CacheRepository
    {
        $store = $this->config->get('index.cache.store');

        return $this->cache->store(is_string($store) && $store !== '' ? $store : null);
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
