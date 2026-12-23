@props(['playground', 'code', 'values' => null, 'preview' => null])

{{-- With values, the playground is live: controls change them through Livewire. --}}
@php
    // Flux's form controls read $errors, which only the web middleware shares.
    if (view()->shared('errors') === null) {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
    }
@endphp

<div data-rubric-playground-frame {{ $attributes->class('my-6') }}>
    <flux:card class="overflow-hidden p-0!">
        @if ($preview)
            <div data-rubric-preview class="overflow-x-auto p-6 text-sm">{{ $preview }}</div>
        @endif

        @if ($values !== null && $playground->props !== [])
            <div data-rubric-controls class="grid gap-4 border-t border-zinc-200 p-4 sm:grid-cols-2 dark:border-zinc-700">
                @foreach ($playground->props as $prop)
                    @if ($prop->type === \Onelegdev\Rubric\Examples\PropType::Boolean)
                        <flux:switch :label="$prop->name" wire:model.live="values.{{ $prop->name }}" />
                    @elseif ($prop->type === \Onelegdev\Rubric\Examples\PropType::Select)
                        <flux:select :label="$prop->name" size="sm" wire:model.live="values.{{ $prop->name }}">
                            @foreach ($prop->options as $option)
                                <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @else
                        <flux:input :label="$prop->name" size="sm" :maxlength="$prop->max" wire:model.live.debounce.300ms="values.{{ $prop->name }}" />
                    @endif
                @endforeach
            </div>
        @endif

        <div @class(['[&>figure]:my-0 [&>figure]:rounded-none [&>figure]:border-0', 'border-t border-zinc-200 dark:border-zinc-700' => $preview || $values !== null])>
            {{ $code }}
        </div>
    </flux:card>

    <x-rubric::props-table :props="$playground->props" />
</div>
