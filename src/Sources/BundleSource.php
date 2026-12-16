<?php

declare(strict_types=1);

namespace Onelegdev\Index\Sources;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

/**
 * One delivered version of a project, read from its bundle in memory. The
 * fingerprint is the bundle's revision, so nothing is read from the
 * storage disk to tell whether it changed.
 */
final readonly class BundleSource implements Source
{
    /**
     * @param  string  $prefix  The folder of the bundle this source is rooted at, without slashes
     */
    public function __construct(
        public Bundle $bundle,
        public string $prefix = '',
    ) {}

    public function files(): array
    {
        $files = [];
        $prefix = $this->prefix === '' ? '' : $this->prefix.'/';

        foreach (array_keys($this->bundle->files) as $path) {
            $path = (string) $path;

            if ($prefix === '' || str_starts_with($path, $prefix)) {
                $files[] = substr($path, strlen($prefix));
            }
        }

        sort($files, SORT_STRING);

        return $files;
    }

    public function exists(string $path): bool
    {
        return isset($this->bundle->files[$this->path($path)]);
    }

    public function get(string $path): string
    {
        return $this->bundle->files[$this->path($path)]
            ?? throw new RuntimeException("Docs file [{$path}] does not exist in {$this->bundle->project} {$this->bundle->version}.");
    }

    public function folder(string $path): self
    {
        return new self($this->bundle, trim($this->prefix.'/'.trim($path, '/'), '/'));
    }

    public function folders(): array
    {
        $folders = [];

        foreach ($this->files() as $file) {
            $name = strstr($file, '/', true);

            if ($name !== false && ! str_starts_with($name, '_') && ! str_starts_with($name, '.')) {
                $folders[$name] = true;
            }
        }

        $folders = array_map(strval(...), array_keys($folders));
        sort($folders, SORT_STRING);

        return $folders;
    }

    public function fingerprint(): string
    {
        return $this->bundle->revision.($this->prefix === '' ? '' : ':'.$this->prefix);
    }

    /**
     * Writes one of the bundle's folders to a local directory, once per
     * revision, so code in it can run: the examples of the version whose
     * package is installed. Returns the directory.
     */
    public function materialize(string $folder, string $directory): string
    {
        $directory = rtrim(str_replace('\\', '/', $directory), '/').'/'.$this->bundle->revision;
        $marker = $directory.'/.complete';

        if (is_file($marker)) {
            return $directory;
        }

        $files = new Filesystem;
        $source = $this->folder($folder);

        foreach ($source->files() as $file) {
            $files->ensureDirectoryExists(dirname($directory.'/'.$file));
            $files->put($directory.'/'.$file, $source->get($file));
        }

        $files->ensureDirectoryExists($directory);
        $files->put($marker, '');

        // Earlier revisions of this version are no longer served.
        foreach ($files->directories(dirname($directory)) as $earlier) {
            if (basename($earlier) !== $this->bundle->revision) {
                $files->deleteDirectory($earlier);
            }
        }

        return $directory;
    }

    private function path(string $path): string
    {
        $path = ltrim($path, '/');

        return $this->prefix === '' ? $path : $this->prefix.'/'.$path;
    }
}
