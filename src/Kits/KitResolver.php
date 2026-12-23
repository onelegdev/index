<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Kits;

use Closure;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;

/**
 * Resolves Rubric's semantic components to the markup of a kit.
 *
 * `<x-rubric::callout>` renders the first of these views that exists:
 * `rubric::overrides.callout` (an app's own markup for every kit), then
 * `rubric::kits.{kit}.callout`, then `rubric::kits.default.callout`. A kit
 * is a folder of Blade views under `kits/`, in this package or in the
 * app's `resources/views/vendor/rubric/kits/`, so a kit only needs the
 * views it changes.
 *
 * The kit is chosen per project: rendering a page runs inside `using()`.
 */
final class KitResolver
{
    public const string DEFAULT = 'default';

    /**
     * Every semantic component, by view name. Kits may implement any of them.
     */
    public const array COMPONENTS = [
        'badge',
        'banner',
        'breadcrumbs',
        'callout',
        'card',
        'code',
        'code-group',
        'details',
        'example',
        'file-tree',
        'link-card',
        'nav.group',
        'nav.item',
        'nav.tabs',
        'page-actions',
        'pager',
        'playground',
        'props-table',
        'prose',
        'search',
        'search-trigger',
        'sidebar',
        'steps',
        'tab',
        'table',
        'tabs',
        'toc',
        'version-switcher',
    ];

    /** @var list<string> */
    private array $stack = [];

    /** @var array<string, string> */
    private array $resolved = [];

    public function __construct(private readonly Factory $views) {}

    /**
     * Renders with a kit, restoring the previous one afterwards.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     *
     * @throws InvalidArgumentException when the kit does not exist
     */
    public function using(string $kit, Closure $callback): mixed
    {
        $this->ensureExists($kit);

        $this->stack[] = $kit;

        try {
            return $callback();
        } finally {
            array_pop($this->stack);
        }
    }

    /**
     * The kit components render with right now.
     */
    public function current(): string
    {
        return $this->stack === [] ? self::DEFAULT : $this->stack[count($this->stack) - 1];
    }

    /**
     * The view that renders a component in the current kit.
     */
    public function view(string $component, ?string $kit = null): string
    {
        $kit ??= $this->current();

        return $this->resolved[$kit.'|'.$component] ??= $this->resolve($component, $kit);
    }

    /**
     * Every kit that can be used: the default kit, Flux when it is installed,
     * and each folder under `kits/` in the package or the app.
     *
     * @return list<string>
     */
    public function kits(): array
    {
        $kits = [self::DEFAULT];

        foreach ($this->folders() as $folder) {
            $kits[] = basename($folder);
        }

        $kits = array_values(array_unique($kits));

        return self::fluxInstalled() ? $kits : array_values(array_diff($kits, ['flux']));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function ensureExists(string $kit): void
    {
        if ($kit === 'flux' && ! self::fluxInstalled()) {
            throw new InvalidArgumentException('The [flux] kit of Rubric needs livewire/flux: run `composer require livewire/flux`.');
        }

        if (! $this->exists($kit)) {
            throw new InvalidArgumentException("The Rubric kit [{$kit}] does not exist. Run `php artisan rubric:kit {$kit}` to scaffold it.");
        }
    }

    /**
     * Whether a kit exists, without listing every kit: every page and search
     * renders inside `using()`, and the default kit needs no lookup at all.
     */
    private function exists(string $kit): bool
    {
        if ($kit === self::DEFAULT) {
            return true;
        }

        if (in_array($kit, ['', '.', '..'], true) || $kit !== basename($kit)) {
            return false;
        }

        foreach ($this->paths() as $path) {
            if (is_dir($path.'/kits/'.$kit)) {
                return true;
            }
        }

        return false;
    }

    public static function fluxInstalled(): bool
    {
        return self::fluxComponentPaths() !== [];
    }

    /**
     * Whether Flux provides a component, such as `accordion`, which only
     * Flux Pro installs.
     */
    public static function fluxHas(string $component): bool
    {
        $path = str_replace('.', '/', $component);

        foreach (self::fluxComponentPaths() as $root) {
            if (is_file($root.'/'.$path.'.blade.php') || is_file($root.'/'.$path.'/index.blade.php')) {
                return true;
            }
        }

        return false;
    }

    /**
     * A view that only compiles with Flux Pro, such as the accordion behind
     * `details`, or null without Flux Pro. These views live outside the
     * `rubric` view namespace, so `php artisan view:cache` never compiles
     * them in an app that doesn't have Flux Pro.
     */
    public static function fluxProView(string $component): ?string
    {
        $requires = ['details' => 'accordion'];

        if (! isset($requires[$component]) || ! self::fluxHas($requires[$component])) {
            return null;
        }

        $views = app(Factory::class);
        $finder = $views->getFinder();

        if (! $finder instanceof FileViewFinder || ! isset($finder->getHints()['rubric-flux-pro'])) {
            $views->addNamespace('rubric-flux-pro', __DIR__.'/../../resources/flux-pro');
        }

        return "rubric-flux-pro::{$component}";
    }

    private function resolve(string $component, string $kit): string
    {
        $candidates = array_unique([
            "rubric::overrides.{$component}",
            "rubric::kits.{$kit}.{$component}",
            'rubric::kits.'.self::DEFAULT.".{$component}",
        ]);

        foreach ($candidates as $view) {
            if ($this->views->exists($view)) {
                return $view;
            }
        }

        throw new InvalidArgumentException("Rubric has no [{$component}] component.");
    }

    /**
     * The kit folders, in the app's published views and in this package.
     *
     * @return list<string>
     */
    private function folders(): array
    {
        $folders = [];

        foreach ($this->paths() as $path) {
            foreach (glob($path.'/kits/*', GLOB_ONLYDIR) ?: [] as $folder) {
                $folders[] = $folder;
            }
        }

        return $folders;
    }

    /**
     * The view paths of the `rubric` namespace: the app's published views,
     * then this package's.
     *
     * @return list<string>
     */
    private function paths(): array
    {
        $finder = $this->views->getFinder();

        return $finder instanceof FileViewFinder ? array_values($finder->getHints()['rubric'] ?? []) : [];
    }

    /**
     * @return list<string>
     */
    private static function fluxComponentPaths(): array
    {
        $paths = [];

        foreach (Blade::getAnonymousComponentPaths() as $registered) {
            if (($registered['prefix'] ?? null) === 'flux' && is_string($registered['path'] ?? null)) {
                $paths[] = $registered['path'];
            }
        }

        return $paths;
    }
}
