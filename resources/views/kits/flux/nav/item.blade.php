@props(['href', 'badge' => null, 'external' => false, 'current' => false])

<flux:navlist.item
    :href="$href"
    :current="$current"
    :badge="$badge"
    :icon:trailing="$external && ! $badge ? 'arrow-up-right' : null"
    :attributes="$attributes->merge($external ? ['target' => '_blank', 'rel' => 'noopener'] : ['wire:navigate' => true])"
>{{ $slot }}</flux:navlist.item>
