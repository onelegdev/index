@props(['label', 'collapsible' => false, 'open' => true, 'href' => null, 'title' => null, 'badge' => null, 'current' => false])

@if ($collapsible)
    {{-- Flux's disclosure can't link its heading, so the index page leads the group.
         Flux's links don't track the current page, so the group matches the URL to open itself. --}}
    <flux:navlist.group
        :heading="$label"
        expandable
        :expanded="$open"
        data-rubric-nav-group
        x-data
        x-on:livewire:navigated.document="$nextTick(() => { if (! $el.hasAttribute('open') && [...$el.querySelectorAll('a[href]')].some((a) => a.href === location.origin + location.pathname)) $el.querySelector('button')?.click() })"
        :attributes="$attributes"
    >
        <ul class="contents">
            @if ($href)
                <li>
                    <x-rubric::nav.item :href="$href" :badge="$badge" :current="$current">{{ $title ?? $label }}</x-rubric::nav.item>
                </li>
            @endif

            {{ $slot }}
        </ul>
    </flux:navlist.group>
@else
    <flux:navlist.group :heading="$label" :attributes="$attributes->class('pt-4')">
        <ul class="contents">
            {{ $slot }}
        </ul>
    </flux:navlist.group>
@endif
