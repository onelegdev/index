@foreach ($items as $item)
    @if ($item instanceof \Onelegdev\Rubric\Content\NavigationGroup)
        <li>
            <x-rubric::nav.group
                :label="$item->label"
                :collapsible="$item->collapsible"
                :open="! $item->collapsed || $item->contains($current)"
                :href="$item->index ? $url((string) $item->index->slug) : null"
                :title="$item->index?->title"
                :badge="$item->index?->badge"
                :current="$item->index !== null && $item->index->slug === $current"
            >
                @include('rubric::partials.navigation', ['items' => $item->items])
            </x-rubric::nav.group>
        </li>
    @else
        <li>
            <x-rubric::nav.item :href="$url((string) $item->slug)" :badge="$item->badge" :current="$item->slug === $current">{{ $item->title }}</x-rubric::nav.item>
        </li>
    @endif
@endforeach
