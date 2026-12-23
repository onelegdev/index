<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Sources;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Docs read from a folder on the local filesystem.
 */
final readonly class PathSource implements Source
{
    public string $root;

    public function __construct(string $root)
    {
        $this->root = rtrim(str_replace('\\', '/', $root), '/');
    }

    public function files(): array
    {
        if (! is_dir($this->root)) {
            return [];
        }

        $files = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($this->root) + 1);
            }
        }

        sort($files, SORT_STRING);

        return $files;
    }

    public function exists(string $path): bool
    {
        return is_file($this->path($path));
    }

    public function get(string $path): string
    {
        $contents = $this->exists($path) ? file_get_contents($this->path($path)) : false;

        if ($contents === false) {
            throw new RuntimeException("Docs file [{$path}] does not exist in [{$this->root}].");
        }

        return $contents;
    }

    public function folder(string $path): self
    {
        return new self($this->root.'/'.trim($path, '/'));
    }

    public function folders(): array
    {
        $folders = [];

        foreach (glob($this->root.'/*', GLOB_ONLYDIR) ?: [] as $folder) {
            $name = basename($folder);

            if (! str_starts_with($name, '_') && ! str_starts_with($name, '.')) {
                $folders[] = $name;
            }
        }

        sort($folders, SORT_STRING);

        return $folders;
    }

    public function fingerprint(): string
    {
        clearstatcache();

        $parts = [];

        foreach ($this->files() as $file) {
            $path = $this->path($file);
            $parts[] = $file.':'.filemtime($path).':'.filesize($path);
        }

        return hash('xxh128', implode("\n", $parts));
    }

    private function path(string $path): string
    {
        return $this->root.'/'.ltrim($path, '/');
    }
}
