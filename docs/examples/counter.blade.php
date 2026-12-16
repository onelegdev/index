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

<div class="flex items-center gap-4">
    {{-- #region usage --}}
    <button type="button" wire:click="increment" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-500">
        Clicked {{ $count }} {{ $count === 1 ? 'time' : 'times' }}
    </button>
    {{-- #endregion --}}
</div>
