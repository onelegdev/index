@props(['columns' => [], 'rows' => []])

<flux:table data-rubric-table :attributes="$attributes->class('my-6')">
    @if (count($columns) > 0)
        <flux:table.columns>
            @foreach ($columns as $column)
                <flux:table.column>{{ $column }}</flux:table.column>
            @endforeach
        </flux:table.columns>
    @endif

    <flux:table.rows>
        @foreach ($rows as $row)
            <flux:table.row>
                @foreach ($row as $cell)
                    <flux:table.cell class="whitespace-normal">{{ $cell }}</flux:table.cell>
                @endforeach
            </flux:table.row>
        @endforeach
    </flux:table.rows>
</flux:table>
