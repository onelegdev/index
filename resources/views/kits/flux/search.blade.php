@props(['project', 'query' => '', 'results' => [], 'retryAfter' => null])

{{--
    Flux's modal around the default combobox. The command palette is Flux Pro
    and filters its items in the browser, while Rubric searches on the server,
    so the results stay the default kit's listbox.
--}}
<div
    {{--
        open() and close() run in the combobox's scope, inside the dialog, so
        they find it from there. Without @fluxScripts, as in the standalone
        layout, the modal's own dialog opens natively.
    --}}
    x-data="{
        open() {
            const dialog = this.$el.closest('dialog')
            window.Flux ? this.$flux.modal('rubric-search').show() : dialog.showModal()
            this.$nextTick(() => dialog.querySelector('[role=combobox]').select())
        },
        close() { window.Flux ? this.$flux.modal('rubric-search').close() : this.$el.closest('dialog').close() },
    }"
    {{-- flux:modal gives its dialog only class, style and autofocus, so the dialog's name is set here. --}}
    x-init="$el.querySelector('dialog').setAttribute('aria-label', @js(__('rubric::rubric.search.label', ['project' => $project->title])))"
>
    <flux:modal
        name="rubric-search"
        variant="bare"
        class="my-[12vh] w-[calc(100%-2rem)] max-w-xl overflow-hidden rounded-xl bg-white text-zinc-700 shadow-lg ring ring-black/5 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-700"
    >
        @include('rubric::partials.search-combobox')
    </flux:modal>
</div>
