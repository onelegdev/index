@props(['headings' => []])

@if (count($headings) > 0)
    <nav
        aria-labelledby="rubric-toc-title"
        x-data="{
            active: null,
            ids: @js(array_map(fn ($heading) => $heading->id, $headings)),
            update() {
                const headings = this.ids.map((id) => document.getElementById(id)).filter(Boolean)
                const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2

                let current = headings[0]
                for (const heading of headings) {
                    // Headings land 5rem below the top when jumped to; count those as reached.
                    if (heading.getBoundingClientRect().top <= 100) current = heading
                }

                this.active = (atBottom ? headings.at(-1) : current)?.id ?? null
            },
        }"
        x-init="update()"
        x-on:scroll.window.passive="update()"
        x-on:resize.window.passive="update()"
        {{ $attributes->class('text-sm') }}
    >
        <p id="rubric-toc-title" class="mb-3 font-semibold text-zinc-950 dark:text-white">{{ __('rubric::rubric.on_this_page') }}</p>

        <ul class="space-y-2 border-l border-zinc-200 dark:border-zinc-800">
            @foreach ($headings as $heading)
                <li>
                    <a
                        href="#{{ $heading->id }}"
                        x-bind:aria-current="active === @js($heading->id) ? 'location' : null"
                        @class([
                            '-ml-px block border-l border-transparent text-zinc-500 hover:border-zinc-400 hover:text-zinc-950 dark:text-zinc-400 dark:hover:border-zinc-500 dark:hover:text-white',
                            'aria-[current=location]:border-zinc-950 aria-[current=location]:font-medium aria-[current=location]:text-zinc-950 dark:aria-[current=location]:border-white dark:aria-[current=location]:text-white',
                            'pl-4' => $heading->level === 2,
                            'pl-7' => $heading->level > 2,
                        ])
                    >{{ $heading->text }}</a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
