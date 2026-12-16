<?php

declare(strict_types=1);

namespace Onelegdev\Index\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\View\ComponentAttributeBag;
use Illuminate\View\Factory;
use Livewire\Livewire;
use Onelegdev\Index\Index;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Sources\PathSource;

final class PageController
{
    public function __invoke(Request $request, Index $index, Renderer $renderer, Factory $views): View
    {
        $project = $index->project((string) $request->route('project'));
        $manifest = $index->manifest($project);
        $page = $manifest->page((string) $request->route('path'));

        abort_if($page === null, 404);

        $rendered = $renderer->render($page->body, $project->trusted);

        // Links between pages use wire:navigate, which needs Livewire's scripts.
        Livewire::forceAssetInjection();

        $content = $views->make('index::page', [
            'project' => $project,
            'navigation' => $manifest->navigation,
            'page' => $page,
            'rendered' => $rendered,
            'previous' => $manifest->previous($page),
            'next' => $manifest->next($page),
            'liveReload' => app()->environment('local') && $project->source instanceof PathSource,
        ])->render();

        $title = $page->slug === '' ? $project->title : $page->title.' · '.$project->title;

        // The project's layout, else the app's layout, else the standalone one.
        $layouts = $project->layout !== null
            ? [$project->layout]
            : ['layouts::app', 'components.layouts.app', 'index::layouts.standalone'];

        return $views->first($layouts, [
            'title' => $title,
            'description' => $page->frontMatter->description,
            'project' => $project,
            'slot' => new HtmlString($content),
            'attributes' => new ComponentAttributeBag,
        ]);
    }
}
