<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

use Onelegdev\Index\Versions\Version;

/**
 * Where a path below a project's prefix points: a version and the slug of
 * a page in it.
 */
final readonly class Location
{
    /**
     * @param  Version|null  $version  Null for an unversioned project
     * @param  bool  $aliased  Whether the path named the version by an alias such as `next`, which redirects
     */
    public function __construct(
        public ?Version $version,
        public string $slug,
        public bool $aliased = false,
    ) {}
}
