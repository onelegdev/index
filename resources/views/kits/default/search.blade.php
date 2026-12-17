@props(['project', 'query' => '', 'results' => [], 'retryAfter' => null])

<div
    x-data="{
        active: 0,
        open() { this.$refs.dialog.showModal(); this.$nextTick(() => this.$refs.input.select()) },
        close() { this.$refs.dialog.close() },
        links() { return this.$refs.results ? [...this.$refs.results.querySelectorAll('a')] : [] },
        move(step) {
            const links = this.links()
            if (links.length === 0) return
            this.active = (this.active + step + links.length) % links.length
            links[this.active].scrollIntoView({ block: 'nearest' })
        },
        go() { this.links()[this.active]?.click() },
    }"
    x-on:keydown.window.meta.k.prevent="open()"
    x-on:keydown.window.ctrl.k.prevent="open()"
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
                x-on:input="active = 0"
                x-on:keydown.down.prevent="move(1)"
                x-on:keydown.up.prevent="move(-1)"
                x-on:keydown.enter.prevent="go()"
                placeholder="{{ __('index::index.search.placeholder') }}"
                aria-label="{{ __('index::index.search.label', ['project' => $project->title]) }}"
                autocomplete="off"
                spellcheck="false"
                class="h-12 w-full bg-transparent text-sm text-zinc-950 outline-none placeholder:text-zinc-400 dark:text-white [&::-webkit-search-cancel-button]:hidden"
            >
            <kbd class="font-sans text-xs text-zinc-400 dark:text-zinc-500">Esc</kbd>
        </div>

        @if ($results !== [])
            <ul x-ref="results" class="max-h-[60vh] overflow-y-auto p-2" role="listbox">
                @foreach ($results as $i => $result)
                    <li wire:key="{{ $result->url }}">
                        <a
                            href="{{ $result->url }}"
                            wire:navigate
                            x-on:click="close()"
                            x-on:mouseenter="active = {{ $i }}"
                            x-bind:data-active="active === {{ $i }}"
                            @if ($i === 0) data-active @endif
                            data-index-search-result
                            class="block rounded-md px-3 py-2 data-active:bg-zinc-100 dark:data-active:bg-zinc-800"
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
        @elseif ($retryAfter !== null)
            <p class="px-4 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">{{ trans_choice('index::index.search.throttled', $retryAfter, ['seconds' => $retryAfter]) }}</p>
        @elseif (mb_strlen(trim($query)) >= 2)
            <p class="px-4 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">{{ __('index::index.search.empty', ['query' => trim($query)]) }}</p>
        @endif
    </dialog>
</div>
