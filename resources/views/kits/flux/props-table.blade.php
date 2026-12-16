@props(['props' => []])

@php
    $type = fn (\Onelegdev\Index\Examples\PlaygroundProp $prop): string => match ($prop->type) {
        \Onelegdev\Index\Examples\PropType::Select => implode(' | ', array_map(fn (string $option): string => "'{$option}'", $prop->options)),
        \Onelegdev\Index\Examples\PropType::Boolean => 'bool',
        \Onelegdev\Index\Examples\PropType::Text => 'string',
    };
    $default = fn (\Onelegdev\Index\Examples\PlaygroundProp $prop): string => is_bool($prop->default) ? ($prop->default ? 'true' : 'false') : "'{$prop->default}'";
@endphp

@if (count($props) > 0)
    <flux:table data-index-props :attributes="$attributes->class('my-6')">
        <flux:table.columns>
            <flux:table.column>{{ __('index::index.props.prop') }}</flux:table.column>
            <flux:table.column>{{ __('index::index.props.type') }}</flux:table.column>
            <flux:table.column>{{ __('index::index.props.default') }}</flux:table.column>
            <flux:table.column>{{ __('index::index.props.description') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($props as $prop)
                <flux:table.row data-prop="{{ $prop->name }}">
                    <flux:table.cell class="font-mono text-xs">{{ $prop->name }}</flux:table.cell>
                    <flux:table.cell class="font-mono text-xs">{{ $type($prop) }}</flux:table.cell>
                    <flux:table.cell class="font-mono text-xs">{{ $default($prop) }}</flux:table.cell>
                    <flux:table.cell class="whitespace-normal">{{ $prop->description }}</flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
@endif
