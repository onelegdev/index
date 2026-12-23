<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Onelegdev\Rubric\Examples\ExampleRepository;
use Onelegdev\Rubric\Examples\Snapshotter;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Sources\PathSource;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'rubric:snapshot')]
final class SnapshotCommand extends Command
{
    protected $signature = 'rubric:snapshot
        {project : The project handle}
        {version : The version folder to freeze, such as 1.x}';

    protected $description = 'Render every example of a version against the installed code and store them as static previews';

    public function handle(Rubric $rubric, Snapshotter $snapshotter, Filesystem $files): int
    {
        try {
            $project = $rubric->project((string) $this->argument('project'));
            $version = $rubric->versions($project)->find((string) $this->argument('version'))
                ?? throw new InvalidArgumentException("Rubric project [{$project->handle}] has no version [{$this->argument('version')}].");
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $project->trusted) {
            $this->components->error("Rubric project [{$project->handle}] is not trusted, so its examples never run and show as source.");

            return self::FAILURE;
        }

        $source = $rubric->source($project, $version);

        if (! $source instanceof PathSource) {
            $this->components->error("Snapshots are written next to the docs, so [{$project->handle}] needs a path source.");

            return self::FAILURE;
        }

        $snapshots = $snapshotter->capture($project, $version);

        // Snapshots of examples that no longer exist go with the old folder.
        $folder = $source->root.'/'.ExampleRepository::SNAPSHOTS;
        $files->deleteDirectory($folder);

        foreach ($snapshots as $path => $html) {
            $files->ensureDirectoryExists(dirname($source->root.'/'.$path));
            $files->put($source->root.'/'.$path, $html);
        }

        // Rendered pages and a fingerprint rubric:cache recorded still show the old snapshots.
        $rubric->forget($project, $version->label);

        $this->components->info(sprintf(
            'Stored %d %s for %s %s in [%s].',
            count($snapshots),
            count($snapshots) === 1 ? 'snapshot' : 'snapshots',
            $project->title,
            $version->label,
            $folder,
        ));

        return self::SUCCESS;
    }
}
