@props(['status', 'href' => null])

@php
    $tone = match ($status) {
        \Onelegdev\Rubric\Versions\VersionStatus::Unmaintained => 'border-red-300 bg-red-50 text-red-900 dark:border-red-500/40 dark:bg-red-950/40 dark:text-red-200',
        \Onelegdev\Rubric\Versions\VersionStatus::Maintained => 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-500/40 dark:bg-amber-950/40 dark:text-amber-200',
        default => 'border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-500/40 dark:bg-sky-950/40 dark:text-sky-200',
    };
@endphp

<div role="status" data-status="{{ $status->value }}" {{ $attributes->class(['mb-8 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-lg border px-4 py-3 text-sm', $tone]) }}>
    <p>{{ __('rubric::rubric.banner.'.$status->value) }}</p>

    @if ($href)
        <a href="{{ $href }}" wire:navigate class="font-semibold underline underline-offset-2">{{ __('rubric::rubric.banner.latest') }} &rarr;</a>
    @endif
</div>
