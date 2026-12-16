@if ($type === 'details')
<x-index::details :title="$title">{{ $content }}</x-index::details>
@else
<x-index::callout :variant="$type" :title="$title">{{ $content }}</x-index::callout>
@endif
