@php
    $link = fn (?\Onelegdev\Index\Content\Page $page): ?array => $page === null ? null : [
        'title' => $page->title,
        'href' => \Onelegdev\Index\Facades\Index::url($project->handle, $page->slug),
    ];
@endphp

<div
    data-index-project="{{ $project->handle }}"
    class="mx-auto flex w-full max-w-(--breakpoint-2xl) items-start gap-10 px-4 sm:px-6 lg:px-8"
>
    <aside class="sticky top-(--index-offset,3.5rem) hidden w-64 shrink-0 py-8 lg:block">
        @persist('index-sidebar-'.$project->handle)
            <x-index::sidebar :project="$project" :navigation="$navigation" class="max-h-[calc(100vh-var(--index-offset,3.5rem)-4rem)] overflow-y-auto pr-2" />
        @endpersist
    </aside>

    <div class="min-w-0 flex-1 py-8 lg:py-10">
        <details class="mb-8 rounded-lg border border-zinc-200 px-4 py-3 lg:hidden dark:border-zinc-800">
            <summary class="cursor-pointer text-sm font-semibold text-zinc-950 dark:text-white">{{ __('index::index.menu') }}</summary>
            <x-index::sidebar :project="$project" :navigation="$navigation" class="mt-4" />
        </details>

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

@if ($liveReload)
    <livewire:index-live-reload :project="$project->handle" :url="request()->fullUrl()" />
@endif
