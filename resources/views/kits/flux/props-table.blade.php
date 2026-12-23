@props(['props' => []])

@php
    $type = fn (\Onelegdev\Rubric\Examples\PlaygroundProp $prop): string => match ($prop->type) {
        \Onelegdev\Rubric\Examples\PropType::Select => implode(' | ', array_map(fn (string $option): string => "'{$option}'", $prop->options)),
        \Onelegdev\Rubric\Examples\PropType::Boolean => 'bool',
        \Onelegdev\Rubric\Examples\PropType::Text => 'string',
    };
    $default = fn (\Onelegdev\Rubric\Examples\PlaygroundProp $prop): string => is_bool($prop->default) ? ($prop->default ? 'true' : 'false') : "'{$prop->default}'";
@endphp

@if (count($props) > 0)
    <flux:table data-rubric-props :attributes="$attributes->class('my-6')">
        <flux:table.columns>
            <flux:table.column>{{ __('rubric::rubric.props.prop') }}</flux:table.column>
            <flux:table.column>{{ __('rubric::rubric.props.type') }}</flux:table.column>
            <flux:table.column>{{ __('rubric::rubric.props.default') }}</flux:table.column>
            <flux:table.column>{{ __('rubric::rubric.props.description') }}</flux:table.column>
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
