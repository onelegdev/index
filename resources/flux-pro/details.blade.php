@props(['title' => null])

<flux:accordion :attributes="$attributes->class('my-6')">
    <flux:accordion.item>
        <flux:accordion.heading>{{ $title ?? __('rubric::rubric.details') }}</flux:accordion.heading>
        <flux:accordion.content class="[&>:first-child]:mt-0 [&>:last-child]:mb-0">{{ $slot }}</flux:accordion.content>
    </flux:accordion.item>
</flux:accordion>
