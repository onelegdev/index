<x-index::code-group>
@foreach ($panels as $panel)
<x-index::tab :label="$panel['label']">{{ $panel['content'] }}</x-index::tab>
@endforeach
</x-index::code-group>
