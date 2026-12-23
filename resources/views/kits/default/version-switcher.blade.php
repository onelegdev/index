@props(['versions' => [], 'current' => null])

@php
    $releases = array_values(array_filter($versions, fn (array $entry): bool => $entry['status'] !== \Onelegdev\Rubric\Versions\VersionStatus::PreRelease));
    $preReleases = array_values(array_filter($versions, fn (array $entry): bool => $entry['status'] === \Onelegdev\Rubric\Versions\VersionStatus::PreRelease));
@endphp

@if (count($versions) > 1)
    <div
        x-data="{ open: false }"
        x-on:keydown.escape.window="open = false"
        x-on:click.outside="open = false"
        {{ $attributes->class('relative text-sm') }}
    >
        <button
            type="button"
            x-on:click="open = ! open"
            x-bind:aria-expanded="open"
            aria-haspopup="true"
            aria-label="{{ __('rubric::rubric.versions.label') }}"
            class="flex w-full items-center justify-between gap-2 rounded-md border border-zinc-200 px-3 py-1.5 font-medium text-zinc-950 hover:border-zinc-400 dark:border-zinc-800 dark:text-white dark:hover:border-zinc-600"
        >
            <span>{{ $current?->label }}</span>
            <svg class="size-3.5 shrink-0 text-zinc-400" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4" /></svg>
        </button>

        <div
            x-show="open"
            x-cloak
            x-transition.opacity
            class="absolute inset-x-0 z-20 mt-1 rounded-md border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-800 dark:bg-zinc-900"
        >
            @foreach (['' => $releases, __('rubric::rubric.versions.pre_releases') => $preReleases] as $heading => $entries)
                @if ($entries !== [])
                    @if ($heading !== '')
                        <p class="mt-1 border-t border-zinc-200 px-3 pt-2 pb-1 text-xs font-semibold text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">{{ $heading }}</p>
                    @endif

                    <ul>
                        @foreach ($entries as $entry)
                            <li>
                                <a
                                    href="{{ $entry['href'] }}"
                                    wire:navigate
                                    data-version="{{ $entry['label'] }}"
                                    @if ($entry['current']) aria-current="page" data-current @endif
                                    class="flex items-center justify-between gap-2 rounded px-3 py-1.5 text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950 data-current:font-medium data-current:text-zinc-950 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-white dark:data-current:text-white"
                                >
                                    <span>{{ $entry['label'] }}</span>

                                    @if (in_array($entry['status'], [\Onelegdev\Rubric\Versions\VersionStatus::Latest, \Onelegdev\Rubric\Versions\VersionStatus::Next], true))
                                        <x-rubric::badge>{{ __('rubric::rubric.versions.'.$entry['status']->value) }}</x-rubric::badge>
                                    @elseif ($entry['status'] === \Onelegdev\Rubric\Versions\VersionStatus::Unmaintained)
                                        <span class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('rubric::rubric.versions.unmaintained') }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        </div>
    </div>
@endif
