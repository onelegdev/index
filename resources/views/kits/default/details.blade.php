@props(['title' => null])

<details {{ $attributes->class('my-6 rounded-lg border border-zinc-200 px-4 py-3 text-sm dark:border-zinc-800') }}>
    <summary class="cursor-pointer font-semibold text-zinc-900 dark:text-white">{{ $title ?? __('rubric::rubric.details') }}</summary>
    <div class="mt-3 [&>:first-child]:mt-0 [&>:last-child]:mb-0">
        {{ $slot }}
    </div>
</details>
