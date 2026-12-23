@props(['title', 'href', 'description' => null])

<a
    href="{{ $href }}"
    data-rubric-link-card
    @unless (\Illuminate\Support\Str::startsWith($href, ['http://', 'https://', '//'])) wire:navigate @endunless
    {{ $attributes->class('group my-6 flex items-center justify-between gap-4 rounded-lg border border-zinc-200 p-5 text-sm no-underline! hover:border-zinc-400 dark:border-zinc-800 dark:hover:border-zinc-600') }}
>
    <span class="min-w-0">
        <span class="block font-semibold text-zinc-950 dark:text-white">{{ $title }}</span>

        @if ($description || trim((string) $slot) !== '')
            <span class="mt-1 block text-zinc-600 dark:text-zinc-400">{{ $description ?? $slot }}</span>
        @endif
    </span>

    <svg class="size-4 shrink-0 text-zinc-400 transition group-hover:translate-x-0.5 group-hover:text-zinc-950 rtl:-scale-x-100 dark:group-hover:text-white" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M3 8h10m-4-4 4 4-4 4" /></svg>
</a>
