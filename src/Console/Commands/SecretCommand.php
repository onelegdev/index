<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Env;
use Illuminate\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'rubric:secret')]
final class SecretCommand extends Command
{
    private const string GLOBAL_VARIABLE = 'RUBRIC_WEBHOOK_SECRET';

    protected $signature = 'rubric:secret
        {project? : Give this project a secret of its own}
        {--show : Print a new secret and change no file}
        {--force : Replace a secret that is already set}';

    protected $description = 'Generate a webhook secret and add it to .env';

    public function handle(Filesystem $files): int
    {
        $project = $this->argument('project');
        $project = is_string($project) ? $project : null;

        if ($project !== null && preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $project) !== 1) {
            $this->components->error("Can't name a variable after [{$project}]: use the project's handle from config/rubric.php.");

            return self::FAILURE;
        }

        $variable = $project === null ? self::GLOBAL_VARIABLE : 'RUBRIC_'.Str::upper(str_replace('-', '_', $project)).'_SECRET';

        if ($project !== null && $variable === self::GLOBAL_VARIABLE) {
            $this->components->error("A secret for [{$project}] would be named {$variable}, which is the secret for every project. Name its variable yourself, with a value from --show.");

            return self::FAILURE;
        }

        $secret = bin2hex(random_bytes(32));

        // Only the secret, so it can be piped to another command.
        if ($this->option('show')) {
            $this->line($secret);

            return self::SUCCESS;
        }

        $path = $this->laravel->environmentFilePath();
        $file = basename($path);

        if (! $files->exists($path)) {
            $this->components->error("There is no [{$file}] file here. Run the command with --show, and add the secret as {$variable} where your host keeps environment variables.");

            return self::FAILURE;
        }

        $contents = $files->get($path);
        $pattern = '/^([ \t]*(?:export[ \t]+)?'.$variable.'[ \t]*=)([^\r\n]*)/m';
        $inFile = preg_match($pattern, $contents, $matches) === 1 && preg_match('/^[ \t]*(?:""|\'\')?[ \t]*(?:#.*)?$/', $matches[2]) !== 1;

        // The server's own variables win over the file's.
        if (! $inFile && ! in_array(Env::get($variable), [null, ''], true)) {
            $this->components->error("{$variable} is set outside [{$file}], which would override the file. Change it there, with a value from --show.");

            return self::FAILURE;
        }

        if ($inFile && ! $this->option('force')) {
            $this->components->warn("{$variable} is already set in [{$file}] and was kept. Replace it with --force, and then everywhere that signs with it.");

            return self::SUCCESS;
        }

        $files->put($path, isset($matches[1])
            ? (string) preg_replace($pattern, '${1}'.$secret, $contents)
            : $contents.($contents === '' || str_ends_with($contents, "\n") ? '' : PHP_EOL).$variable.'='.$secret.PHP_EOL);

        $this->components->info("{$variable} is set in [{$file}].");
        $this->line("  <comment>{$secret}</comment>");
        $this->newLine();
        $this->line('  Save the same secret as <comment>'.self::GLOBAL_VARIABLE.'</comment> in the package\'s CI. With the GitHub CLI, run this in the package and paste it:');
        $this->line('  <comment>gh secret set '.self::GLOBAL_VARIABLE.'</comment>');

        if ($project !== null && in_array(config("rubric.projects.{$project}.source.secret"), [null, ''], true)) {
            $this->newLine();
            $this->line("  The source of <comment>{$project}</comment> in config/rubric.php must read it, unless it already does:");
            $this->line("  <comment>'secret' => env('{$variable}')</comment>");
        }

        if ($this->laravel->configurationIsCached()) {
            $this->newLine();
            $this->components->warn('The config is cached: run `php artisan config:cache` to use the new secret.');
        }

        return self::SUCCESS;
    }
}
