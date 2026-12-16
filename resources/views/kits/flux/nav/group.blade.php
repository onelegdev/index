@props(['label'])

<flux:navlist.group :heading="$label" :attributes="$attributes->class('pt-4')">
    <ul class="contents">
        {{ $slot }}
    </ul>
</flux:navlist.group>
