@props([])

{{-- Opens the search dialog, which listens for the rubric-search event. --}}
<flux:input
    as="button"
    size="sm"
    icon="magnifying-glass"
    kbd="⌘K"
    :placeholder="__('rubric::rubric.search.placeholder')"
    x-data
    x-on:click="$dispatch('rubric-search')"
    data-rubric-search-trigger
    :attributes="$attributes"
/>
