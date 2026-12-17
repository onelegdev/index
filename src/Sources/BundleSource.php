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
     * How long a staging folder may sit unfinished before another worker
     * takes it for the leftover of one that died, in seconds.
     */
    public const int STALE_STAGING = 3600;

    /**
     * Writes one of the bundle's folders to a local directory, once per
     * revision, so code in it can run: the examples of the version whose
     * package is installed. Returns the directory.
     *
     * Every request of a live version calls this, so workers race to write
     * a new revision. Each writes into a staging folder of its own and
     * renames it into place, which is atomic: the revision's directory is
     * either missing or complete, and once there it never changes. The
     * revision before the current one is kept, because requests that
     * started before the new revision arrived may still be reading it.
     */
    public function materialize(string $folder, string $directory): string
    {
        $parent = rtrim(str_replace('\\', '/', $directory), '/');
        $directory = $parent.'/'.$this->bundle->revision;
        $marker = $directory.'/.complete';

        if (is_file($marker)) {
            return $directory;
        }

        $files = new Filesystem;
        $source = $this->folder($folder);
        $staging = $parent.'/.staging-'.$this->bundle->revision.'-'.bin2hex(random_bytes(8));

        try {
            foreach ($source->files() as $file) {
                $files->ensureDirectoryExists(dirname($staging.'/'.$file));
                $files->put($staging.'/'.$file, $source->get($file));
            }

            $files->ensureDirectoryExists($staging);
            $files->put($staging.'/.complete', '');

            if (! $this->moveIntoPlace($files, $staging, $directory)) {
                throw new RuntimeException("Could not write the examples of {$this->bundle->project} {$this->bundle->version} to [{$directory}].");
            }
        } finally {
            if ($files->isDirectory($staging)) {
                $files->deleteDirectory($staging);
            }
        }

        $this->prune($files, $parent);

        return $directory;
    }

    /**
     * Renames a finished staging folder to the revision's directory. When
     * another worker got there first, its directory is as good as ours.
     * A directory without a marker is left from before writes were staged,
     * and may be partial, so it is moved aside and replaced.
     */
    private function moveIntoPlace(Filesystem $files, string $staging, string $directory): bool
    {
        if (@rename($staging, $directory)) {
            return true;
        }

        if (is_file($directory.'/.complete')) {
            return true;
        }

        if ($files->isDirectory($directory)) {
            $aside = dirname($directory).'/.staging-partial-'.bin2hex(random_bytes(8));

            if (@rename($directory, $aside)) {
                $files->deleteDirectory($aside);
            }

            return @rename($staging, $directory) || is_file($directory.'/.complete');
        }

        return false;
    }

    /**
     * Deletes revisions older than the current one and the one before it,
     * and staging folders that workers left behind when they died.
     */
    private function prune(Filesystem $files, string $parent): void
    {
        $revisions = [];

        // Finder, behind Filesystem::directories(), skips dot folders.
        foreach (scandir($parent) ?: [] as $name) {
            $path = $parent.'/'.$name;

            if ($name === '.' || $name === '..' || ! is_dir($path)) {
                continue;
            }

            if (str_starts_with($name, '.staging-')) {
                if (time() - (int) @filemtime($path) > self::STALE_STAGING) {
                    $files->deleteDirectory($path);
                }

                continue;
            }

            if ($name !== $this->bundle->revision) {
                $revisions[$path] = (int) @filemtime($path.'/.complete');
            }
        }

        arsort($revisions);

        foreach (array_slice(array_keys($revisions), 1) as $path) {
            $files->deleteDirectory($path);
        }
    }

    private function path(string $path): string
    {
        $path = ltrim($path, '/');

        return $this->prefix === '' ? $path : $this->prefix.'/'.$path;
    }
}
