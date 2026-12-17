{{-- Not .visible: Livewire pauses that while the element is outside the viewport, and a hidden element always is. Background tabs already poll at 5% of the rate. --}}
<div wire:poll.1s="check" hidden></div>
