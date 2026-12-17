@props(['project', 'query' => '', 'results' => [], 'retryAfter' => null])

{{--
    A combobox: focus stays in the input, and aria-activedescendant names the
    selected option. The selection lives in the DOM (aria-selected), not in
    Alpine state, so a Livewire update that brings new results also brings
    their selection, the first option, from the server.
--}}
<div
    x-data="{
        open() { this.$refs.dialog.showModal(); this.$nextTick(() => this.$refs.input.select()) },
        close() { this.$refs.dialog.close() },
        options() { return [...this.$refs.dialog.querySelectorAll('[role=option]')] },
        select(index) {
            const options = this.options()
            if (options.length === 0) return
            options.forEach((option, i) => option.setAttribute('aria-selected', i === index ? 'true' : 'false'))
            this.$refs.input.setAttribute('aria-activedescendant', options[index].id)
            options[index].scrollIntoView({ block: 'nearest' })
        },
        move(step) {
            const options = this.options()
            if (options.length === 0) return
            const current = options.findIndex((option) => option.getAttribute('aria-selected') === 'true')
            this.select((Math.max(current, 0) + step + options.length) % options.length)
        },
        go() { this.$refs.dialog.querySelector('[role=option][aria-selected=true]')?.click() },
        shortcut(event) {
            if (event.defaultPrevented || event.isComposing || event.key?.toLowerCase() !== 'k') return
            if (event.shiftKey || event.altKey) return
            const mac = /Mac|iPhone|iPad/.test(navigator.platform)
            if (mac ? ! event.metaKey || event.ctrlKey : ! event.ctrlKey || event.metaKey) return
            if (event.target.isContentEditable || event.target.closest?.('textarea')) return
            event.preventDefault()
            this.open()
        },
    }"
    {{--
        ⌘K on macOS, Ctrl K elsewhere, and nothing else: on macOS Ctrl K deletes
        to the end of a line, and other modifiers belong to the browser. Docs can
        sit in an app's layout beside its components and live examples, so the
        shortcut leaves editors and keys a component has already handled alone.
    --}}
    x-on:keydown.window="shortcut($event)"
    x-on:index-search.window="open()"
>
    {{-- wire:ignore.self keeps the dialog open while Livewire updates its results. --}}
    <dialog
        x-ref="dialog"
        wire:ignore.self
        aria-label="{{ __('index::index.search.label', ['project' => $project->title]) }}"
        x-on:click.self="close()"
        class="m-auto mt-[12vh] w-[calc(100%-2rem)] max-w-xl overflow-hidden rounded-xl border border-zinc-200 bg-white p-0 text-zinc-700 shadow-2xl backdrop:bg-zinc-950/40 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300"
    >
        <div class="flex items-center gap-3 border-b border-zinc-200 px-4 dark:border-zinc-800">
            <svg class="size-4 shrink-0 text-zinc-400" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" /><path d="m13 13 4 4" stroke-linecap="round" /></svg>
            <input
                x-ref="input"
                type="search"
                wire:model.live.debounce.200ms="query"
                x-on:keydown.down.prevent="move(1)"
                x-on:keydown.up.prevent="move(-1)"
                x-on:keydown.enter.prevent="go()"
                placeholder="{{ __('index::index.search.placeholder') }}"
                aria-label="{{ __('index::index.search.label', ['project' => $project->title]) }}"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="index-search-results"
                aria-expanded="{{ $results !== [] ? 'true' : 'false' }}"
                @if ($results !== []) aria-activedescendant="index-search-result-0" @endif
                autocomplete="off"
                spellcheck="false"
                class="h-12 w-full bg-transparent text-sm text-zinc-950 outline-none placeholder:text-zinc-400 dark:text-white [&::-webkit-search-cancel-button]:hidden"
            >
            <kbd class="font-sans text-xs text-zinc-400 dark:text-zinc-500">Esc</kbd>
        </div>

        <ul
            id="index-search-results"
            role="listbox"
            aria-label="{{ __('index::index.search.label', ['project' => $project->title]) }}"
            @class(['max-h-[60vh] overflow-y-auto p-2', 'hidden' => $results === []])
        >
            @foreach ($results as $i => $result)
                <li role="none" wire:key="{{ $result->url }}">
                    <a
                        id="index-search-result-{{ $i }}"
                        href="{{ $result->url }}"
                        role="option"
                        aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                        tabindex="-1"
                        wire:navigate
                        x-on:click="close()"
                        x-on:mouseenter="select({{ $i }})"
                        data-index-search-result
                        class="block rounded-md px-3 py-2 aria-selected:bg-zinc-100 dark:aria-selected:bg-zinc-800"
                    >
                        <span class="block text-sm font-medium text-zinc-950 dark:text-white">
                            {{ $result->title }}@if ($result->heading)<span class="text-zinc-400"> › </span>{{ $result->heading }}@endif
                        </span>
                        @if ($result->excerpt->toHtml() !== '')
                            <span class="mt-0.5 block truncate text-xs text-zinc-500 dark:text-zinc-400 [&_mark]:bg-transparent [&_mark]:font-semibold [&_mark]:text-zinc-950 dark:[&_mark]:text-white">{{ $result->excerpt }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>

        {{-- Always in the dialog, so screen readers announce what each query found. --}}
        <div role="status" data-index-search-status>
            @if ($results !== [])
                <span class="sr-only">{{ trans_choice('index::index.search.results', count($results), ['count' => count($results)]) }}</span>
            @elseif ($retryAfter !== null)
                <p class="px-4 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">{{ trans_choice('index::index.search.throttled', $retryAfter, ['seconds' => $retryAfter]) }}</p>
            @elseif (mb_strlen(trim($query)) >= 2)
                <p class="px-4 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">{{ __('index::index.search.empty', ['query' => trim($query)]) }}</p>
            @endif
        </div>
    </dialog>
</div>
