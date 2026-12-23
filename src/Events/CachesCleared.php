<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Events;

use Onelegdev\Rubric\Projects\Project;

/**
 * Rubric forgot the cached docs of a project, or of one of its versions, so
 * their pages, Markdown, search index and manifest are read again. Every
 * way docs change without a deploy ends here: a stored bundle, a pull that
 * found a new commit or a removed version, a `clear` request (which
 * `rubric:publish --disk` sends), `rubric:snapshot` and `rubric:clear`.
 */
final readonly class CachesCleared
{
    public function __construct(
        public Project $project,
        /** The version label, or null for every version of the project. */
        public ?string $version = null,
    ) {}
}
