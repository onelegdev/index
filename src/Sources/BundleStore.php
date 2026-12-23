<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Sources;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Factory as Cache;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use InvalidArgumentException;
use Onelegdev\Rubric\Cache\Chunked;
use Onelegdev\Rubric\Cache\Store;

/**
 * Delivered docs on the storage disk: one bundle file per version and a
 * `versions.json` that names the current revision of each.
 *
 *     rubric/widgets/versions.json
 *     rubric/widgets/2.x/{revision}.bundle
 *
 * A new revision is written next to the old one before `versions.json`
 * points at it, so readers never see half a version. The index and the
 * bundles are kept in Laravel's cache store, so the disk, which may be a
 * bucket, is read once per revision rather than on every request.
 *
 * A bundle is cached as a list of its files and one entry per file, split
 * into chunks of Chunked::CHUNK_BYTES, never as one entry. Stores limit
 * the size of an entry (memcached to 1 MB, DynamoDB to 400 KB) and refuse
 * a larger one without an error, which would leave every request reading
 * the disk. A request also reads only the files it needs.
 *
 * Every chunk is valid UTF-8, because the database store keeps entries in
 * a text column and DynamoDB as strings, and both refuse other bytes. Text
 * is split between characters; any other file, such as an image, is cached
 * as base64.
 */
final class BundleStore
{
    /** Bytes of a file that isn't UTF-8 in one chunk: their base64 fills Chunked::CHUNK_BYTES. */
    private const int BINARY_BYTES = Chunked::CHUNK_BYTES / 4 * 3;

    /** How long one delivery may hold its project's lock. */
    public const int LOCK_SECONDS = 60;

    /** How long a delivery waits for its turn before it gives up. */
    public const int WAIT_SECONDS = 30;

    /** @var array<string, array<string, array{revision: string, file: string, ref: string|null, published_at: string, folders: bool, options: array<string, mixed>}>> */
    private array $versions = [];

    /** @var array<string, Bundle> */
    private array $bundles = [];

    /** @var array<string, array<string, int>> */
    private array $chunks = [];

    public function __construct(
        private readonly Filesystems $filesystems,
        private readonly Cache $cache,
        private readonly Config $config,
    ) {}

