@props(['version'])

<x-rubric::badge {{ $attributes->merge(['data-rubric-since' => $version]) }}>{{ __('rubric::rubric.since', ['version' => $version]) }}</x-rubric::badge>
