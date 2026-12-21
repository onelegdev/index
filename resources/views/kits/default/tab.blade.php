@props(['label'])

@php $tab = app(\Onelegdev\Index\Kits\Tabs::class)->add($label); @endphp

<div
    role="tabpanel"
    id="{{ $tab['id'] }}"
    aria-labelledby="{{ $tab['id'] }}-tab"
    data-index-tab="{{ $label }}"
    x-show="active === {{ $tab['index'] }}"
    @if ($tab['index'] > 0) x-cloak @endif
    {{ $attributes->class('[&>:first-child]:mt-0 [&>:last-child]:mb-0') }}
>
    {{ $slot }}
</div>
