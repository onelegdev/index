<?php

declare(strict_types=1);

namespace Onelegdev\Rubric;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Cache\Factory as Cache;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Onelegdev\Rubric\Cache\Chunked;
use Onelegdev\Rubric\Cache\Store;
use Onelegdev\Rubric\Content\Loader;
use Onelegdev\Rubric\Content\Location;
use Onelegdev\Rubric\Content\Manifest;
use Onelegdev\Rubric\Events\CachesCleared;
use Onelegdev\Rubric\Projects\InvalidProjectException;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Sources\BundleStore;
use Onelegdev\Rubric\Sources\PathSource;
use Onelegdev\Rubric\Sources\Source;
use Onelegdev\Rubric\Versions\Version;
use Onelegdev\Rubric\Versions\VersionSet;

/**
 * The registry of documented projects. It is bound `scoped`, so it remembers
 * what it read for one request, also under Octane and between queued jobs.
 */
class Rubric
{
    /**
     * Rendered pages are cached under this generation: see flushPages().
     */
    public const string PAGE_GENERATION_KEY = 'rubric:pages:generation';

    /**
     * The projects built from `rubric.projects`, with the config they were
     * built from: see configured().
     *
     * @var array{config: mixed, projects: array<string, Project|InvalidProjectException>}|null
     */
    private ?array $configured = null;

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
     * is used: its URLs, project(), url(), rubric:check and rubric:cache.
     *
     * @return array<string, InvalidProjectException>
     */
    public function invalidProjects(): array
    {
        return array_filter($this->configured(), fn (Project|InvalidProjectException $project): bool => $project instanceof InvalidProjectException);
    }

    /**
     * The project with this handle. A project that is passed in is returned
     * as it is, so every method that takes a project or its handle starts
     * here.
     */
    public function project(Project|string $handle): Project
    {
        if ($handle instanceof Project) {
            return $handle;
        }

        $project = $this->configured()[$handle]
            ?? throw new InvalidArgumentException("Rubric project [{$handle}] is not configured.");

        return $project instanceof Project ? $project : throw $project;
    }

    /**
     * @return array<string, Project|InvalidProjectException>
     */
    private function configured(): array
    {
        $configured = $this->config->get('rubric.projects', []);

        // Every page URL asks for its project, so the projects are built once
        // per request, and again only when the config has changed since.
        if ($this->configured !== null && $this->configured['config'] === $configured) {
            return $this->configured['projects'];
        }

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

        $this->configured = ['config' => $configured, 'projects' => $projects];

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
        $project = $this->project($project);

        return $this->versionSets[$project->handle] ??= $this->declareVersions($project);
    }

    private function declareVersions(Project $project): VersionSet
    {
        if ($project->isDelivered()) {
            $options = is_array($project->versions) ? $project->versions : [];
            $delivered = $this->bundles()->versions($project->handle);
            $where = "config rubric.projects.{$project->handle}";

            // Built from the labels themselves, because PHP would keep a label
            // such as `2` as an integer key of a declaration. Versions that
            // came as folders bring their options from docs.yaml, and the
            // config overrides them.
            return VersionSet::resolve(array_map(
                fn (string $label): Version => Version::fromLabel(
                    $label,
                    [...($delivered[$label]['options'] ?? []), ...(is_array($options[$label] ?? null) ? $options[$label] : [])],
                    $where,
                ),
                $project->source->folders(),
            ), $project->default, Date::now(), $where);
        }

        [$declaration, $where] = $project->versions !== null
            ? [$project->versions, "config rubric.projects.{$project->handle}"]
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
        $project = $this->project($project);
        $version = $this->version($project, $version);
        $source = $this->source($project, $version);

        // Local development reads the docs on every request.
        if ($this->isLocal()) {
            return $this->loader->load($source);
        }

        $key = self::manifestKey($project, $version);
        $fingerprint = $this->fingerprintOf($project, $version, $source);

        if (isset($this->manifests[$key.'|'.$fingerprint])) {
            return $this->manifests[$key.'|'.$fingerprint];
        }

        $cached = Chunked::get($this->store(), $key);

        $manifest = is_array($cached) && ($cached['fingerprint'] ?? null) === $fingerprint && is_array($cached['manifest'] ?? null)
            ? Manifest::fromArray($cached['manifest'], fn (string $file): string => $this->loader->body($source, $file))
            : null;

        // A manifest of another shape, such as one an earlier release cached, is read again.
        if ($manifest === null) {
            $manifest = $this->loader->load($source);

            // Plain arrays, because the cache store may refuse to unserialize objects.
            Chunked::put($this->store(), $key, ['fingerprint' => $fingerprint, 'manifest' => $manifest->toArray()]);
        }

        return $this->manifests[$key.'|'.$fingerprint] = $manifest;
    }

