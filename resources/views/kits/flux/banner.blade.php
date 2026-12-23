@props(['status', 'href' => null])

@php
    $color = match ($status) {
        \Onelegdev\Rubric\Versions\VersionStatus::Unmaintained => 'red',
        \Onelegdev\Rubric\Versions\VersionStatus::Maintained => 'amber',
        default => 'sky',
    };
@endphp

<flux:callout role="status" data-status="{{ $status->value }}" :color="$color" icon="information-circle" inline :attributes="$attributes->class('mb-8')">
    <flux:callout.heading>{{ __('rubric::rubric.banner.'.$status->value) }}</flux:callout.heading>

    @if ($href)
        <x-slot name="actions">
            <flux:button size="sm" :href="$href" wire:navigate>{{ __('rubric::rubric.banner.latest') }}</flux:button>
        </x-slot>
    @endif
</flux:callout>
