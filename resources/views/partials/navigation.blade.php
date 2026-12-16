@foreach ($items as $item)
    @if ($item instanceof \Onelegdev\Index\Content\NavigationGroup)
        <li>
            <x-index::nav.group :label="$item->label">
                @include('index::partials.navigation', ['items' => $item->items])
            </x-index::nav.group>
        </li>
    @else
        @php($href = \Onelegdev\Index\Facades\Index::url($project->handle, (string) $item->slug))
        <li>
            <x-index::nav.item :href="$href" :badge="$item->badge" :current="request()->url() === $href">{{ $item->title }}</x-index::nav.item>
        </li>
    @endif
@endforeach
