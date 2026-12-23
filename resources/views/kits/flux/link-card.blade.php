@props(['title', 'href', 'description' => null])

<a
    href="{{ $href }}"
    data-rubric-link-card
    @unless (\Illuminate\Support\Str::startsWith($href, ['http://', 'https://', '//'])) wire:navigate @endunless
    {{ $attributes->class('group my-6 block no-underline!') }}
>
    <flux:card class="flex items-center justify-between gap-4 text-sm group-hover:border-zinc-900/25 dark:group-hover:border-white/25">
        <span class="min-w-0">
            <flux:heading>{{ $title }}</flux:heading>

            @if ($description || trim((string) $slot) !== '')
                <flux:text class="mt-1">{{ $description ?? $slot }}</flux:text>
            @endif
        </span>

        <flux:icon.arrow-right variant="micro" class="shrink-0 text-zinc-400 group-hover:text-zinc-800 rtl:-scale-x-100 dark:group-hover:text-white" />
    </flux:card>
</a>
