<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Onelegdev\Rubric\Content\Loader;
use Onelegdev\Rubric\Content\PageRenderer;
use Onelegdev\Rubric\Projects\Project;

/**
 * Returns a page's Markdown twin, as its `.md` URL serves it: examples,
 * snippets and playgrounds appear as their source.
 */
#[Description('Reads one page of the docs as Markdown, with live examples as their source. Takes the page\'s URL, as search-docs and llms.txt give it, or its path below the project, such as 2.x/getting-started/installation.')]
#[IsReadOnly]
#[IsIdempotent]
class ReadPage extends DocsTool
{
    public function handle(Request $request, PageRenderer $pages): Response
    {
        $arguments = $request->validate([
            'page' => ['required', 'string', 'max:2000'],
            'project' => ['nullable', 'string'],
        ]);

        // Anchors and query strings don't pick a page.
        $page = (string) preg_replace('/[#?].*$/s', '', trim($arguments['page']));
        $project = $this->project($arguments['project'] ?? $this->projectOf($page));
        $path = $this->path($project, $page);

        $rubric = $this->rubric();
        $location = $rubric->locate($project, $path);
        $version = $location->version;

        $this->authorize($project, $version);

        $manifest = $rubric->manifest($project, $version);
        $found = $manifest->page($location->slug);

        if ($found === null && ($target = $manifest->redirect($location->slug)) !== null) {
            if (Loader::isUrl($target)) {
                return Response::text("This page has moved to {$target}.");
            }

            $found = $manifest->page($target);
        }

        if ($found === null) {
            return Response::error("{$this->label($project, $version)} has no page at [{$path}].");
        }

        $markdown = $pages->markdown($project, $version, $found);
        $source = 'Source: '.$rubric->url($project->handle, $found->slug, $version);

        // The source follows the page's title, as in llms-full.txt.
        return Response::text(preg_match('/^# .*\n/', $markdown) === 1
            ? (string) preg_replace('/^(# .*\n)/', "$1{$source}\n", $markdown, 1)
            : $source."\n\n".$markdown);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->string()->description('The page\'s URL, or its path below the project, such as getting-started/installation or 2.x/getting-started/installation.')->required(),
            'project' => $this->projectSchema($schema),
        ];
    }

    /**
     * The handle of the visible project whose URLs the page's URL starts
     * with, the deepest first; null for a path.
     */
    private function projectOf(string $page): ?string
    {
        if (preg_match('#^https?://#i', $page) !== 1) {
            return null;
        }

        $roots = array_map(fn (Project $project): string => rtrim($this->rubric()->url($project->handle), '/'), $this->visibleProjects());

        uasort($roots, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($roots as $handle => $root) {
            if ($page === $root || str_starts_with($page, $root.'/')) {
                return $handle;
            }
        }

        throw ValidationException::withMessages(['page' => "[{$page}] is not a page of these docs."]);
    }

    /**
     * The path below the project's URL, with `.md` dropped, and `index.md`
     * standing for its folder.
     */
    private function path(Project $project, string $page): string
    {
        if (preg_match('#^https?://#i', $page) === 1) {
            $root = rtrim($this->rubric()->url($project->handle), '/');

            if ($page !== $root && ! str_starts_with($page, $root.'/')) {
                throw ValidationException::withMessages(['page' => "[{$page}] is not a page of {$project->title}."]);
            }

            $page = substr($page, strlen($root));
        }

        $page = trim($page, '/');

        if (str_ends_with($page, '.md')) {
            $page = substr($page, 0, -3);
            $page = $page === 'index' ? '' : (string) preg_replace('#/index$#', '', $page);
        }

        return $page;
    }
}
