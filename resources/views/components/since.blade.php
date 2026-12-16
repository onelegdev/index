@props(['version'])

<x-index::badge {{ $attributes->merge(['data-index-since' => $version]) }}>{{ __('index::index.since', ['version' => $version]) }}</x-index::badge>
