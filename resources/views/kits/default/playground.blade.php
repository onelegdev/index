@props(['playground', 'code', 'values' => null, 'preview' => null])

{{-- With values, the playground is live: controls change them through Livewire. --}}
<div data-rubric-playground-frame {{ $attributes->class('my-6') }}>
    <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800">
        @if ($preview)
            <div data-rubric-preview class="overflow-x-auto bg-white p-6 text-sm dark:bg-zinc-950">{{ $preview }}</div>
        @endif

        @if ($values !== null && $playground->props !== [])
            <div data-rubric-controls class="grid gap-4 border-t border-zinc-200 bg-zinc-50 p-4 text-sm sm:grid-cols-2 dark:border-zinc-800 dark:bg-zinc-900/60">
                @foreach ($playground->props as $prop)
                    @php($id = 'rubric-prop-'.$playground->name.'-'.$prop->name)

                    @if ($prop->type === \Onelegdev\Rubric\Examples\PropType::Boolean)
                        <label for="{{ $id }}" class="flex items-center gap-2 font-medium text-zinc-950 dark:text-white">
                            <input id="{{ $id }}" type="checkbox" wire:model.live="values.{{ $prop->name }}" class="size-4 rounded border-zinc-300 accent-indigo-600 dark:border-zinc-700">
                            <span class="font-mono text-xs">{{ $prop->name }}</span>
                        </label>
                    @else
                        <label for="{{ $id }}" class="grid gap-1">
                            <span class="font-mono text-xs font-medium text-zinc-950 dark:text-white">{{ $prop->name }}</span>

                            @if ($prop->type === \Onelegdev\Rubric\Examples\PropType::Select)
                                <select id="{{ $id }}" wire:model.live="values.{{ $prop->name }}" class="rounded-md border border-zinc-300 bg-white px-2 py-1.5 dark:border-zinc-700 dark:bg-zinc-950">
                                    @foreach ($prop->options as $option)
                                        <option value="{{ $option }}">{{ $option }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input id="{{ $id }}" type="text" maxlength="{{ $prop->max }}" wire:model.live.debounce.300ms="values.{{ $prop->name }}" class="rounded-md border border-zinc-300 bg-white px-2 py-1.5 dark:border-zinc-700 dark:bg-zinc-950">
                            @endif
                        </label>
                    @endif
                @endforeach
            </div>
        @endif

        <div @class(['[&>figure]:my-0 [&>figure]:rounded-none [&>figure]:border-0', 'border-t border-zinc-200 dark:border-zinc-800' => $preview || $values !== null])>
            {{ $code }}
        </div>
    </div>

    <x-rubric::props-table :props="$playground->props" />
</div>
