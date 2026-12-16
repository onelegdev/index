<?php

declare(strict_types=1);

namespace Onelegdev\Index\Console\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Onelegdev\Index\Index;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'index:clear')]
final class ClearCommand extends Command
{
    protected $signature = 'index:clear';

    protected $description = 'Remove the cached manifests, search indexes, bundles and pages; runs as part of optimize:clear';

    public function handle(Index $index): int
    {
        foreach ($index->projects() as $project) {
            try {
                $index->forget($project);
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        $index->flushPages();

        $this->components->info('Index caches cleared.');

        return self::SUCCESS;
    }
}
