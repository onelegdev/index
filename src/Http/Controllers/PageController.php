<?php

declare(strict_types=1);

namespace Onelegdev\Index\Http\Controllers;

use Closure;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;
use Illuminate\View\Factory;
use Livewire\Livewire;
use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Content\Manifest;
use Onelegdev\Index\Content\Page;
use Onelegdev\Index\Index;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Sources\PathSource;
use Onelegdev\Index\Versions\Version;
use Onelegdev\Index\Versions\VersionSet;
use Onelegdev\Index\Versions\VersionStatus;

final class PageController
{
    public function __construct(
        private readonly Index $index,
        private readonly Gate $gate,
    ) {}

    public function __invoke(Request $request, Renderer $renderer, Factory $views): Response|RedirectResponse
    {
        $project = $this->index->project((string) $request->route('project'));
        $versions = $this->index->versions($project);
        $slug = trim((string) $request->route('path'), '/');
        $version = null;

        if ($versions->isVersioned()) {
            // The first segment picks a version or an alias; otherwise the page is latest's.
            $segment = Str::before($slug, '/');
            $rest = str_contains($slug, '/') ? Str::after($slug, '/') : '';

            if (($aliased = $versions->alias($segment)) !== null && $versions->find($segment) === null) {
                return redirect($this->index->url($project->handle, $rest, $aliased));
            }

            [$version, $slug] = ($found = $versions->find($segment)) !== null
                ? [$found, $rest]
                : [$versions->latest(), $slug];
        }

        abort_unless($this->allows($project, $version), 403);

        $manifest = $this->index->manifest($project, $version);
        $url = $this->urls($project, $versions, $version);
        $page = $manifest->page($slug);

        if ($page === null) {
            $target = $manifest->redirect($slug);

            abort_if($target === null, 404);

            return redirect(Loader::isUrl($target) ? $target : $url($target), 301);
        }

        $status = $version === null ? null : $versions->status($version);
        $rendered = $renderer->render($page->body, $project->trusted, $version !== null && $status !== VersionStatus::Latest ? $version->label : null);
        $menu = $version === null ? [] : $this->menu($project, $versions, $version, $page);

        // Links between pages use wire:navigate, which needs Livewire's scripts.
        Livewire::forceAssetInjection();

        $content = $views->make('index::page', [
            'project' => $project,
            'version' => $version,
            'status' => $status,
            'versions' => $menu,
            'banner' => $status?->hasBanner() ? $this->latestHref($menu) : null,
            'navigation' => $manifest->navigation,
            'page' => $page,
            'rendered' => $rendered,
            'url' => $url,
            'previous' => $manifest->previous($page),
            'next' => $manifest->next($page),
            'liveReload' => app()->environment('local') && $project->source instanceof PathSource,
        ])->render();

        $title = $page->slug === '' ? $project->title : $page->title.' · '.$project->title;

        if ($version !== null && $status !== VersionStatus::Latest) {
            $title .= ' '.$version->label;
        }

        // The project's layout, else the app's layout, else the standalone one.
        $layouts = $project->layout !== null
            ? [$project->layout]
            : ['layouts::app', 'components.layouts.app', 'index::layouts.standalone'];

        $response = response($views->first($layouts, [
            'title' => $title,
            'description' => $page->frontMatter->description,
            'project' => $project,
            'version' => $version,
            'noindex' => $status?->isIndexable() === false,
            'slot' => new HtmlString($content),
            'attributes' => new ComponentAttributeBag,
        ]));

        return $status?->isIndexable() === false
            ? $response->header('X-Robots-Tag', 'noindex')
            : $response;
    }

    /**
     * Asks the `viewIndex` gate, when the app defines one, whether the reader
     * may see this project and version. Without a gate, docs are public.
     */
    private function allows(Project $project, ?Version $version): bool
    {
        return ! $this->gate->has('viewIndex') || $this->gate->allows('viewIndex', [$project, $version]);
    }

    /**
     * Builds page URLs in the reader's version: unversioned for latest,
     * prefixed with the label for any other version.
     *
     * @return Closure(string): string
     */
    private function urls(Project $project, VersionSet $versions, ?Version $version): Closure
    {
        $prefix = $version === null || $versions->isLatest($version) ? '' : $version->label.'/';

        return fn (string $slug): string => $this->index->url($project->handle, $prefix.$slug);
    }

    /**
     * The version menu. Each entry links to the same page in that version,
     * following `redirect_from` when the page moved, and otherwise to that
     * version's landing page.
     *
     * @return list<array{label: string, href: string, status: VersionStatus, current: bool}>
     */
    private function menu(Project $project, VersionSet $versions, Version $current, Page $page): array
    {
        $menu = [];

        foreach ($versions as $version) {
            if (! $this->allows($project, $version)) {
                continue;
            }

            $slug = $version->label === $current->label
                ? $page->slug
                : $this->counterpart($this->index->manifest($project, $version), $page);

            $menu[] = [
                'label' => $version->label,
                'href' => $this->urls($project, $versions, $version)($slug),
                'status' => $versions->status($version),
                'current' => $version->label === $current->label,
            ];
        }

        return $menu;
    }

    private function counterpart(Manifest $manifest, Page $page): string
    {
        foreach ([$page->slug, ...$page->frontMatter->redirectFrom] as $slug) {
            $slug = trim($slug, '/');

            if ($manifest->page($slug) !== null) {
                return $slug;
            }

            $target = $manifest->redirect($slug);

            if ($target !== null && ! Loader::isUrl($target) && $manifest->page($target) !== null) {
                return $target;
            }
        }

        return '';
    }

    /**
     * @param  list<array{label: string, href: string, status: VersionStatus, current: bool}>  $menu
     */
    private function latestHref(array $menu): ?string
    {
        foreach ($menu as $entry) {
            if ($entry['status'] === VersionStatus::Latest) {
                return $entry['href'];
            }
        }

        return null;
    }
}
