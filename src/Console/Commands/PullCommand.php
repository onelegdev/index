<?php

declare(strict_types=1);

namespace Onelegdev\Index\Console\Commands;

use Illuminate\Console\Command;
use Onelegdev\Index\Delivery\Puller;
use Onelegdev\Index\Index;
use Onelegdev\Index\Projects\Project;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'index:pull')]
final class PullCommand extends Command
{
    protected $signature = 'index:pull
        {project? : Pull one project instead of every git project}
        {--ref= : Pull only the versions on this branch or tag}';

    protected $description = 'Fetch the docs folder of each configured git ref onto the storage disk';

    public function handle(Index $index, Puller $puller): int
    {
        try {
            $projects = $this->argument('project') !== null
                ? [$index->project((string) $this->argument('project'))]
                : array_values(array_filter($index->projects(), fn (Project $project): bool => $project->driver === 'git'));
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($projects === []) {
            $this->components->warn('No project has a git source.');

            return self::SUCCESS;
        }

        $ref = $this->option('ref');
        $failed = false;

        foreach ($projects as $project) {
            try {
                $results = $puller->pull($project, is_string($ref) && $ref !== '' ? $ref : null);
            } catch (Throwable $e) {
                $this->components->error("[{$project->handle}] ".Puller::mask($e->getMessage()));
                $failed = true;

                continue;
            }

            if ($results === []) {
                $this->components->warn("[{$project->handle}] No version is on [{$ref}].");
            }

            foreach ($results as $label => $result) {
                $this->components->twoColumnDetail("{$project->title} {$label}", $result);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
