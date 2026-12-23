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
    <div data-rubric-props {{ $attributes->class('my-6 overflow-x-auto') }}>
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-zinc-300 dark:border-zinc-700">
                    <th class="py-2 pr-4 font-semibold text-zinc-950 dark:text-white">{{ __('rubric::rubric.props.prop') }}</th>
                    <th class="py-2 pr-4 font-semibold text-zinc-950 dark:text-white">{{ __('rubric::rubric.props.type') }}</th>
                    <th class="py-2 pr-4 font-semibold text-zinc-950 dark:text-white">{{ __('rubric::rubric.props.default') }}</th>
                    <th class="py-2 font-semibold text-zinc-950 dark:text-white">{{ __('rubric::rubric.props.description') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($props as $prop)
                    <tr data-prop="{{ $prop->name }}" class="border-b border-zinc-200 align-top dark:border-zinc-800">
                        <td class="py-2 pr-4 font-mono text-xs text-zinc-950 dark:text-white">{{ $prop->name }}</td>
                        <td class="py-2 pr-4 font-mono text-xs">{{ $type($prop) }}</td>
                        <td class="py-2 pr-4 font-mono text-xs">{{ $default($prop) }}</td>
                        <td class="py-2">{{ $prop->description }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
