<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Cache;

use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * The cache store Rubric keeps everything in: `rubric.cache.store`, or the
 * app's default. The registry and the bundle store both resolve it here,
 * because a delivery's lock, its bundle and the manifests built from it
 * must all land in the same store. It is read on every call, so a scoped
 * instance always follows the current request's config.
 */
final class Store
{
    public static function resolve(Factory $cache, Config $config): Repository
    {
        $store = $config->get('rubric.cache.store');

        return $cache->store(is_string($store) && $store !== '' ? $store : null);
    }
}
