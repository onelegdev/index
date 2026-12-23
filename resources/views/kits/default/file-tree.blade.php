@props(['entries' => []])

@php
    $draw = function (array $entries) use (&$draw): string {
        $html = '<ul class="my-0! list-none! pl-4! [&_li]:my-0!">';

        foreach ($entries as $entry) {
            $icon = $entry['directory']
                ? '<svg class="size-4 shrink-0 text-sky-500" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M1.5 3.5A1.5 1.5 0 0 1 3 2h3.38a1.5 1.5 0 0 1 1.06.44L8.56 3.5H13A1.5 1.5 0 0 1 14.5 5v7.5A1.5 1.5 0 0 1 13 14H3a1.5 1.5 0 0 1-1.5-1.5v-9Z" /></svg>'
                : '<svg class="size-4 shrink-0 text-zinc-400" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.25" aria-hidden="true"><path d="M4 1.75h5L12.25 5v9.25H4z M9 1.75V5h3.25" /></svg>';

            $html .= '<li'.($entry['directory'] ? ' data-directory' : '').($entry['highlighted'] ? ' data-highlighted' : '').'>'
                .'<span class="flex items-center gap-1.5 py-0.5">'.$icon
                .'<span class="'.($entry['highlighted'] ? 'rounded bg-amber-300/25 px-1 font-semibold text-zinc-950 dark:text-white' : 'text-zinc-800 dark:text-zinc-200').'">'.e($entry['name']).($entry['directory'] ? '/' : '').'</span>'
                .($entry['comment'] !== '' ? '<span class="ml-2 font-sans text-zinc-500 dark:text-zinc-400">'.e($entry['comment']).'</span>' : '')
                .'</span>'
                .($entry['children'] !== [] ? $draw($entry['children']) : '')
                .'</li>';
        }

        return $html.'</ul>';
    };
@endphp

@if (count($entries) > 0)
    <div data-rubric-file-tree {{ $attributes->class('my-6 overflow-x-auto rounded-lg border border-zinc-200 bg-zinc-50 py-3 pr-4 font-mono text-[0.8125rem] leading-6 dark:border-zinc-800 dark:bg-zinc-900 [&>ul]:pl-4!') }}>
        {!! $draw($entries) !!}
    </div>
@endif
