<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    @if ($noindex ?? false)
        <meta name="robots" content="noindex">
    @endif
    @if ($canonical ?? null)
        <link rel="canonical" href="{{ $canonical }}">
    @endif
    @if ($markdown ?? null)
        <link rel="alternate" type="text/markdown" href="{{ $markdown }}">
    @endif
    @if ($description ?? null)
        <meta name="description" content="{{ $description }}">
    @endif
    <link rel="stylesheet" href="{{ route('rubric.assets.css', ['v' => \Onelegdev\Rubric\Http\Controllers\StylesheetController::version()]) }}">
    @livewireStyles
</head>
<body class="min-h-screen bg-white text-zinc-700 antialiased [--rubric-offset:3.5rem] dark:bg-zinc-950 dark:text-zinc-300">
    <header class="sticky top-0 z-30 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/90">
        <div class="mx-auto flex h-14 max-w-(--breakpoint-2xl) items-center px-4 sm:px-6 lg:px-8">
            @isset($project)
                <a href="{{ \Onelegdev\Rubric\Facades\Rubric::url($project->handle) }}" wire:navigate class="font-semibold text-zinc-950 dark:text-white">{{ $project->title }}</a>
            @endisset
        </div>
    </header>

    <main>
        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
