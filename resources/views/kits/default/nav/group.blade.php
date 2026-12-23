@props(['label', 'collapsible' => false, 'open' => true, 'href' => null, 'title' => null, 'badge' => null, 'current' => false])

@if ($collapsible)
    {{-- The sidebar persists across pages, so the group around the new page opens itself. --}}
    <details
        data-rubric-nav-group
        @if ($open) open @endif
        x-data
        x-on:livewire:navigated.document="$nextTick(() => { if ($el.querySelector('[data-current]')) $el.open = true })"
        {{ $attributes }}
    >
        <summary class="-ml-px flex cursor-pointer list-none items-center gap-2 border-l border-transparent py-1 pr-2 pl-4 font-medium text-zinc-700 hover:text-zinc-950 has-data-current:border-zinc-950 dark:text-zinc-300 dark:hover:text-white dark:has-data-current:border-white [&::-webkit-details-marker]:hidden">
            @if ($href)
                <a
                    href="{{ $href }}"
                    wire:navigate
                    @if ($current) data-current @endif
                    class="flex min-w-0 flex-1 items-center justify-between gap-2 data-current:text-zinc-950 dark:data-current:text-white"
                >
                    <span>{{ $label }}</span>

                    @if ($badge)
                        <x-rubric::badge>{{ $badge }}</x-rubric::badge>
                    @endif
                </a>
            @else
                <span class="min-w-0 flex-1">{{ $label }}</span>
            @endif

            <svg class="size-3.5 shrink-0 text-zinc-400 transition-transform [details[open]>summary>&]:rotate-90" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m6 4 4 4-4 4" /></svg>
        </summary>

        <ul class="ml-4 border-l border-zinc-200 dark:border-zinc-800">
            {{ $slot }}
        </ul>
    </details>
@else
    <div {{ $attributes->class('pt-6') }}>
        <p class="mb-2 text-xs font-semibold tracking-wide text-zinc-950 uppercase dark:text-white">{{ $label }}</p>
        <ul class="border-l border-zinc-200 dark:border-zinc-800">
            {{ $slot }}
        </ul>
    </div>
@endif
