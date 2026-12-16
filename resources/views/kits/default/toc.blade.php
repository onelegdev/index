@props(['headings' => []])

@if (count($headings) > 0)
    <nav aria-labelledby="index-toc-title" {{ $attributes->class('text-sm') }}>
        <p id="index-toc-title" class="mb-3 font-semibold text-zinc-950 dark:text-white">{{ __('index::index.on_this_page') }}</p>

        <ul class="space-y-2 border-l border-zinc-200 dark:border-zinc-800">
            @foreach ($headings as $heading)
                <li>
                    <a
                        href="#{{ $heading->id }}"
                        @class([
                            '-ml-px block border-l border-transparent text-zinc-500 hover:border-zinc-400 hover:text-zinc-950 dark:text-zinc-400 dark:hover:border-zinc-500 dark:hover:text-white',
                            'pl-4' => $heading->level === 2,
                            'pl-7' => $heading->level > 2,
                        ])
                    >{{ $heading->text }}</a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
