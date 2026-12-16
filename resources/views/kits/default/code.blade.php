@props(['title' => null, 'language' => null])

<figure
    @if ($language) data-language="{{ $language }}" @endif
    {{ $attributes->class('my-6 overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800') }}
>
    @if ($title)
        <figcaption class="border-b border-zinc-200 bg-zinc-50 px-4 py-2 font-mono text-xs text-zinc-600 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400">{{ $title }}</figcaption>
    @endif

    <div class="text-[0.8125rem] leading-6 [&_code]:grid [&_code]:w-max [&_code]:min-w-full [&_pre]:m-0 [&_pre]:overflow-x-auto [&_pre]:py-4 [&_.line]:px-4 [&_.line.highlight]:bg-amber-300/15 [&_.line.highlight]:shadow-[inset_3px_0_0_var(--color-amber-400)] dark:[&_.phiki]:bg-(--phiki-dark-background-color)! dark:[&_.phiki]:text-(--phiki-dark-color)! dark:[&_.phiki_.token]:text-(--phiki-dark-color)!">
        {{ $slot }}
    </div>
</figure>
