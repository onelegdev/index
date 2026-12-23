@props(['items' => []])

@if (count($items) > 0)
    <nav aria-label="{{ __('rubric::rubric.breadcrumbs') }}" data-rubric-breadcrumbs {{ $attributes->class('text-sm') }}>
        {{-- Important utilities, so the prose styles of a page never restyle them. --}}
        <ol class="my-0! flex list-none! flex-wrap items-center gap-1.5 pl-0! text-zinc-500 dark:text-zinc-400">
            @foreach ($items as $item)
                <li class="my-0! flex items-center gap-1.5 pl-0!">
                    @if (! $loop->first)
                        <svg class="size-3.5 shrink-0 text-zinc-300 rtl:-scale-x-100 dark:text-zinc-600" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m6 4 4 4-4 4" /></svg>
                    @endif

                    @if ($loop->last)
                        <span aria-current="page" class="font-medium text-zinc-950 dark:text-white">{{ $item['label'] }}</span>
                    @elseif ($item['href'] ?? null)
                        <a href="{{ $item['href'] }}" wire:navigate class="font-normal! text-zinc-500! no-underline! hover:text-zinc-950! dark:text-zinc-400! dark:hover:text-white!">{{ $item['label'] }}</a>
                    @else
                        <span>{{ $item['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
