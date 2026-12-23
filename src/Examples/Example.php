<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

/**
 * One file in a version's `examples/` folder: a Blade view, or a Livewire
 * single-file component.
 */
final readonly class Example
{
    /**
     * @param  string  $name  The file name without `.blade.php`, e.g. `counter` or `forms/input`
     * @param  string  $file  Path relative to the version's docs root
     */
    public function __construct(
        public string $name,
        public string $file,
        public string $contents,
    ) {}

    /**
     * Whether the file is a Livewire single-file component: it opens with a
     * PHP block that returns `new class`.
     */
    public function isLivewire(): bool
    {
        return preg_match('/^\s*<\?php\b.*?\bnew\s+(?:#\[.*?\]\s*)*class\b/s', $this->contents) === 1;
    }

    /**
     * The source shown beside the example: a region, or the whole file.
     */
    public function source(?string $region = null): string
    {
        return Region::extract($this->contents, $region, $this->file);
    }

    /**
     * The view and Livewire component name inside the version's namespace.
     */
    public function componentName(): string
    {
        return str_replace('/', '.', $this->name);
    }
}
