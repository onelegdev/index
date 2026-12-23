<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\HtmlString;
use Illuminate\View\ComponentAttributeBag;
use Illuminate\View\Factory;
use Livewire\Livewire;
use Onelegdev\Rubric\Content\Loader;
use Onelegdev\Rubric\Content\Navigation;
use Onelegdev\Rubric\Content\NavigationTab;
use Onelegdev\Rubric\Content\Page;
use Onelegdev\Rubric\Content\PageRenderer;
use Onelegdev\Rubric\Kits\KitResolver;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Versions\Version;
use Onelegdev\Rubric\Versions\VersionSet;
use Onelegdev\Rubric\Versions\VersionStatus;

final class PageController
{
    public function __construct(private readonly KitResolver $kits) {}

    public function __invoke(Request $request, Factory $views): Response|RedirectResponse
    {
        $project = $this->rubric()->project((string) $request->route('project'));
        $versions = $this->rubric()->versions($project);
        $location = $this->rubric()->locate($project, (string) $request->route('path'));
        $version = $location->version;

        if ($location->aliased) {
            return redirect($this->rubric()->url($project->handle, $location->slug, $version));
        }

        abort_unless($this->rubric()->allows($project, $version), 403);

        $manifest = $this->rubric()->manifest($project, $version);
        $url = $this->urls($project, $versions, $version);
        $page = $manifest->page($location->slug);

        if ($page === null) {
            $target = $manifest->redirect($location->slug);

            // Untrusted docs may only redirect within the site, so their
            // URLs can't be used as an open redirect.
            abort_if($target === null || (! $project->trusted && Loader::isExternal($target)), 404);

            return redirect(Loader::isUrl($target) ? $target : $url($target), 301);
        }

        $status = $version === null ? null : $versions->status($version);

        // Agents ask for the page's Markdown twin with `Accept: text/markdown`.
        if ($request->prefers(['text/html', 'text/markdown']) === 'text/markdown') {
            return MarkdownController::response($request, $this->pages()->markdown($project, $version, $page), $status);
        }

        $markdown = $this->rubric()->markdownUrl($project->handle, $page->slug, $version);
        $rendered = $this->pages()->render($project, $version, $page);
        $menu = $version === null ? [] : $this->menu($project, $versions, $version, $page);
        $canonical = $this->canonical($project, $versions, $version, $page, $url);

        // With tabs, the sidebar lists the tab that holds the page.
        $navigation = $manifest->navigation;
        $tab = $navigation->tab($page->slug);

        // Links between pages use wire:navigate, which needs Livewire's scripts.
        Livewire::forceAssetInjection();

        $content = $this->kits->using($project->kit, fn (): string => $views->make('rubric::page', [
            'project' => $project,
            'version' => $version,
            'status' => $status,
            'versions' => $menu,
            'banner' => $status?->hasBanner() ? $this->latestHref($menu) : null,
            'tabs' => $this->tabs($navigation, $tab, $url),
            'sidebar' => $navigation->within($tab),
            'breadcrumbs' => $this->breadcrumbs($navigation, $page, $url),
            'persist' => $this->persistKey($project, $version, $navigation, $tab),
            'page' => $page,
            'rendered' => $rendered,
            'url' => $url,
            'markdown' => $markdown,
            'previous' => $this->link($manifest->previous($page), $url),
            'next' => $this->link($manifest->next($page), $url),
            'liveReload' => $this->rubric()->liveReloads($project),
        ])->render());

        $title = $page->slug === '' ? $project->title : $page->title.' · '.$project->title;

        if ($version !== null && $status !== VersionStatus::Latest) {
            $title .= ' '.$version->label;
        }

        // The project's layout, else the app's layout, else the standalone one.
        $layouts = $project->layout !== null
            ? [$project->layout]
            : ['layouts::app', 'components.layouts.app', 'rubric::layouts.standalone'];

        $response = response($views->first($layouts, [
            'title' => $title,
            'description' => $page->frontMatter->description,
            'project' => $project,
            'version' => $version,
            'noindex' => $status?->isIndexable() === false,
            'canonical' => $canonical,
            'markdown' => $markdown,
            'slot' => new HtmlString($content),
            'attributes' => new ComponentAttributeBag,
        ]));

        // Headers as well as tags, because an app layout may have no head stack.
        $response->headers->set('Link', sprintf('<%s>; rel="canonical", <%s>; rel="alternate"; type="text/markdown"', $canonical, $markdown));
        $response->setVary('Accept', false);

        return $status?->isIndexable() === false
            ? $response->header('X-Robots-Tag', 'noindex')
            : $response;
    }

    /**
     * The URL search engines should index for a page: the same page in
     * latest, at its unversioned URL, when latest has it; otherwise the
     * page itself.
     *
     * @param  Closure(string): string  $url
     */
    private function canonical(Project $project, VersionSet $versions, ?Version $version, Page $page, Closure $url): string
    {
        $latest = $versions->latest();

        if ($version === null || $latest === null || $versions->isLatest($version) || ! $this->rubric()->allows($project, $latest)) {
            return $url($page->slug);
        }

        $slug = $this->rubric()->manifest($project, $latest)->counterpart($page);

        return $slug === null ? $url($page->slug) : $this->rubric()->url($project->handle, $slug);
    }

    /**
     * The tabs above the page, each linking to its first page.
     *
     * @param  Closure(string): string  $url
     * @return list<array{label: string, href: string, current: bool}>
     */
    private function tabs(Navigation $navigation, ?NavigationTab $current, Closure $url): array
    {
        return array_map(fn (NavigationTab $tab): array => [
            'label' => $tab->label,
            'href' => $url((string) $tab->first()),
            'current' => $tab === $current,
        ], $navigation->tabs());
    }

    /**
     * The tab and groups above the page, then the page itself; none for a
     * page outside any tab or group.
     *
     * @param  Closure(string): string  $url
     * @return list<array{label: string, href?: string}>
     */
    private function breadcrumbs(Navigation $navigation, Page $page, Closure $url): array
    {
        $trail = $navigation->trail($page->slug);

        if ($trail === []) {
            return [];
        }

        return [
            ...array_map(fn (array $step): array => $step['slug'] === null ? ['label' => $step['label']] : ['label' => $step['label'], 'href' => $url($step['slug'])], $trail),
            ['label' => $page->title],
        ];
    }

    /**
     * The key the sidebar persists under: it keeps its scroll position while
     * the reader stays in one version and tab.
     */
    private function persistKey(Project $project, ?Version $version, Navigation $navigation, ?NavigationTab $tab): string
    {
        $key = 'rubric-sidebar-'.$project->handle;

        if ($version !== null) {
            $key .= '-'.$version->label;
        }

        if ($tab !== null) {
            $key .= '-'.array_search($tab, $navigation->tabs(), true);
        }

        return $key;
    }

    /**
     * A previous or next link for the pager.
     *
     * @param  Closure(string): string  $url
     * @return array{title: string, href: string}|null
     */
    private function link(?Page $page, Closure $url): ?array
    {
        return $page === null ? null : ['title' => $page->title, 'href' => $url($page->slug)];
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

        return fn (string $slug): string => $this->rubric()->url($project->handle, $prefix.$slug);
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
            if (! $this->rubric()->allows($project, $version)) {
                continue;
            }

            $slug = $version->label === $current->label
                ? $page->slug
                : $this->rubric()->manifest($project, $version)->counterpart($page) ?? '';

            $menu[] = [
                'label' => $version->label,
                'href' => $this->urls($project, $versions, $version)($slug),
                'status' => $versions->status($version),
                'current' => $version->label === $current->label,
            ];
        }

        return $menu;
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
