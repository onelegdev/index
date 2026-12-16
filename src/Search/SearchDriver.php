<?php

declare(strict_types=1);

namespace Onelegdev\Index\Search;

use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Versions\Version;

/**
 * Finds sections of one version of a project. Set `index.search.driver`
 * to `local` or to the class of your own driver.
 */
interface SearchDriver
{
    /**
     * @param  Version|null  $version  Null for an unversioned project
     * @return list<SearchResult> Best match first
     */
    public function search(Project $project, ?Version $version, string $query, int $limit = 10): array;
}
