<x-rubric::code-group>
@foreach ($panels as $panel)
<x-rubric::tab :label="$panel['label']">{{ $panel['content'] }}</x-rubric::tab>
@endforeach
</x-rubric::code-group>
