<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

use Onelegdev\Rubric\Content\InvalidContent;
use Onelegdev\Rubric\Sources\Source;

/**
 * The examples, snippets and snapshots of one version of a project.
 *
 * Examples live in the version's `examples/` folder. Live examples are
 * reached through a view and Livewire namespace that Rubric registers for
 * the version; snapshots live in its `.snapshots/` folder.
 */
final readonly class ExampleRepository
{
    public const string FOLDER = 'examples';

    public const string SNAPSHOTS = '.snapshots';

    /**
     * @param  Source  $source  The version's docs root
     * @param  string  $namespace  The view and Livewire namespace of the version's examples
     * @param  string|null  $project  The project's handle, which a live playground needs to find its declaration again
     * @param  string|null  $version  The version's label; null when the project is unversioned
     */
    public function __construct(
        public Source $source,
        public ExampleMode $mode,
        public string $namespace,
        public ?string $project = null,
        public ?string $version = null,
    ) {}

    /**
     * @throws InvalidContent when the name is invalid or no such example exists
     */
    public function find(string $name): Example
    {
        if (preg_match('#^[A-Za-z0-9][\w-]*(/[A-Za-z0-9][\w-]*)*$#', $name) !== 1) {
            throw new InvalidContent("[{$name}] is not a valid example name. Name the file in the examples folder without its .blade.php extension.");
        }

        $file = self::FOLDER.'/'.$name.'.blade.php';

        if (! $this->source->exists($file)) {
            throw new InvalidContent("The example [{$name}] does not exist: add [{$file}] to the docs folder.");
        }

        return new Example($name, $file, $this->source->get($file));
    }

    /**
     * A playground declared in `examples/{name}.yaml`.
     *
     * @throws InvalidContent when the name is invalid, the file is missing or the declaration is invalid
     */
    public function playground(string $name): Playground
    {
        if (preg_match('#^[A-Za-z0-9][\w-]*(/[A-Za-z0-9][\w-]*)*$#', $name) !== 1) {
            throw new InvalidContent("[{$name}] is not a valid playground name. Name the file in the examples folder without its .yaml extension.");
        }

        $file = self::FOLDER.'/'.$name.'.yaml';

        if (! $this->source->exists($file)) {
            throw new InvalidContent("The playground [{$name}] does not exist: add [{$file}] to the docs folder.");
        }

        return Playground::parse($name, $this->source->get($file), $file);
    }

    /**
     * Every example in the version's `examples/` folder.
     *
     * @return list<Example>
     */
    public function all(): array
    {
        $examples = [];

        foreach ($this->source->files() as $file) {
            if (preg_match('#^'.self::FOLDER.'/(.+)\.blade\.php$#', $file, $match) === 1) {
                $examples[] = new Example($match[1], $file, $this->source->get($file));
            }
        }

        return $examples;
    }

    /**
     * A file imported as a snippet, by its path relative to the version's
     * docs root. Paths can't leave the docs root.
     *
     * @throws InvalidContent
     */
    public function file(string $path): string
    {
        $path = ltrim($path, '/');

        if ($path === '' || in_array('..', explode('/', str_replace('\\', '/', $path)), true)) {
            throw new InvalidContent("The snippet [{$path}] must be a path inside the docs folder.");
        }

        if (! $this->source->exists($path)) {
            throw new InvalidContent("The snippet [{$path}] does not exist in the docs folder.");
        }

        return $this->source->get($path);
    }

    /**
     * The Blade that renders an example live: a Livewire component tag for
     * a single-file component, otherwise an include of the view.
     */
    public function fragment(Example $example): string
    {
        $name = $this->namespace.'::'.$example->componentName();

        return $example->isLivewire()
            ? "<livewire:{$name} />"
            : "@include('{$name}')";
    }

    /**
     * The stored snapshot of an example or a `+live` block, when this
     * version shows snapshots and one was captured.
     */
    public function snapshot(string $key): ?string
    {
        if ($this->mode !== ExampleMode::Snapshot) {
            return null;
        }

        $file = self::snapshotPath($key);

        return $this->source->exists($file) ? $this->source->get($file) : null;
    }

    public function hasSnapshots(): bool
    {
        foreach ($this->source->files() as $file) {
            if (str_starts_with($file, self::SNAPSHOTS.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The snapshot key of a `+live` block: a hash of its code, so an edited
     * block shows its source until a new snapshot is taken.
     */
    public static function liveKey(string $code): string
    {
        return '_live/'.substr(hash('xxh128', trim($code)), 0, 16);
    }

    public static function snapshotPath(string $key): string
    {
        return self::SNAPSHOTS.'/'.$key.'.html';
    }

    /**
     * Turns rendered HTML into a static snapshot: Livewire's attributes and
     * markers are removed, so the snapshot never tries to reach a component.
     */
    public static function clean(string $html): string
    {
        $html = (string) preg_replace('/\s+wire:[\w.:-]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'))?/', '', $html);
        $html = (string) preg_replace('/<!--\[if (?:BLOCK|ENDBLOCK)\]><!\[endif\]-->/', '', $html);

        return trim($html)."\n";
    }
}
