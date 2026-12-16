@props([])

{{-- Opens the search dialog, which listens for the index-search event. --}}
<flux:input
    as="button"
    size="sm"
    icon="magnifying-glass"
    kbd="⌘K"
    :placeholder="__('index::index.search.placeholder')"
    x-data
    x-on:click="$dispatch('index-search')"
    data-index-search-trigger
    :attributes="$attributes"
/>
