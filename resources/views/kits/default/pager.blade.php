@props(['previous' => null, 'next' => null])

@if ($previous || $next)
    <nav aria-label="{{ __('rubric::rubric.pager') }}" {{ $attributes->class('mt-16 grid gap-4 border-t border-zinc-200 pt-8 sm:grid-cols-2 dark:border-zinc-800') }}>
        @if ($previous)
            <a href="{{ $previous['href'] }}" wire:navigate rel="prev" class="rounded-lg border border-zinc-200 p-4 hover:border-zinc-400 dark:border-zinc-800 dark:hover:border-zinc-600">
                <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('rubric::rubric.previous') }}</span>
                <span class="mt-1 block font-medium text-zinc-950 dark:text-white">&larr; {{ $previous['title'] }}</span>
            </a>
        @endif

        @if ($next)
            <a href="{{ $next['href'] }}" wire:navigate rel="next" class="rounded-lg border border-zinc-200 p-4 text-right hover:border-zinc-400 sm:col-start-2 dark:border-zinc-800 dark:hover:border-zinc-600">
                <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('rubric::rubric.next') }}</span>
                <span class="mt-1 block font-medium text-zinc-950 dark:text-white">{{ $next['title'] }} &rarr;</span>
            </a>
        @endif
    </nav>
@endif
