@props(['columns' => [], 'rows' => []])

<div data-rubric-table {{ $attributes->class('my-6 overflow-x-auto') }}>
    <table class="my-0! w-full text-left text-sm">
        @if (count($columns) > 0)
            <thead>
                <tr class="border-b border-zinc-300 dark:border-zinc-700">
                    @foreach ($columns as $column)
                        <th class="py-2 pr-4 font-semibold text-zinc-950 last:pr-0 dark:text-white">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
        @endif

        <tbody>
            @foreach ($rows as $row)
                <tr class="border-b border-zinc-200 align-top dark:border-zinc-800">
                    @foreach ($row as $cell)
                        <td class="py-2 pr-4 last:pr-0">{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
