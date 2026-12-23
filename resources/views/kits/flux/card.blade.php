@props(['title' => null])

<flux:card data-rubric-card :attributes="$attributes->class('my-6 text-sm')">
    @if ($title)
        <flux:heading class="mb-2">{{ $title }}</flux:heading>
    @endif

    <div class="[&>:first-child]:mt-0 [&>:last-child]:mb-0">
        {{ $slot }}
    </div>
</flux:card>
