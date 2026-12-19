<?php

declare(strict_types=1);

namespace Onelegdev\Index\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Onelegdev\Index\Http\TextResponse;
use Onelegdev\Index\Index;

/**
 * Serves a project's sitemap: the canonical URL of every page readers may
 * see. Latest pages are listed at their unversioned URLs; pages of other
 * versions only when latest has no such page, and never for unmaintained
 * versions.
 */
final class SitemapController
{
    public function __invoke(Request $request): Response
    {
        $project = $this->index()->project((string) $request->route('project'));
        $versions = $this->index()->versions($project);
        $urls = [];

        if (! $versions->isVersioned()) {
            abort_unless($this->index()->allows($project, null), 403);

            foreach ($this->index()->manifest($project)->pages as $page) {
                $urls[] = $this->index()->url($project->handle, $page->slug);
            }
        } else {
            $latest = $versions->latest();
            $listed = $latest !== null && $this->index()->allows($project, $latest) ? $this->index()->manifest($project, $latest) : null;

            foreach ($listed->pages ?? [] as $page) {
                $urls[] = $this->index()->url($project->handle, $page->slug);
            }

            foreach ($versions as $version) {
                if ($versions->isLatest($version) || ! $versions->status($version)->isIndexable() || ! $this->index()->allows($project, $version)) {
                    continue;
                }

                foreach ($this->index()->manifest($project, $version)->pages as $page) {
                    if ($listed?->counterpart($page) === null) {
                        $urls[] = $this->index()->url($project->handle, $page->slug, $version);
                    }
                }
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach (array_unique($urls) as $url) {
            $xml .= '  <url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>'."\n";
        }

        return TextResponse::make($request, $xml.'</urlset>'."\n", 'application/xml');
    }

    /**
     * Resolved on use: a route keeps its controller, and Octane keeps routes
     * for many requests, while the registry is scoped to one request.
     */
    private function index(): Index
    {
        return app(Index::class);
    }
}
