@props(['status', 'href' => null])

@php
    $color = match ($status) {
        \Onelegdev\Index\Versions\VersionStatus::Unmaintained => 'red',
        \Onelegdev\Index\Versions\VersionStatus::Maintained => 'amber',
        default => 'sky',
    };
@endphp

<flux:callout role="status" data-status="{{ $status->value }}" :color="$color" icon="information-circle" inline :attributes="$attributes->class('mb-8')">
    <flux:callout.heading>{{ __('index::index.banner.'.$status->value) }}</flux:callout.heading>

    @if ($href)
        <x-slot name="actions">
            <flux:button size="sm" :href="$href" wire:navigate>{{ __('index::index.banner.latest') }}</flux:button>
        </x-slot>
    @endif
</flux:callout>
