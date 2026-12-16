@foreach ($items as $item)
    @if ($item instanceof \Onelegdev\Index\Content\NavigationGroup)
        <li>
            <x-index::nav.group
                :label="$item->label"
                :collapsible="$item->collapsible"
                :open="! $item->collapsed || $item->contains($current)"
                :href="$item->index ? $url((string) $item->index->slug) : null"
                :title="$item->index?->title"
                :badge="$item->index?->badge"
                :current="$item->index !== null && $item->index->slug === $current"
            >
                @include('index::partials.navigation', ['items' => $item->items])
            </x-index::nav.group>
        </li>
    @else
        <li>
            <x-index::nav.item :href="$url((string) $item->slug)" :badge="$item->badge" :current="$item->slug === $current">{{ $item->title }}</x-index::nav.item>
        </li>
    @endif
@endforeach
