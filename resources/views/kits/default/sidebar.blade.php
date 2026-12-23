@props(['project', 'navigation', 'url', 'current' => null])

<nav
    aria-label="{{ $project->title }}"
    wire:navigate:scroll
    {{ $attributes->class('text-sm') }}
>
    @if ($navigation->pinned !== [])
        <div class="mb-6 border-b border-zinc-200 pb-6 dark:border-zinc-800">
            <ul class="border-l border-zinc-200 dark:border-zinc-800">
                @foreach ($navigation->pinned as $link)
                    <li>
                        <x-rubric::nav.item :href="$link->url" :external="preg_match('#^([a-z][a-z0-9+.-]*:)?//#i', $link->url) === 1">
                            {{ $link->title }}
                        </x-rubric::nav.item>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Links mark the current page on the line along their list; the top level has no line, only room for the mark. --}}
    <ul class="border-l border-transparent">
        @include('rubric::partials.navigation', ['items' => $navigation->items, 'url' => $url, 'current' => $current])
    </ul>
</nav>
