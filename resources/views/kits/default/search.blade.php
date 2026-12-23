@props(['project', 'query' => '', 'results' => [], 'retryAfter' => null])

{{-- open() and close() run in the combobox's scope, inside the dialog, so they find it from there. --}}
<div
    x-data="{
        open() {
            const dialog = this.$el.closest('dialog')
            dialog.showModal()
            this.$nextTick(() => dialog.querySelector('[role=combobox]').select())
        },
        close() { this.$el.closest('dialog').close() },
    }"
>
    {{-- wire:ignore.self keeps the dialog open while Livewire updates its results. --}}
    <dialog
        wire:ignore.self
        aria-label="{{ __('rubric::rubric.search.label', ['project' => $project->title]) }}"
        x-on:click.self="$el.close()"
        class="m-auto mt-[12vh] w-[calc(100%-2rem)] max-w-xl overflow-hidden rounded-xl border border-zinc-200 bg-white p-0 text-zinc-700 shadow-2xl backdrop:bg-zinc-950/40 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300"
    >
        @include('rubric::partials.search-combobox')
    </dialog>
</div>
