<?php

use Livewire\Component;

new class extends Component
{
    public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }
};
?>

<div>
    {{-- #region usage --}}
    <x-widgets::button wire:click="increment">
        Clicked {{ $count }} times
    </x-widgets::button>
    {{-- #endregion --}}
</div>
