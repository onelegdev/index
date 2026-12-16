@props(['label'])

<div {{ $attributes->class('pt-6') }}>
    <p class="mb-2 px-3 text-xs font-semibold tracking-wide text-zinc-950 uppercase dark:text-white">{{ $label }}</p>
    <ul class="space-y-0.5">
        {{ $slot }}
    </ul>
</div>
