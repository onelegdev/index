<?php

declare(strict_types=1);

namespace Onelegdev\Index\Console\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Onelegdev\Index\Index;
use Onelegdev\Index\Search\Indexer;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'index:clear')]
final class ClearCommand extends Command
{
    protected $signature = 'index:clear';

    protected $description = 'Remove the cached search indexes; runs as part of optimize:clear';

    public function handle(Index $index, Indexer $indexer): int
    {
        foreach ($index->projects() as $project) {
            try {
                $versions = $index->versions($project);
            } catch (InvalidArgumentException) {
                continue;
            }

            foreach ($versions->isVersioned() ? $versions->all() : [null] as $version) {
                $indexer->forget($project, $version);
            }
        }

        $this->components->info('Index caches cleared.');

        return self::SUCCESS;
    }
}
