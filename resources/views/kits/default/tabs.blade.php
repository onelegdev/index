@props(['sync' => null])

{{-- Each <x-rubric::tab> in the slot has registered itself by now. --}}
@php $panels = app(\Onelegdev\Rubric\Kits\Tabs::class)->take(); @endphp

<div
    data-rubric-tabs
    @if ($sync) data-sync="{{ $sync }}" @endif
    x-data="{
        active: 0,
        labels: @js(array_column($panels, 'label')),
        sync: @js($sync),
        select(index) {
            this.active = index;
            if (this.sync) this.$dispatch('rubric-tabs', { sync: this.sync, label: this.labels[index] });
        },
        move(step) {
            this.select((this.active + step + this.labels.length) % this.labels.length);
            this.$nextTick(() => this.$refs.tabs.children[this.active].focus());
        },
    }"
    x-on:rubric-tabs.window="if (sync && $event.detail.sync === sync && labels.includes($event.detail.label)) active = labels.indexOf($event.detail.label)"
    {{ $attributes->class('my-6') }}
>
    <div
        role="tablist"
        x-ref="tabs"
        x-on:keydown.right.prevent="move(1)"
        x-on:keydown.left.prevent="move(-1)"
        class="flex flex-wrap gap-x-4 border-b border-zinc-200 text-sm dark:border-zinc-800"
    >
        @foreach ($panels as $panel)
            <button
                type="button"
                role="tab"
                id="{{ $panel['id'] }}-tab"
                aria-controls="{{ $panel['id'] }}"
                aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                tabindex="{{ $loop->first ? '0' : '-1' }}"
                x-bind:aria-selected="active === {{ $loop->index }} ? 'true' : 'false'"
                x-bind:tabindex="active === {{ $loop->index }} ? 0 : -1"
                x-on:click="select({{ $loop->index }})"
                class="-mb-px shrink-0 border-b-2 border-transparent py-2 font-medium whitespace-nowrap text-zinc-500 hover:text-zinc-950 aria-selected:border-zinc-950 aria-selected:text-zinc-950 dark:text-zinc-400 dark:hover:text-white dark:aria-selected:border-white dark:aria-selected:text-white"
            >{{ $panel['label'] }}</button>
        @endforeach
    </div>

    <div class="mt-4">
        {{ $slot }}
    </div>
</div>
