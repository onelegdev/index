<?php

declare(strict_types=1);

namespace Onelegdev\Index\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Onelegdev\Index\Index;
use Onelegdev\Index\Search\Indexer;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'index:cache')]
final class CacheCommand extends Command
{
    protected $signature = 'index:cache';

    protected $description = 'Build the manifest and search index of every version of every project and drop rendered pages; runs as part of optimize';

    public function handle(Index $index, Indexer $indexer): int
    {
        $failed = false;
        $built = 0;

        foreach ($index->invalidProjects() as $invalid) {
            $this->components->error("[{$invalid->handle}] {$invalid->getMessage()}");
            $failed = true;
        }

        // A deploy may change views, kits or config, which rendered pages depend on.
        $index->flushPages();

        foreach ($index->projects() as $project) {
            try {
                $versions = $index->versions($project);

                foreach ($versions->isVersioned() ? $versions->all() : [null] as $version) {
                    $index->recordFingerprint($project, $version);
                    $index->manifest($project, $version);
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
