@props(['variant' => 'note', 'title' => null])

@php
    $variants = [
        'note' => ['zinc', 'information-circle'],
        'info' => ['sky', 'information-circle'],
        'tip' => ['emerald', 'light-bulb'],
        'warning' => ['amber', 'exclamation-triangle'],
        'danger' => ['red', 'x-circle'],
    ];

    $variant = array_key_exists($variant, $variants) ? $variant : 'note';
    [$color, $icon] = $variants[$variant];
@endphp

<flux:callout role="note" data-variant="{{ $variant }}" :color="$color" :icon="$icon" :attributes="$attributes->class('my-6')">
    <flux:callout.heading>{{ $title ?? __('rubric::rubric.callouts.'.$variant) }}</flux:callout.heading>
    <flux:callout.text class="[&>:first-child]:mt-0 [&>:last-child]:mb-0">{{ $slot }}</flux:callout.text>
</flux:callout>
