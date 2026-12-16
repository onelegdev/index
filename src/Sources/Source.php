<?php

declare(strict_types=1);

namespace Onelegdev\Index\Sources;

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
     * A value that changes whenever a file is added, removed or edited.
     */
    public function fingerprint(): string;
}
