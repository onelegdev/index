@props(['project', 'navigation', 'url', 'current' => null])

<flux:navlist aria-label="{{ $project->title }}" wire:navigate:scroll :attributes="$attributes">
    @if ($navigation->pinned !== [])
        <ul class="mb-4 border-b border-zinc-200 pb-4 dark:border-zinc-800">
            @foreach ($navigation->pinned as $link)
                <li>
                    <x-rubric::nav.item :href="$link->url" :external="preg_match('#^([a-z][a-z0-9+.-]*:)?//#i', $link->url) === 1">
                        {{ $link->title }}
                    </x-rubric::nav.item>
                </li>
            @endforeach
        </ul>
    @endif

    <ul>
        @include('rubric::partials.navigation', ['items' => $navigation->items, 'url' => $url, 'current' => $current])
    </ul>
</flux:navlist>
