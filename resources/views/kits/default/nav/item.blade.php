@props(['href', 'badge' => null, 'external' => false, 'current' => false])

<a
    href="{{ $href }}"
    @if ($external) target="_blank" rel="noopener" @else wire:navigate @endif
    @if ($current) data-current @endif
    {{ $attributes->class('flex items-center justify-between gap-2 rounded-md px-3 py-1.5 text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950 data-current:bg-zinc-100 data-current:font-medium data-current:text-zinc-950 dark:text-zinc-400 dark:hover:bg-zinc-800/70 dark:hover:text-white dark:data-current:bg-zinc-800/70 dark:data-current:text-white') }}
>
    <span>{{ $slot }}</span>

    @if ($badge)
        <x-index::badge>{{ $badge }}</x-index::badge>
    @elseif ($external)
        <svg class="size-3.5 shrink-0 text-zinc-400" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M6 3h7v7M13 3 3 13" /></svg>
    @endif
</a>