    /**
     * The delivered versions of a project, keyed by label.
     *
     * @return array<string, array{revision: string, file: string, ref: string|null, published_at: string, folders: bool, options: array<string, mixed>}>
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

        /** @var array<string, array{revision: string, file: string, ref: string|null, published_at: string, folders: bool, options: array<string, mixed>}> $cached */
        return $this->versions[$project] = $cached;
    }

    /**
     * The files of one delivered version, or null when the version hasn't
     * been delivered. Nothing is read until a file or the list of files is
     * asked for, and then only from the cache store, unless it lost them.
     */
    public function files(string $project, string $version): ?BundleFiles
    {
        $entry = $this->versions($project)[$version] ?? null;

        if ($entry === null) {
            return null;
        }

        $revision = $entry['revision'];

        return new BundleFiles(
            $project,
            $version,
            $revision,
            fn (): array => array_map(strval(...), array_keys($this->chunks($project, $version, $revision))),
            fn (string $path): ?string => $this->read($project, $version, $revision, $path),
        );
    }

    /**
     * The current bundle of one delivered version, read whole from the
     * storage disk once per request, or null when the version hasn't been
     * delivered. Reading it caches its files for later requests.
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

        $payload = $this->disk()->get($entry['file']);

        if ($payload === null) {
            throw new InvalidArgumentException("The bundle of Rubric project [{$project}] {$version} is missing from the storage disk: deliver it again.");
        }

        $bundle = Bundle::decode($payload, $this->maxSize());

        $this->cache($bundle);

        return $this->bundles[$memo] = $bundle;
    }

    /**
     * Stores a bundle as the current revision of its version. Writing the
     * same revision again only refreshes the caches.
     *
     * A folder bundle replaces every delivered version of its project with
     * its own versions, so a version whose folder was deleted is removed.
     * A version that didn't change keeps its revision and its file.
     *
     * A project keeps one layout. A bundle of one version is refused by a
     * project whose versions came as folders, and the reverse. A bundle of
     * one version whose docs.yaml declares version folders is refused too,
     * whether it was uploaded or pulled: otherwise its folders would be
     * served as sections of one version.
     *
     * @param  string|null  $disk  Another disk than the configured one, as `rubric:publish --disk` writes
     *
     * @throws InvalidArgumentException when the bundle declares version folders, or its layout isn't the project's
     */
    public function put(Bundle $bundle, ?string $disk = null): void
    {
        if (! $bundle->isFolders() && $bundle->declaresVersions()) {
            throw new InvalidArgumentException("The bundle of Rubric project [{$bundle->project}] {$bundle->version} declares its versions as folders in [docs.yaml], and a delivered version can't hold other versions. Publish every folder at once with rubric:publish, or deliver each version from its own branch.");
        }

        $filesystem = $this->disk($disk);

        $this->locked($bundle->project, function () use ($bundle, $filesystem): void {
            $versions = $this->readVersions($filesystem, $bundle->project);
            $this->assertLayout($bundle, $versions);

            $previous = $versions;
            $published = (new DateTimeImmutable)->format(DateTimeInterface::ATOM);

            if ($bundle->isFolders()) {
                $versions = [];
            }

            foreach ($bundle->split() as $label => $part) {
                $file = $this->root($bundle->project).'/'.$label.'/'.$part->revision.'.bundle';

                if (! $bundle->isFolders() || ($previous[$label]['file'] ?? null) !== $file) {
                    $filesystem->put($file, $part->encode());
                }

                $versions[$label] = [
                    'revision' => $part->revision,
                    'file' => $file,
                    'ref' => $part->ref,
                    'published_at' => $published,
                    'folders' => $bundle->isFolders(),
                    'options' => $bundle->versions[$label] ?? [],
                ];
            }

            $this->writeVersions($filesystem, $bundle->project, $versions);

            foreach ($previous as $label => $entry) {
                if (! isset($versions[$label])) {
                    $filesystem->deleteDirectory($this->root($bundle->project).'/'.$label);
                } elseif ($entry['file'] !== $versions[$label]['file']) {
                    $filesystem->delete($entry['file']);
                }
            }
        });

        $this->forget($bundle->project, $bundle->version);
    }

    /**
     * @param  array<string, array{revision: string, file: string, ref: string|null, published_at: string, folders: bool, options: array<string, mixed>}>  $versions
     */
    private function assertLayout(Bundle $bundle, array $versions): void
    {
        foreach ($versions as $label => $entry) {
            if ($entry['folders'] === $bundle->isFolders()) {
                continue;
            }

            $where = $this->root($bundle->project);

            throw new InvalidArgumentException($bundle->isFolders()
                ? "Rubric project [{$bundle->project}] receives each version from its own branch, such as {$label}, so it can't take a bundle of version folders. A project keeps one layout: to change it, delete [{$where}] from the storage disk first."
                : "Rubric project [{$bundle->project}] receives all its versions at once, as folders, so it can't take {$bundle->version} on its own. A project keeps one layout: to change it, delete [{$where}] from the storage disk first.");
        }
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
            $label = (string) $label;
            $cached = $this->cachedChunks($project, $label);

            if ($cached !== null) {
                $this->store()->deleteMultiple(self::chunkKeys($project, $label, $cached['revision'], $cached['chunks']));
            }

            Chunked::forget($this->store(), self::bundleKey($project, $label));
        }

        $this->store()->forget(self::versionsKey($project));

        unset($this->versions[$project]);

        $this->bundles = array_filter($this->bundles, fn (string $memo): bool => ! str_starts_with($memo, $project.'|'), ARRAY_FILTER_USE_KEY);
        $this->chunks = array_filter($this->chunks, fn (string $memo): bool => ! str_starts_with($memo, $project.'|'), ARRAY_FILTER_USE_KEY);
    }

    public function disk(?string $name = null): Filesystem
    {
        $name ??= $this->config->get('rubric.storage.disk');

        return $this->filesystems->disk(is_string($name) && $name !== '' ? $name : null);
    }

    /**
     * The largest bundle, in bytes, that this docs site reads or takes
     * from the webhook (`rubric.storage.max_bundle_size`).
     */
    public function maxSize(): int
    {
        $size = $this->config->get('rubric.storage.max_bundle_size');

        return is_numeric($size) && (int) $size > 0 ? (int) $size : Bundle::MAX_SIZE;
    }

    public static function versionsKey(string $project): string
    {
        return 'rubric:versions:'.$project;
    }

    public static function bundleKey(string $project, string $version): string
    {
        return 'rubric:bundle:'.$project.':'.$version;
    }

    /**
     * Where one chunk of one file of a revision is cached. The revision is
     * part of the key, so chunks of different revisions never mix.
     */
    public static function chunkKey(string $project, string $version, string $revision, string $path, int $chunk): string
    {
        return self::bundleKey($project, $version).':'.$revision.':'.hash('xxh128', $path).':'.$chunk;
    }

    public static function lockKey(string $project): string
    {
        return 'rubric:deliver:'.$project;
    }

    private function root(string $project): string
    {
        $path = $this->config->get('rubric.storage.path', 'rubric');

        return trim((is_string($path) ? $path : 'rubric').'/'.$project, '/');
    }

    /**
     * @return array<string, array{revision: string, file: string, ref: string|null, published_at: string, folders: bool, options: array<string, mixed>}>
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
                    'folders' => ($entry['folders'] ?? false) === true,
                    'options' => is_array($entry['options'] ?? null) ? array_combine(array_map(strval(...), array_keys($entry['options'])), $entry['options']) : [],
                ];
            }
        }

        return $versions;
    }

    /**
     * @param  array<string, array{revision: string, file: string, ref: string|null, published_at: string, folders: bool, options: array<string, mixed>}>  $versions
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
     * How many chunks each file of a revision has, from the cache store,
     * or from the storage disk when the store has lost the list.
     *
     * @return array<string, int>
     */
    private function chunks(string $project, string $version, string $revision): array
    {
        $memo = $project.'|'.$version.'|'.$revision;

        if (isset($this->chunks[$memo])) {
            return $this->chunks[$memo];
        }

        $cached = $this->cachedChunks($project, $version);

        if ($cached !== null && $cached['revision'] === $revision) {
            return $this->chunks[$memo] = $cached['chunks'];
        }

        $this->bundle($project, $version);

        return $this->chunks[$memo] ?? [];
    }

    /**
     * One file of a revision, joined from its chunks. When the store has
     * evicted any of them, the bundle is read from the disk again, which
     * caches them anew.
     */
    private function read(string $project, string $version, string $revision, string $path): ?string
    {
        $count = $this->chunks($project, $version, $revision)[$path] ?? null;

        if ($count === null) {
            return null;
        }

        $memo = $project.'|'.$version.'|'.$revision;

        if (! isset($this->bundles[$memo])) {
            $keys = self::chunkKeys($project, $version, $revision, [$path => $count]);
            $values = $this->store()->many($keys);
            $contents = '';

            foreach ($keys as $key) {
                $piece = self::decode($values[$key] ?? null);

                if ($piece === null) {
                    return $this->bundle($project, $version)?->files[$path] ?? null;
                }

                $contents .= $piece;
            }

            return $contents;
        }

        return $this->bundles[$memo]->files[$path] ?? null;
    }

    /**
     * Caches a bundle's files in chunks, then the list of them, so a list
     * in the store always has its chunks written before it.
     */
    private function cache(Bundle $bundle): void
    {
        $version = $bundle->version ?? throw new InvalidArgumentException("The storage disk holds a bundle of version folders for Rubric project [{$bundle->project}] where one version belongs: deliver it again.");
        $chunks = [];
        $batch = [];
        $size = 0;

        foreach ($bundle->files as $path => $contents) {
            $path = (string) $path;
            $pieces = self::encode($contents);
            $chunks[$path] = count($pieces);

            foreach ($pieces as $chunk => $piece) {
                $batch[self::chunkKey($bundle->project, $version, $bundle->revision, $path, $chunk)] = $piece;
                $size += strlen(is_string($piece) ? $piece : $piece['base64']);

                if ($size >= 4 * Chunked::CHUNK_BYTES) {
                    $this->store()->putMany($batch);
                    $batch = [];
                    $size = 0;
                }
            }
        }

        if ($batch !== []) {
            $this->store()->putMany($batch);
        }

        // Plain arrays, because the cache store may refuse to unserialize objects.
        Chunked::put($this->store(), self::bundleKey($bundle->project, $version), ['revision' => $bundle->revision, 'chunks' => $chunks]);

        $this->chunks[$bundle->project.'|'.$version.'|'.$bundle->revision] = $chunks;
    }

    /**
     * A file's chunks as the cache store keeps them: pieces of text that
     * each end between characters, or, for a file that isn't UTF-8, the
     * base64 of each piece, so every chunk is valid UTF-8 and decodes alone.
     *
     * @return non-empty-list<string|array{base64: string}>
     */
    private static function encode(string $contents): array
    {
        // An empty file is one empty chunk, as with Chunked::split().
        if ($contents === '' || mb_check_encoding($contents, 'UTF-8')) {
            return Chunked::split($contents);
        }

        return array_map(fn (string $piece): array => ['base64' => base64_encode($piece)], str_split($contents, self::BINARY_BYTES));
    }

    /**
     * One cached chunk of a file, or null when the store has lost it.
     */
    private static function decode(mixed $chunk): ?string
    {
        if (is_string($chunk)) {
            return $chunk;
        }

        $bytes = is_array($chunk) && is_string($chunk['base64'] ?? null) ? base64_decode($chunk['base64'], true) : false;

        return $bytes === false ? null : $bytes;
    }

    /**
     * The cached list of a version's files and their chunks, if the store
     * has one. A whole bundle cached before files were chunked counts as
     * none, and is replaced when it is next read.
     *
     * @return array{revision: string, chunks: array<string, int>}|null
     */
    private function cachedChunks(string $project, string $version): ?array
    {
        $cached = Chunked::get($this->store(), self::bundleKey($project, $version));

        if (! is_array($cached) || ! is_string($cached['revision'] ?? null) || ! is_array($cached['chunks'] ?? null)) {
            return null;
        }

        $chunks = [];

        foreach ($cached['chunks'] as $path => $count) {
            if (! is_int($count) || $count < 1) {
                return null;
            }

            $chunks[(string) $path] = $count;
        }

        return ['revision' => $cached['revision'], 'chunks' => $chunks];
    }

    /**
     * @param  array<string, int>  $chunks
     * @return list<string>
     */
    private static function chunkKeys(string $project, string $version, string $revision, array $chunks): array
    {
        $keys = [];

        foreach ($chunks as $path => $count) {
            for ($chunk = 0; $chunk < $count; $chunk++) {
                $keys[] = self::chunkKey($project, $version, $revision, (string) $path, $chunk);
            }
        }

        return $keys;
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
        return Store::resolve($this->cache, $this->config);
    }
}
