<?php

declare(strict_types=1);

namespace Onelegdev\Index\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Index;
use Onelegdev\Index\Versions\VersionStatus;

/**
 * Serves the Markdown twin of a page at its URL plus `.md`, and
 * `index.md` for a home page. Examples appear as their source.
 */
final class MarkdownController
{
    public function __construct(private readonly Index $index) {}

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $project = $this->index->project((string) $request->route('project'));
        $location = $this->index->locate($project, (string) $request->route('path'));
        $version = $location->version;
        $slug = self::slug($location->slug);

        if ($location->aliased) {
            return redirect($this->index->markdownUrl($project->handle, $slug, $version));
        }

        abort_unless($this->index->allows($project, $version), 403);

        $manifest = $this->index->manifest($project, $version);
        $page = $manifest->page($slug);

        if ($page === null) {
            $target = $manifest->redirect($slug);

            abort_if($target === null || Loader::isUrl($target), 404);

            return redirect($this->index->markdownUrl($project->handle, $target, $version), 301);
        }

        return self::response(
            $this->index->markdown($project, $version, $page),
            $version === null ? null : $this->index->versions($project)->status($version),
        );
    }

    public static function response(string $markdown, ?VersionStatus $status = null): Response
    {
        $response = response($markdown, 200, ['Content-Type' => 'text/markdown; charset=utf-8'])
            ->setVary('Accept', false);

        return $status?->isIndexable() === false
            ? $response->header('X-Robots-Tag', 'noindex')
            : $response;
    }

    /**
     * The page URL of a Markdown URL: `index` stands for its folder.
     */
    private static function slug(string $path): string
    {
        return $path === 'index' ? '' : (string) preg_replace('#/index$#', '', $path);
    }
}
