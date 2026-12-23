@props(['markdown'])

@php
    $prompt = __('rubric::rubric.actions.prompt', ['url' => $markdown]);
@endphp

<div
    x-data="{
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
    data-rubric-page-actions
    {{ $attributes->class('inline-flex') }}
>
    <flux:button.group>
        <flux:button size="sm" icon="clipboard-document" x-on:click="copy()">
            <span x-text="copied ? @js(__('rubric::rubric.actions.copied')) : @js(__('rubric::rubric.actions.copy'))">{{ __('rubric::rubric.actions.copy') }}</span>
        </flux:button>

        <flux:dropdown align="end">
            <flux:button size="sm" icon="chevron-down" :aria-label="__('rubric::rubric.actions.more')" />

            <flux:menu>
                <flux:menu.item :href="$markdown" target="_blank" icon="document-text">{{ __('rubric::rubric.actions.markdown') }}</flux:menu.item>
                <flux:menu.item href="https://claude.ai/new?q={{ rawurlencode($prompt) }}" target="_blank" icon="arrow-top-right-on-square">{{ __('rubric::rubric.actions.claude') }}</flux:menu.item>
                <flux:menu.item href="https://chatgpt.com/?hints=search&q={{ rawurlencode($prompt) }}" target="_blank" icon="arrow-top-right-on-square">{{ __('rubric::rubric.actions.chatgpt') }}</flux:menu.item>
            </flux:menu>
        </flux:dropdown>
    </flux:button.group>
</div>
