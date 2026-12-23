<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Onelegdev\Rubric\Kits\KitResolver;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'rubric:kit')]
final class KitCommand extends Command
{
    protected $signature = 'rubric:kit
        {name : The kit name, such as mary}
        {--copy : Copy the default kit\'s markup instead of including it}
        {--force : Overwrite views that already exist}';

    protected $description = 'Scaffold a kit with every semantic component stubbed';

    public function handle(Filesystem $files): int
    {
        $name = (string) $this->argument('name');

        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $name) !== 1 || $name === KitResolver::DEFAULT) {
            $this->components->error("[{$name}] can't be a kit name: use lowercase letters, digits and dashes, and not [default].");

            return self::FAILURE;
        }

        $package = dirname(__DIR__, 3).'/resources/views/kits/'.KitResolver::DEFAULT;
        $target = resource_path('views/vendor/rubric/kits/'.$name);
        $written = 0;

        foreach (KitResolver::COMPONENTS as $component) {
            $path = $target.'/'.str_replace('.', '/', $component).'.blade.php';

            if ($files->exists($path) && ! $this->option('force')) {
                $this->components->twoColumnDetail($component, '<fg=yellow>exists</>');

                continue;
            }

            $default = $files->get($package.'/'.str_replace('.', '/', $component).'.blade.php');

            $files->ensureDirectoryExists(dirname($path));
            $files->put($path, $this->option('copy') ? $default : self::stub($component, $default));
            $this->components->twoColumnDetail($component, '<fg=green>written</>');
            $written++;
        }

        $this->newLine();
        $this->components->info("Kit [{$name}] is in [{$target}]: {$written} views written.");
        $this->line("  Use it in a project of config/rubric.php with <comment>'kit' => '{$name}'</comment>. Delete any view to fall back to the default kit's.");

        return self::SUCCESS;
    }

    /**
     * A view that lists the component's props and renders the default kit's
     * markup, ready to be replaced.
     */
    private static function stub(string $component, string $default): string
    {
        $props = preg_match('/^@props\((.*?)\)\s*$/ms', $default, $match) === 1
            ? "\n    Props: ".preg_replace('/\s+/', ' ', $match[1])
            : '';

        return <<<BLADE
{{--
    <x-rubric::{$component}> in this kit.{$props}
    Replace the include below with this kit's markup.
--}}
@include('rubric::kits.default.{$component}')

BLADE;
    }
}
