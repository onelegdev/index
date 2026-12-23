<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Search\Indexer;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'rubric:cache')]
final class CacheCommand extends Command
{
    protected $signature = 'rubric:cache';

    protected $description = 'Build the manifest and search index of every version of every project and drop rendered pages; runs as part of optimize';

    public function handle(Rubric $rubric, Indexer $indexer): int
    {
        $failed = false;
        $built = 0;

        foreach ($rubric->invalidProjects() as $invalid) {
            $this->components->error("[{$invalid->handle}] {$invalid->getMessage()}");
            $failed = true;
        }

        // A deploy may change views, kits or config, which rendered pages depend on.
        $rubric->flushPages();

        foreach ($rubric->projects() as $project) {
            try {
                $versions = $rubric->versions($project);

                foreach ($versions->isVersioned() ? $versions->all() : [null] as $version) {
                    $rubric->recordFingerprint($project, $version);
                    $rubric->manifest($project, $version);
                    $indexer->build($project, $version);
                    $built++;
                }
            } catch (Throwable $e) {
                $this->components->error("[{$project->handle}] {$e->getMessage()}");
                $failed = true;
            }
        }

        $this->components->info(sprintf('Cached the manifest and search index of %d %s.', $built, Str::plural('version', $built)));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
