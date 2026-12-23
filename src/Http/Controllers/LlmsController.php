<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Onelegdev\Rubric\Content\Manifest;
use Onelegdev\Rubric\Content\NavigationGroup;
use Onelegdev\Rubric\Content\NavigationItem;
use Onelegdev\Rubric\Content\NavigationTab;
use Onelegdev\Rubric\Content\PageRenderer;
use Onelegdev\Rubric\Http\TextResponse;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Versions\Version;

/**
 * Serves `llms.txt`, an index of a version's pages that links to their
 * Markdown twins, and `llms-full.txt`, every page in one file. Latest is
 * served below the project's prefix; other versions below their label.
 */
final class LlmsController
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $project = $this->rubric()->project((string) $request->route('project'));
        $full = (bool) $request->route('full');
        $file = $full ? 'llms-full.txt' : 'llms.txt';
        $segment = $request->route('version');
        $versions = $this->rubric()->versions($project);
        $version = null;

        if (is_string($segment)) {
            $version = $versions->find($segment);

            if ($version === null) {
                $aliased = $versions->alias($segment);

                abort_if($aliased === null, 404);

                return redirect($this->rubric()->url($project->handle, $file, $aliased));
            }
        } elseif ($versions->isVersioned()) {
            $version = $versions->latest();
        }

        abort_unless($this->rubric()->allows($project, $version), 403);

        $manifest = $this->rubric()->manifest($project, $version);
        $text = $full ? $this->full($project, $version, $manifest) : $this->list($project, $version, $manifest);
        $status = $version === null ? null : $versions->status($version);

        return TextResponse::make($request, $text, 'text/plain', $status);
    }

    private function list(Project $project, ?Version $version, Manifest $manifest): string
    {
        $home = $manifest->page('');
        $versions = $this->rubric()->versions($project);
        $lines = ['# '.$this->title($project, $version), ''];

        if ($home?->frontMatter->description !== null) {
            $lines[] = '> '.$home->frontMatter->description;
            $lines[] = '';
        }

        $lines[] = 'Every page links to its Markdown. All pages in one file: '.$this->rubric()->url($project->handle, 'llms-full.txt', $version);
        $lines[] = '';

        $this->items($lines, $project, $version, $manifest, $manifest->navigation->items, 2);

        $others = array_filter(
            $versions->all(),
            fn (Version $other): bool => $other->label !== $version?->label && $this->rubric()->allows($project, $other),
        );

        if ($others !== []) {
            $lines[] = '';
            $lines[] = '## Other versions';
            $lines[] = '';

            foreach ($others as $other) {
                $lines[] = sprintf('- [%s](%s): %s', $other->label, $this->rubric()->url($project->handle, 'llms.txt', $other), $versions->status($other)->value);
            }
        }

        return rtrim(implode("\n", $lines))."\n";
    }

    /**
     * Pages as a list; folders as headings, one level deeper per folder.
     *
     * @param  list<string>  $lines
     * @param  list<NavigationItem|NavigationGroup|NavigationTab>  $items
     */
    private function items(array &$lines, Project $project, ?Version $version, Manifest $manifest, array $items, int $level): void
    {
        $listed = false;

        foreach ($items as $item) {
            if ($item instanceof NavigationTab) {
                $lines[] = '';
                $lines[] = str_repeat('#', min($level, 6)).' '.$item->label;
                $lines[] = '';
                $this->items($lines, $project, $version, $manifest, $item->items, $level + 1);
                $listed = false;

                continue;
            }

            if ($item instanceof NavigationGroup) {
                $lines[] = '';
                $lines[] = str_repeat('#', min($level, 6)).' '.$item->label;
                $lines[] = '';
                $this->items($lines, $project, $version, $manifest, $item->index === null ? $item->items : [$item->index, ...$item->items], $level + 1);
                $listed = false;

                continue;
            }

            if ($item->slug === null || ($page = $manifest->page($item->slug)) === null) {
                continue;
            }

            if (! $listed && $lines !== [] && end($lines) !== '') {
                $lines[] = '';
            }

            $description = $page->frontMatter->description;
            $lines[] = sprintf('- [%s](%s)%s', $page->title, $this->rubric()->markdownUrl($project->handle, $page->slug, $version), $description === null ? '' : ': '.$description);
            $listed = true;
        }
    }

    private function full(Project $project, ?Version $version, Manifest $manifest): string
    {
        $pages = [];

        foreach ($manifest->navigation->slugs() as $slug) {
            $page = $manifest->page($slug);

            if ($page === null) {
                continue;
            }

            $markdown = $this->pages()->markdown($project, $version, $page);
            $source = 'Source: '.$this->rubric()->url($project->handle, $page->slug, $version);

            // The source follows the page's title.
            $pages[] = preg_match('/^# .*\n/', $markdown) === 1
                ? (string) preg_replace('/^(# .*\n)/', "$1{$source}\n", $markdown, 1)
                : $source."\n\n".$markdown;
        }

        return implode("\n---\n\n", $pages);
    }

    private function title(Project $project, ?Version $version): string
    {
        return $version === null || $this->rubric()->versions($project)->isLatest($version)
            ? $project->title
            : $project->title.' '.$version->label;
    }

    /**
     * Resolved on use: a route keeps its controller, and Octane keeps routes
     * for many requests, while the registry is scoped to one request.
     */
    private function rubric(): Rubric
    {
        return app(Rubric::class);
    }

    private function pages(): PageRenderer
    {
        return app(PageRenderer::class);
    }
}
