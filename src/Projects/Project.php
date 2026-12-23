<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Projects;

use InvalidArgumentException;
use Onelegdev\Rubric\Sources\BundleStore;
use Onelegdev\Rubric\Sources\DiskSource;
use Onelegdev\Rubric\Sources\PathSource;
use Onelegdev\Rubric\Sources\Source;

/**
 * One documented product, as configured under `rubric.projects`.
 */
final readonly class Project
{
    /** The keys a project's config may set. */
    public const array KEYS = ['title', 'domain', 'prefix', 'middleware', 'layout', 'kit', 'package', 'trusted', 'source', 'versions', 'default'];

    /** The keys each driver's `source` may set. */
    public const array SOURCE_KEYS = [
        'path' => ['driver', 'path'],
        'git' => ['driver', 'url', 'path', 'secret'],
        'disk' => ['driver', 'secret'],
    ];

    /**
     * @param  list<string>  $middleware
     * @param  string|array<array-key, mixed>|null  $versions  null (unversioned, unless the docs root's docs.yaml
     *                                                         declares versions), 'folders', a list of folders or
     *                                                         a map of labels to options
     * @param  string|null  $default  The version served at unversioned URLs; the highest stable one when null
     * @param  string  $driver  path, git or disk; git and disk projects are read from the storage disk
     * @param  string|null  $repository  The git URL a git project is pulled from
     * @param  string  $repositoryPath  The docs folder inside that repository
     * @param  string|null  $secret  The project's own webhook secret; the global one signs for it when null
     */
    public function __construct(
        public string $handle,
        public string $title,
        public string $prefix,
        public Source $source,
        public ?string $domain = null,
        public array $middleware = ['web'],
        public ?string $layout = null,
        public string $kit = 'default',
        public ?string $package = null,
        public bool $trusted = true,
        public string|array|null $versions = null,
        public ?string $default = null,
        public string $driver = 'path',
        public ?string $repository = null,
        public string $repositoryPath = 'docs',
        public ?string $secret = null,
    ) {}

    /**
     * Whether the docs are delivered to the storage disk, by push or pull,
     * rather than read from a folder of this app.
     */
    public function isDelivered(): bool
    {
        return $this->driver !== 'path';
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @param  BundleStore|null  $store  Where git and disk projects are delivered to
     */
    public static function fromConfig(string $handle, array $config, ?BundleStore $store = null): self
    {
        // A misspelled key would otherwise do nothing, silently: `trust`
        // leaves a project untrusted, and a misspelled `secret` lets the
        // global secret sign for it.
        self::assertKnown($config, self::KEYS, "Rubric project [{$handle}]");

        if (isset($config['source']) && ! is_array($config['source'])) {
            throw new InvalidArgumentException("The [source] of Rubric project [{$handle}] must be an array with a [driver].");
        }

        $source = $config['source'] ?? [];
        $driver = $source['driver'] ?? 'path';

        if (! is_string($driver) || ! isset(self::SOURCE_KEYS[$driver])) {
            throw new InvalidArgumentException('The source driver of Rubric project ['.$handle.'] must be path, git or disk.');
        }

        self::assertKnown($source, self::SOURCE_KEYS[$driver], "the {$driver} source of Rubric project [{$handle}]");

        if ($driver === 'path' && ! is_string($source['path'] ?? null)) {
            throw new InvalidArgumentException("Rubric project [{$handle}] needs a source path.");
        }

        if ($driver === 'git' && (! is_string($source['url'] ?? null) || $source['url'] === '')) {
            throw new InvalidArgumentException("Rubric project [{$handle}] needs the [url] of its git repository.");
        }

        if ($driver !== 'path' && $store === null) {
            throw new InvalidArgumentException("Rubric project [{$handle}] is read from the storage disk, which needs a bundle store.");
        }

        $versions = $config['versions'] ?? null;

        if ($versions !== null && ! is_array($versions) && $versions !== 'folders') {
            throw new InvalidArgumentException("The [versions] of Rubric project [{$handle}] must be null, 'folders', a list of folders or a map of versions to options.");
        }

        // A delivered project's versions come with each bundle or ref. Version
        // folders are declared in the package's docs.yaml, not here.
        if ($driver !== 'path' && ($versions === 'folders' || (is_array($versions) && $versions !== [] && array_is_list($versions)))) {
            throw new InvalidArgumentException("The [versions] of Rubric project [{$handle}] must map labels to options, because its versions come with the delivery. If the package keeps each version in a folder, list the folders under [versions] in its docs.yaml and deliver them with rubric:publish.");
        }

        if (isset($config['prefix']) && ! is_string($config['prefix'])) {
            throw new InvalidArgumentException("The [prefix] option of Rubric project [{$handle}] must be a string.");
        }

        $trusted = $config['trusted'] ?? null;

        if ($trusted !== null && ! is_bool($trusted)) {
            throw new InvalidArgumentException("The [trusted] option of Rubric project [{$handle}] must be true or false.");
        }

        return new self(
            handle: $handle,
            title: self::string($config, 'title', $handle) ?? ucfirst($handle),
            prefix: self::prefix($handle, $config),
            source: $driver === 'path' && is_string($source['path'] ?? null)
                ? new PathSource($source['path'])
                : new DiskSource($store ?? throw new InvalidArgumentException('No bundle store.'), $handle),
            domain: self::string($config, 'domain', $handle),
            middleware: self::middleware($config, $handle),
            layout: self::string($config, 'layout', $handle),
            kit: self::string($config, 'kit', $handle) ?? 'default',
            package: self::string($config, 'package', $handle),
            // Docs that arrive from elsewhere run as PHP only when the app says so.
            trusted: $trusted ?? $driver === 'path',
            versions: $versions,
            default: self::string($config, 'default', $handle),
            driver: $driver,
            repository: $driver === 'git' ? self::string($source, 'url', $handle) : null,
            repositoryPath: trim(self::string($source, 'path', $handle) ?? 'docs', '/'),
            // Only delivered docs arrive through the webhook.
            secret: $driver === 'path' ? null : self::string($source, 'secret', $handle),
        );
    }

    /**
     * The path the project's routes sit under, read from its config without
     * validating anything else.
     *
     * @param  array<array-key, mixed>  $config
     */
    public static function prefix(string $handle, array $config): string
    {
        return trim(is_string($config['prefix'] ?? null) ? $config['prefix'] : 'docs/'.$handle, '/');
    }

    /**
     * The domain the project's routes answer on, read from its config
     * without validating anything else.
     *
     * @param  array<array-key, mixed>  $config
     */
    public static function domain(array $config): ?string
    {
        return self::string($config, 'domain');
    }

    /**
     * A string option, or null when it is unset or empty, as an unset
     * environment variable leaves it. Without a handle, other types read as
     * null, for prefix() and domain(), which validate nothing.
     *
     * @param  array<array-key, mixed>  $config
     */
    private static function string(array $config, string $key, ?string $handle = null): ?string
    {
        $value = $config[$key] ?? null;

        if ($handle !== null && $value !== null && ! is_string($value)) {
            throw new InvalidArgumentException("The [{$key}] option of Rubric project [{$handle}] must be a string.");
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return list<string>
     */
    private static function middleware(array $config, string $handle): array
    {
        $middleware = $config['middleware'] ?? ['web'];

        // Dropping a value that isn't a name would also drop, say, the
        // `auth` that keeps private docs private.
        if (! is_array($middleware) || ! array_is_list($middleware) || array_filter($middleware, fn (mixed $name): bool => ! is_string($name)) !== []) {
            throw new InvalidArgumentException("The [middleware] of Rubric project [{$handle}] must be a list of middleware names, such as ['web'].");
        }

        /** @var list<string> $middleware */
        return $middleware;
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @param  list<string>  $known
     */
    private static function assertKnown(array $config, array $known, string $where): void
    {
        foreach (array_keys($config) as $key) {
            if (! in_array($key, $known, true)) {
                throw new InvalidArgumentException("Unknown key [{$key}] in {$where}. Known keys: ".implode(', ', $known).'.');
            }
        }
    }
}
