<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Sources;

use Closure;
use InvalidArgumentException;

/**
 * The files of one delivered version, read only when they're asked for.
 * The bundle store hands these out, so a request for a cached page reads
 * no file at all, and one that renders reads only the files it needs,
 * rather than the whole bundle.
 */
final class BundleFiles
{
    /** @var array<string, true>|null */
    private ?array $paths = null;

    /**
     * @param  Closure(): list<string>  $list  Every path in the bundle
     * @param  Closure(string): ?string  $read  The contents of one path, or null when it isn't in the bundle
     */
    public function __construct(
        public readonly string $project,
        public readonly string $version,
        public readonly string $revision,
        private readonly Closure $list,
        private readonly Closure $read,
    ) {}

    /**
     * The files of a bundle that is already in memory.
     */
    public static function of(Bundle $bundle): self
    {
        return new self(
            $bundle->project,
            $bundle->version ?? throw new InvalidArgumentException('A bundle of version folders has no files of one version: split it first.'),
            $bundle->revision,
            fn (): array => array_map(strval(...), array_keys($bundle->files)),
            fn (string $path): ?string => $bundle->files[$path] ?? null,
        );
    }

    /**
     * @return list<string>
     */
    public function paths(): array
    {
        return array_map(strval(...), array_keys($this->index()));
    }

    public function has(string $path): bool
    {
        return isset($this->index()[$path]);
    }

    public function get(string $path): ?string
    {
        return $this->has($path) ? ($this->read)($path) : null;
    }

    /**
     * @return array<string, true>
     */
    private function index(): array
    {
        return $this->paths ??= array_fill_keys(($this->list)(), true);
    }
}
