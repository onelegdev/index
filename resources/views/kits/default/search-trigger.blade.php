@props([])

{{-- Opens the search dialog, which listens for the rubric-search event. --}}
<button
    type="button"
    x-data
    x-on:click="$dispatch('rubric-search')"
    data-rubric-search-trigger
    {{ $attributes->class('flex items-center gap-2 rounded-md border border-zinc-200 px-3 py-1.5 text-sm text-zinc-500 hover:border-zinc-400 hover:text-zinc-700 dark:border-zinc-800 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-zinc-200') }}
>
    <svg class="size-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" /><path d="m13 13 4 4" stroke-linecap="round" /></svg>
    <span class="flex-1 text-left">{{ __('rubric::rubric.search.placeholder') }}</span>
    <kbd x-text="/Mac|iPhone|iPad/.test(navigator.platform) ? '⌘K' : 'Ctrl K'" class="font-sans text-xs text-zinc-400 dark:text-zinc-500">⌘K</kbd>
</button>
