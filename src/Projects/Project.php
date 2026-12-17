<?php

declare(strict_types=1);

namespace Onelegdev\Index\Projects;

use InvalidArgumentException;
use Onelegdev\Index\Sources\BundleStore;
use Onelegdev\Index\Sources\DiskSource;
use Onelegdev\Index\Sources\PathSource;
use Onelegdev\Index\Sources\Source;

/**
 * One documented product, as configured under `index.projects`.
 */
final readonly class Project
{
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
        $source = is_array($config['source'] ?? null) ? $config['source'] : [];
        $driver = $source['driver'] ?? 'path';

        if (! in_array($driver, ['path', 'git', 'disk'], true)) {
            throw new InvalidArgumentException('The source driver of Index project ['.$handle.'] must be path, git or disk.');
        }

        if ($driver === 'path' && ! is_string($source['path'] ?? null)) {
            throw new InvalidArgumentException("Index project [{$handle}] needs a source path.");
        }

        if ($driver === 'git' && (! is_string($source['url'] ?? null) || $source['url'] === '')) {
            throw new InvalidArgumentException("Index project [{$handle}] needs the [url] of its git repository.");
        }

        if ($driver !== 'path' && $store === null) {
            throw new InvalidArgumentException("Index project [{$handle}] is read from the storage disk, which needs a bundle store.");
        }

        $middleware = $config['middleware'] ?? ['web'];
        $versions = $config['versions'] ?? null;

        if ($versions !== null && ! is_array($versions) && $versions !== 'folders') {
            throw new InvalidArgumentException("The [versions] of Index project [{$handle}] must be null, 'folders', a list of folders or a map of versions to options.");
        }

        return new self(
            handle: $handle,
            title: self::string($config, 'title') ?? ucfirst($handle),
            prefix: self::prefix($handle, $config),
            source: $driver === 'path' && is_string($source['path'] ?? null)
                ? new PathSource($source['path'])
                : new DiskSource($store ?? throw new InvalidArgumentException('No bundle store.'), $handle),
            domain: self::domain($config),
            middleware: is_array($middleware) ? array_values(array_filter($middleware, is_string(...))) : ['web'],
            layout: self::string($config, 'layout'),
            kit: self::string($config, 'kit') ?? 'default',
            package: self::string($config, 'package'),
            // Docs that arrive from elsewhere run as PHP only when the app says so.
            trusted: (bool) ($config['trusted'] ?? $driver === 'path'),
            versions: $versions,
            default: self::string($config, 'default'),
            driver: $driver,
            repository: $driver === 'git' ? self::string($source, 'url') : null,
            repositoryPath: trim(self::string($source, 'path') ?? 'docs', '/'),
            // Only delivered docs arrive through the webhook.
            secret: $driver === 'path' ? null : self::string($source, 'secret'),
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
     * @param  array<array-key, mixed>  $config
     */
    private static function string(array $config, string $key): ?string
    {
        $value = $config[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
