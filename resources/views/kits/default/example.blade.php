@props(['preview', 'static' => false])

<div data-rubric-example {{ $attributes->class('my-6 overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800') }}>
    <div @class([
        'relative overflow-x-auto p-6 text-sm',
        'bg-white dark:bg-zinc-950' => ! $static,
        'bg-zinc-50 pt-9 dark:bg-zinc-900/60' => $static,
    ])>
        @if ($static)
            <span data-rubric-static class="absolute top-2 right-3 text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('rubric::rubric.examples.static') }}</span>
        @endif

        {{ $preview }}
    </div>

    <div class="border-t border-zinc-200 dark:border-zinc-800 [&>figure]:my-0 [&>figure]:rounded-none [&>figure]:border-0">
        {{ $slot }}
    </div>
</div>
