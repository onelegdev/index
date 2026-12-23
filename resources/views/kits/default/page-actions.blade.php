@props(['markdown'])

@php
    $prompt = __('rubric::rubric.actions.prompt', ['url' => $markdown]);
@endphp

<div
    x-data="{
        open: false,
        copied: false,
        async copy() {
            const text = fetch(@js($markdown)).then((response) => response.ok ? response.text() : Promise.reject(response))

            try {
                window.ClipboardItem
                    ? await navigator.clipboard.write([new ClipboardItem({ 'text/plain': text.then((markdown) => new Blob([markdown], { type: 'text/plain' })) })])
                    : await navigator.clipboard.writeText(await text)

                this.copied = true
                setTimeout(() => this.copied = false, 2000)
            } catch {
                // Without clipboard access, show the Markdown instead.
                window.open(@js($markdown), '_blank')
            }
        },
    }"
    x-on:keydown.escape.window="open = false"
    x-on:click.outside="open = false"
    data-rubric-page-actions
    {{ $attributes->class('relative inline-flex text-sm') }}
>
    <button
        type="button"
        x-on:click="copy()"
        class="flex items-center gap-1.5 rounded-l-md border border-zinc-200 px-2.5 py-1 font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-900"
    >
        <svg class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="5" y="5" width="8.5" height="8.5" rx="1.5" /><path d="M11 5V3.5A1.5 1.5 0 0 0 9.5 2h-6A1.5 1.5 0 0 0 2 3.5v6A1.5 1.5 0 0 0 3.5 11H5" /></svg>
        <span x-text="copied ? @js(__('rubric::rubric.actions.copied')) : @js(__('rubric::rubric.actions.copy'))">{{ __('rubric::rubric.actions.copy') }}</span>
    </button>

    <button
        type="button"
        x-on:click="open = ! open"
        x-bind:aria-expanded="open"
        aria-haspopup="true"
        aria-label="{{ __('rubric::rubric.actions.more') }}"
        class="rounded-r-md border border-l-0 border-zinc-200 px-1.5 text-zinc-500 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-900"
    >
        <svg class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4" /></svg>
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition.opacity
        class="absolute right-0 top-full z-20 mt-1 w-56 rounded-md border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-800 dark:bg-zinc-900"
    >
        @foreach ([
            [__('rubric::rubric.actions.markdown'), $markdown],
            [__('rubric::rubric.actions.claude'), 'https://claude.ai/new?q='.rawurlencode($prompt)],
            [__('rubric::rubric.actions.chatgpt'), 'https://chatgpt.com/?hints=search&q='.rawurlencode($prompt)],
        ] as [$label, $href])
            <a
                href="{{ $href }}"
                target="_blank"
                rel="noopener"
                class="flex items-center justify-between gap-2 rounded px-3 py-1.5 text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-white"
            >
                {{ $label }}
                <svg class="size-3 text-zinc-400" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M6 3h7v7M13 3 4 12" /></svg>
            </a>
        @endforeach
    </div>
</div>
