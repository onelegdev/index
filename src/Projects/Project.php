<?php

declare(strict_types=1);

namespace Onelegdev\Index\Projects;

use InvalidArgumentException;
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
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     */
    public static function fromConfig(string $handle, array $config): self
    {
        $source = is_array($config['source'] ?? null) ? $config['source'] : [];
        $driver = $source['driver'] ?? 'path';

        if ($driver !== 'path') {
            throw new InvalidArgumentException("The [{$driver}] source driver of Index project [{$handle}] is not supported yet.");
        }

        if (! is_string($source['path'] ?? null)) {
            throw new InvalidArgumentException("Index project [{$handle}] needs a source path.");
        }

        $middleware = $config['middleware'] ?? ['web'];
        $versions = $config['versions'] ?? null;

        if ($versions !== null && ! is_array($versions) && $versions !== 'folders') {
            throw new InvalidArgumentException("The [versions] of Index project [{$handle}] must be null, 'folders', a list of folders or a map of versions to options.");
        }

        return new self(
            handle: $handle,
            title: self::string($config, 'title') ?? ucfirst($handle),
            prefix: trim(is_string($config['prefix'] ?? null) ? $config['prefix'] : 'docs/'.$handle, '/'),
            source: new PathSource($source['path']),
            domain: self::string($config, 'domain'),
            middleware: is_array($middleware) ? array_values(array_filter($middleware, is_string(...))) : ['web'],
            layout: self::string($config, 'layout'),
            kit: self::string($config, 'kit') ?? 'default',
            package: self::string($config, 'package'),
            trusted: (bool) ($config['trusted'] ?? true),
            versions: $versions,
            default: self::string($config, 'default'),
        );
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
