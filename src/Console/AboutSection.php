<?php

declare(strict_types=1);

namespace Onelegdev\Index\Console;

use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Onelegdev\Index\Index;
use Onelegdev\Index\Projects\InvalidProjectException;
use Onelegdev\Index\Projects\Project;

/**
 * The Index section of `php artisan about`: the settings that differ between
 * hosts (plan §2) and how each project is configured.
 *
 * It reads config only, never the docs, the storage disk or the cache store,
 * so it answers when those are what's broken. `index:check` reads the docs.
 */
final class AboutSection
{
    /**
     * @return array<string, string>
     */
    public function __invoke(Index $index, Config $config): array
    {
        $rows = [
            'Version' => InstalledVersions::isInstalled('onelegdev/index')
                ? (InstalledVersions::getPrettyVersion('onelegdev/index') ?? '-')
                : '-',
            'Cache Store' => $this->string($config->get('index.cache.store'))
                ?? $this->string($config->get('cache.default'))
                ?? '-',
            'Caching' => $index->isLocal() ? '<fg=yellow;options=bold>OFF</> <fg=gray;options=bold>/</> local' : 'ON',
            'Storage' => ($this->string($config->get('index.storage.disk')) ?? '-').' <fg=gray;options=bold>/</> '.($this->string($config->get('index.storage.path')) ?? '-'),
            'Queue' => $this->queue($config),
            'Search' => $this->string($config->get('index.search.driver')) ?? 'local',
            'Webhook' => $this->webhook($index, $config),
        ];

        foreach ($index->projects() as $project) {
            $rows['Project '.$project->handle] = $this->project($project);
        }

        foreach ($index->invalidProjects() as $invalid) {
            $rows['Project '.$invalid->handle] = $this->invalid($invalid);
        }

        return $rows;
    }

    private function project(Project $project): string
    {
        return implode(' <fg=gray;options=bold>/</> ', array_filter([
            $project->driver,
            $this->url($project->domain, $project->prefix),
            $project->kit.' kit',
            $project->trusted ? 'trusted' : null,
        ]));
    }

    private function invalid(InvalidProjectException $project): string
    {
        // A project's config error shows where the project is used (plan §5).
        return '<fg=red;options=bold>INVALID</> <fg=gray;options=bold>/</> '.$this->url($project->domain, $project->prefix).' <fg=gray;options=bold>/</> '.$project->getMessage();
    }

    private function url(?string $domain, string $prefix): string
    {
        return ($domain ?? '').'/'.$prefix;
    }

    private function queue(Config $config): string
    {
        $connection = $this->string($config->get('index.queue.connection'));
        $queue = $this->string($config->get('index.queue.queue'));

        if ($connection === null && $queue === null) {
            return 'app default';
        }

        return ($connection ?? 'default').' <fg=gray;options=bold>/</> '.($queue ?? 'default');
    }

    /**
     * Whether the webhook route exists, by the same rule that registers it.
     * Secrets are never shown.
     */
    private function webhook(Index $index, Config $config): string
    {
        $global = $this->string($config->get('index.webhook.secret')) !== null;
        $own = count(array_filter($index->projects(), fn (Project $project): bool => $project->secret !== null));

        if (! $global && $own === 0) {
            return 'OFF';
        }

        return implode(' <fg=gray;options=bold>/</> ', array_filter([
            '<fg=green;options=bold>ENABLED</>',
            $this->string($config->get('index.webhook.path')) ?? 'index/webhook',
            $own > 0 ? $own.' '.($own === 1 ? 'project secret' : 'project secrets') : null,
        ]));
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
