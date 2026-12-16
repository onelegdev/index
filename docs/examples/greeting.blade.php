@php($name = 'reader')

<p class="text-zinc-950 dark:text-white">
    {{-- #region greeting --}}
    Hello, <strong>{{ $name }}</strong>. This sentence was rendered by Blade.
    {{-- #endregion --}}
</p>
