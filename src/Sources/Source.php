<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Sources;

/**
 * Where a project's docs are read from. Paths are relative to the docs
 * root and always use forward slashes.
 */
interface Source
{
    /**
     * Every file under the docs root, sorted by path.
     *
     * @return list<string>
     */
    public function files(): array;

    public function exists(string $path): bool;

    public function get(string $path): string;

    /**
     * The same source, rooted at one of its folders.
     */
    public function folder(string $path): self;

    /**
     * Names of the folders directly below the docs root, sorted, without
     * hidden folders that start with `_` or `.`.
     *
     * @return list<string>
     */
    public function folders(): array;

    /**
     * A value that changes whenever a file is added, removed or edited.
     */
    public function fingerprint(): string;
}
