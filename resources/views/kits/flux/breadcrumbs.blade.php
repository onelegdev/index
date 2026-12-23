@props(['items' => []])

@if (count($items) > 0)
    <nav aria-label="{{ __('rubric::rubric.breadcrumbs') }}" data-rubric-breadcrumbs {{ $attributes }}>
        <flux:breadcrumbs>
            @foreach ($items as $item)
                @if ($loop->last)
                    <flux:breadcrumbs.item aria-current="page">{{ $item['label'] }}</flux:breadcrumbs.item>
                @elseif ($item['href'] ?? null)
                    <flux:breadcrumbs.item :href="$item['href']" wire:navigate>{{ $item['label'] }}</flux:breadcrumbs.item>
                @else
                    <flux:breadcrumbs.item>{{ $item['label'] }}</flux:breadcrumbs.item>
                @endif
            @endforeach
        </flux:breadcrumbs>
    </nav>
@endif
