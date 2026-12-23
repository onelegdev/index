<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Sources;

use RuntimeException;

/**
 * The root of a project whose docs are delivered to the storage disk, by
 * `rubric:publish` or `rubric:pull`. Each top-level folder is a delivered
 * version, read from its bundle; the root itself holds no files.
 */
final readonly class DiskSource implements Source
{
    public function __construct(
        public BundleStore $store,
        public string $project,
    ) {}

    public function files(): array
    {
        return [];
    }

    public function exists(string $path): bool
    {
        return false;
    }

    public function get(string $path): string
    {
        throw new RuntimeException("Docs file [{$path}] does not exist: Rubric project [{$this->project}] keeps its files in delivered versions.");
    }

    /**
     * The delivered version with this label, or an empty folder when it
     * hasn't been delivered.
     */
    public function folder(string $path): Source
    {
        $files = $this->store->files($this->project, trim($path, '/'));

        return $files === null ? new self($this->store, $this->project) : new BundleSource($files);
    }

    /**
     * The labels of the delivered versions.
     */
    public function folders(): array
    {
        $labels = array_map(strval(...), array_keys($this->store->versions($this->project)));
        sort($labels, SORT_STRING);

        return $labels;
    }

    public function fingerprint(): string
    {
        return hash('xxh128', serialize(array_map(
            fn (array $entry): string => $entry['revision'],
            $this->store->versions($this->project),
        )));
    }
}
