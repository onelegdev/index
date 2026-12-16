@props(['label', 'collapsible' => false, 'open' => true, 'href' => null, 'title' => null, 'badge' => null, 'current' => false])

@if ($collapsible)
    {{-- The sidebar persists across pages, so the group around the new page opens itself. --}}
    <details
        data-index-nav-group
        @if ($open) open @endif
        x-data
        x-on:livewire:navigated.document="$nextTick(() => { if ($el.querySelector('[data-current]')) $el.open = true })"
        {{ $attributes }}
    >
        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-md px-3 py-1.5 font-medium text-zinc-700 hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800/70 dark:hover:text-white [&::-webkit-details-marker]:hidden">
            @if ($href)
                <a
                    href="{{ $href }}"
                    wire:navigate
                    @if ($current) data-current @endif
                    class="flex min-w-0 flex-1 items-center justify-between gap-2 data-current:text-zinc-950 dark:data-current:text-white"
                >
                    <span>{{ $label }}</span>

                    @if ($badge)
                        <x-index::badge>{{ $badge }}</x-index::badge>
                    @endif
                </a>
            @else
                <span class="min-w-0 flex-1">{{ $label }}</span>
            @endif

            <svg class="size-3.5 shrink-0 text-zinc-400 transition-transform [details[open]>summary>&]:rotate-90" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m6 4 4 4-4 4" /></svg>
        </summary>

        <ul class="mt-0.5 ml-3 space-y-0.5 border-l border-zinc-200 pl-2 dark:border-zinc-800">
            {{ $slot }}
        </ul>
    </details>
@else
    <div {{ $attributes->class('pt-6') }}>
        <p class="mb-2 px-3 text-xs font-semibold tracking-wide text-zinc-950 uppercase dark:text-white">{{ $label }}</p>
        <ul class="space-y-0.5">
            {{ $slot }}
        </ul>
    </div>
@endif
