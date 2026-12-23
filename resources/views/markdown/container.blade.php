@if ($type === 'details')
<x-rubric::details :title="$title">{{ $content }}</x-rubric::details>
@else
<x-rubric::callout :variant="$type" :title="$title">{{ $content }}</x-rubric::callout>
@endif
