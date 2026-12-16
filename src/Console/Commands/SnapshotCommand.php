<?php

declare(strict_types=1);

namespace Onelegdev\Index\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use InvalidArgumentException;
use Onelegdev\Index\Examples\ExampleMode;
use Onelegdev\Index\Examples\ExampleRepository;
use Onelegdev\Index\Index;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Sources\PathSource;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'index:snapshot')]
final class SnapshotCommand extends Command
{
    protected $signature = 'index:snapshot
        {project : The project handle}
        {version : The version folder to freeze, such as 1.x}';

    protected $description = 'Render every example of a version against the installed code and store them as static previews';

    public function handle(Index $index, Renderer $renderer, Filesystem $files, KitResolver $kits): int
    {
        try {
            $project = $index->project((string) $this->argument('project'));
            $version = $index->versions($project)->find((string) $this->argument('version'))
                ?? throw new InvalidArgumentException("Index project [{$project->handle}] has no version [{$this->argument('version')}].");
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $project->trusted) {
            $this->components->error("Index project [{$project->handle}] is not trusted, so its examples never run and show as source.");

            return self::FAILURE;
        }

        $examples = $index->examples($project, $version, ExampleMode::Live);

        if (! $examples->source instanceof PathSource) {
            $this->components->error("Snapshots are written next to the docs, so [{$project->handle}] needs a path source.");

            return self::FAILURE;
        }

        // Examples may use Index's components, which render in the project's kit.
        $snapshots = $kits->using($project->kit, function () use ($index, $renderer, $examples, $project, $version): array {
            $snapshots = [];

            foreach ($examples->all() as $example) {
                $snapshots[$example->name] = BladeCompiler::render($examples->fragment($example));
            }

            foreach ($index->manifest($project, $version)->pages as $page) {
                foreach ($renderer->liveBlocks($page->body) as $code) {
                    $snapshots[ExampleRepository::liveKey($code)] = BladeCompiler::render($code);
                }
            }

            return $snapshots;
        });

        // Snapshots of examples that no longer exist go with the old folder.
        $folder = $examples->source->root.'/'.ExampleRepository::SNAPSHOTS;
        $files->deleteDirectory($folder);

        foreach ($snapshots as $key => $html) {
            $path = $examples->source->root.'/'.ExampleRepository::snapshotPath($key);

            $files->ensureDirectoryExists(dirname($path));
            $files->put($path, ExampleRepository::clean($html));
        }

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
