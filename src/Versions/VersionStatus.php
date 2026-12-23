<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Versions;

/**
 * The role a version plays within its project, which decides its banner,
 * its place in the version menu and whether search engines index it.
 */
enum VersionStatus: string
{
    /** The default version, served at unversioned URLs. */
    case Latest = 'latest';

    /** The highest version above latest, also served at the next alias. */
    case Next = 'next';

    /** Another pre-release above latest, listed under Pre-releases. */
    case PreRelease = 'pre-release';

    /** An older version that still gets fixes. */
    case Maintained = 'maintained';

    /** An older version that no longer gets fixes, kept out of search engines. */
    case Unmaintained = 'unmaintained';

    /**
     * The statuses an author may declare for a version. The others follow
     * from the order of the versions.
     *
     * @return list<string>
     */
    public static function declarable(): array
    {
        return [self::Maintained->value, self::Unmaintained->value];
    }

    public function hasBanner(): bool
    {
        return $this !== self::Latest;
    }

    public function isIndexable(): bool
    {
        return $this !== self::Unmaintained;
    }
}
