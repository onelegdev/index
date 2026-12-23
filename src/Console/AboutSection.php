<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console;

use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Onelegdev\Rubric\Projects\InvalidProjectException;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;

/**
 * The Rubric section of `php artisan about`: the settings that differ between
 * hosts and how each project is configured.
 *
 * It reads config only, never the docs, the storage disk or the cache store,
 * so it answers when those are what's broken. `rubric:check` reads the docs.
 */
final class AboutSection
{
    /**
     * @return array<string, string>
     */
    public function __invoke(Rubric $rubric, Config $config): array
    {
        $rows = [
            'Version' => InstalledVersions::isInstalled('onelegdev/rubric')
                ? (InstalledVersions::getPrettyVersion('onelegdev/rubric') ?? '-')
                : '-',
            'Cache Store' => $this->string($config->get('rubric.cache.store'))
                ?? $this->string($config->get('cache.default'))
                ?? '-',
            'Caching' => $rubric->isLocal() ? '<fg=yellow;options=bold>OFF</> <fg=gray;options=bold>/</> local' : 'ON',
            'Storage' => ($this->string($config->get('rubric.storage.disk')) ?? '-').' <fg=gray;options=bold>/</> '.($this->string($config->get('rubric.storage.path')) ?? '-'),
            'Queue' => $this->queue($config),
            'Search' => $this->string($config->get('rubric.search.driver')) ?? 'local',
            'Webhook' => $this->webhook($rubric, $config),
        ];

        foreach ($rubric->projects() as $project) {
            $rows['Project '.$project->handle] = $this->project($project);
        }

        foreach ($rubric->invalidProjects() as $invalid) {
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
        // A project's config error shows where the project is used.
        return '<fg=red;options=bold>INVALID</> <fg=gray;options=bold>/</> '.$this->url($project->domain, $project->prefix).' <fg=gray;options=bold>/</> '.$project->getMessage();
    }

    private function url(?string $domain, string $prefix): string
    {
        return ($domain ?? '').'/'.$prefix;
    }

    private function queue(Config $config): string
    {
        $connection = $this->string($config->get('rubric.queue.connection'));
        $queue = $this->string($config->get('rubric.queue.queue'));

        if ($connection === null && $queue === null) {
            return 'app default';
        }

        return ($connection ?? 'default').' <fg=gray;options=bold>/</> '.($queue ?? 'default');
    }

    /**
     * Whether the webhook route exists, by the same rule that registers it.
     * Secrets are never shown.
     */
    private function webhook(Rubric $rubric, Config $config): string
    {
        $global = $this->string($config->get('rubric.webhook.secret')) !== null;
        $own = count(array_filter($rubric->projects(), fn (Project $project): bool => $project->secret !== null));

        if (! $global && $own === 0) {
            return 'OFF';
        }

        return implode(' <fg=gray;options=bold>/</> ', array_filter([
            '<fg=green;options=bold>ENABLED</>',
            $this->string($config->get('rubric.webhook.path')) ?? 'rubric/webhook',
            $own > 0 ? $own.' '.($own === 1 ? 'project secret' : 'project secrets') : null,
        ]));
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
