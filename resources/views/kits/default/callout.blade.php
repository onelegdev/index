@props(['variant' => 'note', 'title' => null])

@php
    $variants = [
        'note' => ['border-zinc-300 bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-900', 'text-zinc-900 dark:text-white'],
        'info' => ['border-sky-400 bg-sky-50 dark:border-sky-500 dark:bg-sky-950/40', 'text-sky-900 dark:text-sky-200'],
        'tip' => ['border-emerald-400 bg-emerald-50 dark:border-emerald-500 dark:bg-emerald-950/40', 'text-emerald-900 dark:text-emerald-200'],
        'warning' => ['border-amber-400 bg-amber-50 dark:border-amber-500 dark:bg-amber-950/40', 'text-amber-900 dark:text-amber-200'],
        'danger' => ['border-red-400 bg-red-50 dark:border-red-500 dark:bg-red-950/40', 'text-red-900 dark:text-red-200'],
    ];

    $variant = array_key_exists($variant, $variants) ? $variant : 'note';
    [$box, $heading] = $variants[$variant];
@endphp

<div role="note" data-variant="{{ $variant }}" {{ $attributes->class(['my-6 rounded-r-lg border-l-4 px-4 py-3 text-sm', $box]) }}>
    <p class="mt-0! mb-1! font-semibold {{ $heading }}">{{ $title ?? __('rubric::rubric.callouts.'.$variant) }}</p>
    <div class="[&>:first-child]:mt-0 [&>:last-child]:mb-0">
        {{ $slot }}
    </div>
</div>
