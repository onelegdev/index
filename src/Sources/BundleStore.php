<?php

declare(strict_types=1);

namespace Onelegdev\Index\Sources;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Factory as Cache;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use InvalidArgumentException;

/**
 * Delivered docs on the storage disk: one bundle file per version and a
 * `versions.json` that names the current revision of each.
 *
 *     index/widgets/versions.json
 *     index/widgets/2.x/{revision}.bundle
 *
 * A new revision is written next to the old one before `versions.json`
 * points at it, so readers never see half a version. The index and the
 * bundles are kept in Laravel's cache store, so the disk, which may be a
 * bucket, is read once per revision rather than on every request.
 */
final class BundleStore
{
    /** How long one delivery may hold its project's lock. */
    public const int LOCK_SECONDS = 60;

    /** How long a delivery waits for its turn before it gives up. */
    public const int WAIT_SECONDS = 30;

    /** @var array<string, array<string, array{revision: string, file: string, ref: string|null, published_at: string}>> */
    private array $versions = [];

    /** @var array<string, Bundle> */
    private array $bundles = [];

    public function __construct(
        private readonly Filesystems $filesystems,
        private readonly Cache $cache,
        private readonly Config $config,
    ) {}

    /**
     * The delivered versions of a project, keyed by label.
     *
     * @return array<string, array{revision: string, file: string, ref: string|null, published_at: string}>
     */
    public function versions(string $project): array
    {
        if (isset($this->versions[$project])) {
            return $this->versions[$project];
        }

        $cached = $this->store()->get(self::versionsKey($project));

        if (! is_array($cached)) {
            $cached = $this->readVersions($this->disk(), $project);
            $this->store()->forever(self::versionsKey($project), $cached);
        }

        /** @var array<string, array{revision: string, file: string, ref: string|null, published_at: string}> $cached */
        return $this->versions[$project] = $cached;
    }

    /**
     * The current bundle of one delivered version, or null when the
     * version hasn't been delivered.
     */
    public function bundle(string $project, string $version): ?Bundle
    {
        $entry = $this->versions($project)[$version] ?? null;

        if ($entry === null) {
            return null;
        }

        $memo = $project.'|'.$version.'|'.$entry['revision'];

        if (isset($this->bundles[$memo])) {
            return $this->bundles[$memo];
        }

        $cached = $this->store()->get(self::bundleKey($project, $version));

        if (is_array($cached) && ($cached['revision'] ?? null) === $entry['revision'] && is_array($cached['files'] ?? null)) {
            /** @var array<string, string> $files */
            $files = $cached['files'];
            $bundle = new Bundle($project, $version, $files, $entry['revision'], $entry['ref']);
        } else {
            $payload = $this->disk()->get($entry['file']);

            if ($payload === null) {
                throw new InvalidArgumentException("The bundle of Index project [{$project}] {$version} is missing from the storage disk: deliver it again.");
            }

            $bundle = Bundle::decode($payload, $this->maxSize());

            // Plain arrays, because the cache store may refuse to unserialize objects.
            $this->store()->forever(self::bundleKey($project, $version), ['revision' => $bundle->revision, 'files' => $bundle->files]);
        }

        return $this->bundles[$memo] = $bundle;
    }

    /**
     * Stores a bundle as the current revision of its version. Writing the
     * same revision again only refreshes the caches.
     *
     * @param  string|null  $disk  Another disk than the configured one, as `index:publish --disk` writes
     */
    public function put(Bundle $bundle, ?string $disk = null): void
    {
        $filesystem = $this->disk($disk);

        $this->locked($bundle->project, function () use ($bundle, $filesystem): void {
            $versions = $this->readVersions($filesystem, $bundle->project);
            $previous = $versions[$bundle->version] ?? null;
            $file = $this->root($bundle->project).'/'.$bundle->version.'/'.$bundle->revision.'.bundle';

            $filesystem->put($file, $bundle->encode());

            $versions[$bundle->version] = [
                'revision' => $bundle->revision,
                'file' => $file,
                'ref' => $bundle->ref,
                'published_at' => (new DateTimeImmutable)->format(DateTimeInterface::ATOM),
            ];

            $this->writeVersions($filesystem, $bundle->project, $versions);

            if ($previous !== null && $previous['file'] !== $file) {
                $filesystem->delete($previous['file']);
            }
        });

        $this->forget($bundle->project, $bundle->version);
    }

