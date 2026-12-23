<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Onelegdev\Rubric\Content\Loader;
use Onelegdev\Rubric\Content\PageRenderer;
use Onelegdev\Rubric\Http\TextResponse;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Versions\VersionStatus;

/**
 * Serves the Markdown twin of a page at its URL plus `.md`, and
 * `index.md` for a home page. Examples appear as their source.
 */
final class MarkdownController
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $project = $this->rubric()->project((string) $request->route('project'));
        $location = $this->rubric()->locate($project, (string) $request->route('path'));
        $version = $location->version;
        $slug = self::slug($location->slug);

        if ($location->aliased) {
            return redirect($this->rubric()->markdownUrl($project->handle, $slug, $version));
        }

        abort_unless($this->rubric()->allows($project, $version), 403);

        $manifest = $this->rubric()->manifest($project, $version);
        $page = $manifest->page($slug);

        if ($page === null) {
            $target = $manifest->redirect($slug);

            abort_if($target === null || Loader::isUrl($target), 404);

            return redirect($this->rubric()->markdownUrl($project->handle, $target, $version), 301);
        }

        return self::response(
            $request,
            $this->pages()->markdown($project, $version, $page),
            $version === null ? null : $this->rubric()->versions($project)->status($version),
        );
    }

    public static function response(Request $request, string $markdown, ?VersionStatus $status = null): Response
    {
        return TextResponse::make($request, $markdown, 'text/markdown', $status)->setVary('Accept', false);
    }

    /**
     * The page URL of a Markdown URL: `index` stands for its folder.
     */
    private static function slug(string $path): string
    {
        return $path === 'index' ? '' : (string) preg_replace('#/index$#', '', $path);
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
