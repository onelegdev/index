<?php

declare(strict_types=1);

namespace Onelegdev\Index;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Livewire\Livewire;
use Onelegdev\Index\Console\Commands\CacheCommand;
use Onelegdev\Index\Console\Commands\CheckCommand;
use Onelegdev\Index\Console\Commands\ClearCommand;
use Onelegdev\Index\Console\Commands\KitCommand;
use Onelegdev\Index\Console\Commands\PublishCommand;
use Onelegdev\Index\Console\Commands\PullCommand;
use Onelegdev\Index\Console\Commands\SnapshotCommand;
use Onelegdev\Index\Http\RateLimits;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Livewire\LiveReload;
use Onelegdev\Index\Livewire\Playground;
use Onelegdev\Index\Livewire\Search;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Search\LocalDriver;
use Onelegdev\Index\Search\SearchDriver;
use Onelegdev\Index\Sources\BundleStore;

class IndexServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/index.php', 'index');

        $this->app->singleton(Index::class);
        $this->app->singleton(Renderer::class);
        $this->app->singleton(KitResolver::class);

        // Remembers delivered versions for one request, then reads the cache again.
        $this->app->scoped(BundleStore::class);

        $this->app->bind(SearchDriver::class, function (Application $app): SearchDriver {
            $driver = $app->make(Repository::class)->get('index.search.driver', 'local');
            $driver = $driver === 'local' || $driver === null ? LocalDriver::class : $driver;

            if (! is_string($driver) || ! is_subclass_of($driver, SearchDriver::class)) {
                throw new InvalidArgumentException('The Index search driver must be [local] or the class of a '.SearchDriver::class.'.');
            }

            return $app->make($driver);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/index.php');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'index');

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'index');

        Livewire::component('index-live-reload', LiveReload::class);
        Livewire::component('index-playground', Playground::class);
        Livewire::component('index-search', Search::class);

        // Search and the webhook are out of reach of an app's route middleware.
        $this->app->make(RateLimits::class)->define();

        // Livewire must find a live example again when a reader updates it.
        // Only update requests need that, and only for the projects whose
        // components they carry, so other requests never load docs.
        Livewire::listen('request', function (mixed $components): void {
            $this->app->make(Index::class)->registerExamples(Index::componentNames($components));
        });

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->optimizes(optimize: 'index:cache', clear: 'index:clear', key: 'index');

        $this->commands([
            CacheCommand::class,
            CheckCommand::class,
            ClearCommand::class,
            KitCommand::class,
            PublishCommand::class,
            PullCommand::class,
            SnapshotCommand::class,
        ]);

        $this->publishes([
            __DIR__.'/../config/index.php' => config_path('index.php'),
        ], ['index', 'index-config']);

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/index'),
        ], ['index', 'index-views']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/index'),
        ], ['index', 'index-lang']);

        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/index'),
        ], ['index', 'index-assets']);
    }
}