    /**
     * Forgets the cached manifests, search indexes, rendered pages and
     * delivered bundles of a project, or of one of its versions, and fires
     * CachesCleared, so the app can act on docs that changed without a deploy.
     */
    public function forget(Project|string $project, ?string $version = null): void
    {
        $project = $this->project($project);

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

        foreach ($targets as $target) {
            Chunked::forget($this->store(), self::manifestKey($project, $target));
            Chunked::forget($this->store(), self::searchKey($project, $target));
            $this->store()->forget(self::fingerprintKey($project, $target));
        }

        $this->manifests = [];
        $this->flushPages();

        // Resolved when fired, as the registry may be resolved before a test
        // fakes the dispatcher, and the app's listeners are tested that way.
        $this->container->make(Dispatcher::class)->dispatch(new CachesCleared($project, $version));
    }

    /**
     * Rendered pages are cached under a generation, so all of them can be
     * dropped at once when views or kits may have changed.
     */
    public function flushPages(): void
    {
        $this->store()->forever(self::PAGE_GENERATION_KEY, bin2hex(random_bytes(8)));
    }

    public static function manifestKey(Project $project, ?Version $version): string
    {
        return 'rubric:manifest:'.$project->handle.($version === null ? '' : ':'.$version->label);
    }

    /**
     * Where the search index of one version is cached. The registry owns
     * the key because forget() drops the index, but never builds or reads
     * it: that is the Indexer's job.
     */
    public static function searchKey(Project $project, ?Version $version): string
    {
        return 'rubric:search:'.$project->handle.($version === null ? '' : ':'.$version->label);
    }

    /**
     * A fingerprint of one version's docs that changes whenever they do;
     * cached manifests and search indexes are kept under it. Delivered docs
     * name their revision. A folder on this server is read once per request,
     * a stat of every file, unless `rubric:cache` recorded its fingerprint:
     * that holds until the next `rubric:cache` or `rubric:clear`, as a cached
     * config does, so a deploy that runs `optimize` reads no folder at all.
     * Local development always reads the folder.
     */
    public function fingerprint(Project|string $project, Version|string|null $version = null): string
    {
        $project = $this->project($project);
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
        return 'rubric:fingerprint:'.$project->handle.($version === null ? '' : ':'.$version->label);
    }

    private function fingerprintOf(Project $project, ?Version $version, Source $source): string
    {
        if (! $source instanceof PathSource) {
            return $source->fingerprint();
        }

        $recorded = $this->isLocal() ? null : $this->store()->get(self::fingerprintKey($project, $version));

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
        $project = $this->project($project);
        $version = $this->version($project, $version);

        return $version === null ? $project->source : $project->source->folder($version->path);
    }

    /**
     * The URL of a page, addressed by its path below the project's prefix.
     * Latest pages use unversioned URLs; other versions add their label.
     * A project whose config can't be read throws its error, with or without
     * a version, rather than linking to a page that answers with it.
     */
    public function url(string $project, string $path = '', Version|string|null $version = null): string
    {
        $project = $this->project($project);
        $path = trim($path, '/');

        if ($version !== null) {
            $versions = $this->versions($project);
            $version = $versions->find($version instanceof Version ? $version->label : $version)
                ?? throw new InvalidArgumentException("Rubric project [{$project->handle}] has no version [".($version instanceof Version ? $version->label : $version).'].');

            if (! $versions->isLatest($version)) {
                $path = trim($version->label.'/'.$path, '/');
            }
        }

        return route("rubric.{$project->handle}.page", $path === '' ? [] : ['path' => $path]);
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
        $project = $this->project($project);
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
     * Asks the `viewRubric` gate, when the app defines one, whether the reader
     * may see this project and version. Without a gate, docs are public.
     */
    public function allows(Project|string $project, ?Version $version): bool
    {
        $project = $this->project($project);

        return ! $this->gate->has('viewRubric') || $this->gate->allows('viewRubric', [$project, $version]);
    }

    /**
     * One version of a project, found by its label; latest when none is
     * given, and null for an unversioned project.
     */
    public function version(Project $project, Version|string|null $version): ?Version
    {
        $versions = $this->versions($project);

        if (! $versions->isVersioned()) {
            return null;
        }

        if ($version === null) {
            return $versions->latest();
        }

        return $versions->find($version instanceof Version ? $version->label : $version)
            ?? throw new InvalidArgumentException("Rubric project [{$project->handle}] has no version [".($version instanceof Version ? $version->label : $version).'].');
    }

    /**
     * Whether docs are read afresh on every request, uncached.
     */
    public function isLocal(): bool
    {
        return $this->container instanceof Application && $this->container->environment('local');
    }

    /**
     * Whether a project's pages poll for changes: only a path project in
     * the local environment, where nothing is cached.
     */
    public function liveReloads(Project|string $project): bool
    {
        return $this->isLocal() && $this->project($project)->source instanceof PathSource;
    }

    /**
     * Resolved on use, because the store remembers what it read for one
     * request only.
     */
    private function bundles(): BundleStore
    {
        return $this->container->make(BundleStore::class);
    }

    /**
     * The cache store that manifests, fingerprints, search indexes and
     * pages are kept in: `rubric.cache.store`, or the app's default.
     */
    public function store(): CacheRepository
    {
        return Store::resolve($this->cache, $this->config);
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
            'layout' => 'rubric::layouts.standalone',
            'source' => ['driver' => 'path', 'path' => $root.'/docs'],
        ]);
    }
}
