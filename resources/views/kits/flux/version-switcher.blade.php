@props(['versions' => [], 'current' => null])

@php
    $releases = array_values(array_filter($versions, fn (array $entry): bool => $entry['status'] !== \Onelegdev\Rubric\Versions\VersionStatus::PreRelease));
    $preReleases = array_values(array_filter($versions, fn (array $entry): bool => $entry['status'] === \Onelegdev\Rubric\Versions\VersionStatus::PreRelease));
@endphp

@if (count($versions) > 1)
    <flux:dropdown :attributes="$attributes">
        <flux:button size="sm" icon:trailing="chevron-down" class="w-full justify-between!" aria-label="{{ __('rubric::rubric.versions.label') }}">{{ $current?->label }}</flux:button>

        <flux:menu>
            @foreach (['' => $releases, __('rubric::rubric.versions.pre_releases') => $preReleases] as $heading => $entries)
                @if ($entries !== [])
                    @if ($heading !== '')
                        <flux:menu.separator />
                        <flux:menu.heading>{{ $heading }}</flux:menu.heading>
                    @endif

                    @foreach ($entries as $entry)
                        <flux:menu.item
                            :href="$entry['href']"
                            wire:navigate
                            data-version="{{ $entry['label'] }}"
                            :aria-current="$entry['current'] ? 'page' : null"
                            :data-current="$entry['current'] ?: null"
                        >
                            {{ $entry['label'] }}

                            @if (in_array($entry['status'], [\Onelegdev\Rubric\Versions\VersionStatus::Latest, \Onelegdev\Rubric\Versions\VersionStatus::Next], true))
                                <x-slot name="suffix"><x-rubric::badge>{{ __('rubric::rubric.versions.'.$entry['status']->value) }}</x-rubric::badge></x-slot>
                            @elseif ($entry['status'] === \Onelegdev\Rubric\Versions\VersionStatus::Unmaintained)
                                <x-slot name="suffix">{{ __('rubric::rubric.versions.unmaintained') }}</x-slot>
                            @endif
                        </flux:menu.item>
                    @endforeach
                @endif
            @endforeach
        </flux:menu>
    </flux:dropdown>
@endif