    /**
     * Removes a delivered version.
     */
    public function remove(string $project, string $version): void
    {
        $filesystem = $this->disk();

        $this->locked($project, function () use ($project, $version, $filesystem): void {
            $versions = $this->readVersions($filesystem, $project);

            if (! isset($versions[$version])) {
                return;
            }

            $filesystem->deleteDirectory($this->root($project).'/'.$version);
            unset($versions[$version]);

            $this->writeVersions($filesystem, $project, $versions);
        });

        $this->forget($project, $version);
    }

    /**
     * Forgets the cached index and bundles of a project, or of one of its
     * versions, so the next request reads the storage disk again.
     */
    public function forget(string $project, ?string $version = null): void
    {
        $labels = $version !== null ? [$version] : array_keys($this->versions[$project] ?? $this->cachedVersions($project));

        foreach ($labels as $label) {
            $this->store()->forget(self::bundleKey($project, (string) $label));
        }

        $this->store()->forget(self::versionsKey($project));

        unset($this->versions[$project]);

        foreach (array_keys($this->bundles) as $memo) {
            if (str_starts_with($memo, $project.'|')) {
                unset($this->bundles[$memo]);
            }
        }
    }

    public function disk(?string $name = null): Filesystem
    {
        $name ??= $this->config->get('index.storage.disk');

        return $this->filesystems->disk(is_string($name) && $name !== '' ? $name : null);
    }

    /**
     * The largest bundle, in bytes, that this docs site reads or takes
     * from the webhook (`index.storage.max_bundle_size`).
     */
    public function maxSize(): int
    {
        $size = $this->config->get('index.storage.max_bundle_size');

        return is_numeric($size) && (int) $size > 0 ? (int) $size : Bundle::MAX_SIZE;
    }

    public static function versionsKey(string $project): string
    {
        return 'index:versions:'.$project;
    }

    public static function bundleKey(string $project, string $version): string
    {
        return 'index:bundle:'.$project.':'.$version;
    }

    public static function lockKey(string $project): string
    {
        return 'index:deliver:'.$project;
    }

    private function root(string $project): string
    {
        $path = $this->config->get('index.storage.path', 'index');

        return trim((is_string($path) ? $path : 'index').'/'.$project, '/');
    }

    /**
     * @return array<string, array{revision: string, file: string, ref: string|null, published_at: string}>
     */
    private function readVersions(Filesystem $filesystem, string $project): array
    {
        $json = $filesystem->get($this->root($project).'/versions.json');
        $data = is_string($json) ? json_decode($json, true) : null;
        $versions = [];

        foreach (is_array($data) ? $data : [] as $label => $entry) {
            if (is_array($entry) && is_string($entry['revision'] ?? null) && is_string($entry['file'] ?? null)) {
                $versions[(string) $label] = [
                    'revision' => $entry['revision'],
                    'file' => $entry['file'],
                    'ref' => is_string($entry['ref'] ?? null) ? $entry['ref'] : null,
                    'published_at' => is_string($entry['published_at'] ?? null) ? $entry['published_at'] : '',
                ];
            }
        }

        return $versions;
    }

    /**
     * @param  array<string, array{revision: string, file: string, ref: string|null, published_at: string}>  $versions
     */
    private function writeVersions(Filesystem $filesystem, string $project, array $versions): void
    {
        ksort($versions, SORT_STRING);

        $filesystem->put(
            $this->root($project).'/versions.json',
            json_encode($versions, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n",
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function cachedVersions(string $project): array
    {
        $cached = $this->store()->get(self::versionsKey($project));

        return is_array($cached) ? $cached : [];
    }

    /**
     * Deliveries of one project take turns, because each rewrites its
     * `versions.json`. One that waits longer than WAIT_SECONDS throws a
     * LockTimeoutException, and the webhook answers it with 503.
     */
    private function locked(string $project, callable $callback): void
    {
        $store = $this->store()->getStore();

        if (! $store instanceof LockProvider) {
            $callback();

            return;
        }

        $store->lock(self::lockKey($project), self::LOCK_SECONDS)->block(self::WAIT_SECONDS, $callback);
    }

    private function store(): Repository
    {
        $store = $this->config->get('index.cache.store');

        return $this->cache->store(is_string($store) && $store !== '' ? $store : null);
    }
}
