<?php

declare(strict_types=1);

namespace Onelegdev\Index\Mcp\Tools;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Tool;
use Onelegdev\Index\Index;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Versions\Version;

/**
 * What both tools share: the projects and versions the reader may see.
 */
abstract class DocsTool extends Tool
{
    /**
     * The projects the `viewIndex` gate lets the reader see in at least one
     * version, keyed by handle.
     *
     * @return array<string, Project>
     */
    protected function visibleProjects(): array
    {
        $index = $this->index();

        return array_filter($index->projects(), function (Project $project) use ($index): bool {
            $versions = $index->versions($project);

            if (! $versions->isVersioned()) {
                return $index->allows($project, null);
            }

            foreach ($versions as $version) {
                if ($index->allows($project, $version)) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * The `project` argument: one of the visible projects, listed with
     * their versions so an agent can pick one.
     */
    protected function projectSchema(JsonSchema $schema): Type
    {
        $projects = $this->visibleProjects();
        $lines = array_map(function (Project $project): string {
            $labels = array_map(fn (Version $version): string => $version->label, $this->index()->versions($project)->all());

            return "{$project->handle}: {$project->title}".($labels === [] ? '' : ' (versions '.implode(', ', $labels).')');
        }, $projects);

        $type = $schema->string()->description(
            'The project to use; may be left out when there is only one. Projects: '.implode('; ', $lines).'.',
        );

        return $projects === [] ? $type : $type->enum(array_keys($projects));
    }

    /**
     * The named project, or the only visible one.
     *
     * @throws ValidationException When none is named and there isn't exactly one
     */
    protected function project(?string $handle): Project
    {
        $projects = $this->visibleProjects();

        if ($handle === null || $handle === '') {
            if (count($projects) === 1) {
                return reset($projects);
            }

            throw ValidationException::withMessages(['project' => 'Name a project: '.implode(', ', array_keys($projects)).'.']);
        }

        return $projects[$handle] ?? throw ValidationException::withMessages(['project' => "There is no project [{$handle}]."]);
    }

    /**
     * A version by its label or an alias such as `next`; latest when none
     * is named, and null for an unversioned project.
     *
     * @throws ValidationException When the project has no such version
     */
    protected function version(Project $project, ?string $label): ?Version
    {
        $versions = $this->index()->versions($project);

        if ($label === null || $label === '') {
            return $versions->latest();
        }

        if (! $versions->isVersioned()) {
            throw ValidationException::withMessages(['version' => "Project [{$project->handle}] has no versions."]);
        }

        return $versions->find($label) ?? $versions->alias($label)
            ?? throw ValidationException::withMessages(['version' => "Project [{$project->handle}] has no version [{$label}]. Versions: ".implode(', ', array_map(fn (Version $version): string => $version->label, $versions->all())).'.']);
    }

    /**
     * Refuses a version the `viewIndex` gate hides.
     *
     * @throws AuthorizationException
     */
    protected function authorize(Project $project, ?Version $version): void
    {
        if (! $this->index()->allows($project, $version)) {
            throw new AuthorizationException("You may not read {$this->label($project, $version)}.");
        }
    }

    protected function label(Project $project, ?Version $version): string
    {
        return $version === null ? $project->title : $project->title.' '.$version->label;
    }

    /**
     * Resolved on use: Octane keeps the server's tools, while the registry
     * is scoped to one request.
     */
    protected function index(): Index
    {
        return app(Index::class);
    }
}
