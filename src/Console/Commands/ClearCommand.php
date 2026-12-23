<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Onelegdev\Rubric\Rubric;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'rubric:clear')]
final class ClearCommand extends Command
{
    protected $signature = 'rubric:clear';

    protected $description = 'Remove the cached manifests, search indexes, bundles and pages; runs as part of optimize:clear';

    public function handle(Rubric $rubric): int
    {
        foreach ($rubric->projects() as $project) {
            try {
                $rubric->forget($project);
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        $rubric->flushPages();

        $this->components->info('Rubric caches cleared.');

        return self::SUCCESS;
    }
}
