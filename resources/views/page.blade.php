@php
    $link = fn (?\Onelegdev\Index\Content\Page $page): ?array => $page === null ? null : [
        'title' => $page->title,
        'href' => $url($page->slug),
    ];

    // With tabs, the sidebar lists the tab that holds the page.
    $tab = $navigation->tab($page->slug);
    $tabs = array_map(fn (\Onelegdev\Index\Content\NavigationTab $each): array => [
        'label' => $each->label,
        'href' => $url((string) $each->first()),
        'current' => $each === $tab,
    ], $navigation->tabs());
    $sidebar = $navigation->within($tab);

    // The sidebar persists while the reader stays in one version and tab.
    $persist = 'index-sidebar-'.$project->handle.($version === null ? '' : '-'.$version->label).($tab === null ? '' : '-'.array_search($tab, $navigation->tabs(), true));
@endphp

@if ($tabs !== [])
    <x-index::nav.tabs :tabs="$tabs" class="mx-auto w-full max-w-(--breakpoint-2xl) px-4 sm:px-6 lg:px-8" />
@endif

<div
    data-index-project="{{ $project->handle }}"
    @if ($version) data-index-version="{{ $version->label }}" @endif
    class="mx-auto flex w-full max-w-(--breakpoint-2xl) items-start gap-10 px-4 sm:px-6 lg:px-8"
>
    <aside class="sticky top-(--index-offset,3.5rem) hidden w-64 shrink-0 py-8 lg:block">
        <x-index::search-trigger class="mb-3 w-full" />

        <x-index::version-switcher :versions="$versions" :current="$version" class="mb-6 pr-2" />

        @persist($persist)
            <x-index::sidebar :project="$project" :navigation="$sidebar" :url="$url" :current="$page->slug" class="max-h-[calc(100vh-var(--index-offset,3.5rem)-4rem)] overflow-y-auto pr-2" />
        @endpersist
    </aside>

    <div class="min-w-0 flex-1 py-8 lg:py-10">
        <details class="mb-8 rounded-lg border border-zinc-200 px-4 py-3 lg:hidden dark:border-zinc-800">
            <summary class="cursor-pointer text-sm font-semibold text-zinc-950 dark:text-white">{{ __('index::index.menu') }}</summary>
            <x-index::version-switcher :versions="$versions" :current="$version" class="mt-4" />
            <x-index::sidebar :project="$project" :navigation="$sidebar" :url="$url" :current="$page->slug" class="mt-4" />
        </details>

        <div class="mb-6 flex items-center gap-3">
            <x-index::search-trigger class="min-w-0 flex-1 lg:hidden" />
            <x-index::page-actions :markdown="$markdown" class="ml-auto" />
        </div>

        @if ($status?->hasBanner())
            <x-index::banner :status="$status" :href="$banner" />
        @endif

        @if ($page->frontMatter->since)
            <x-index::since :version="$page->frontMatter->since" class="mb-4" />
        @endif

        <article>
            <x-index::prose>
                @unless ($rendered->hasTitle)
                    <h1>{{ $page->title }}</h1>
                @endunless

                {!! $rendered->html !!}
            </x-index::prose>
        </article>

        <x-index::pager :previous="$link($previous)" :next="$link($next)" />
    </div>

    <aside class="sticky top-(--index-offset,3.5rem) hidden w-56 shrink-0 py-10 xl:block">
        <x-index::toc :headings="$rendered->headings" />
    </aside>
</div>

<livewire:index-search :project="$project->handle" :version="$version?->label" />

@if ($liveReload)
    <livewire:index-live-reload :project="$project->handle" :version="$version?->label" :url="request()->fullUrl()" />
@endif
