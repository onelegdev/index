@props(['title' => null])

<div data-rubric-card {{ $attributes->class('my-6 rounded-lg border border-zinc-200 p-5 text-sm dark:border-zinc-800') }}>
    @if ($title)
        <p class="mt-0! mb-2! font-semibold text-zinc-950 dark:text-white">{{ $title }}</p>
    @endif

    <div class="[&>:first-child]:mt-0 [&>:last-child]:mb-0">
        {{ $slot }}
    </div>
</div>
