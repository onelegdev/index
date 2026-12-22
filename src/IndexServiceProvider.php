<?php

declare(strict_types=1);

namespace Onelegdev\Index;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Livewire\Livewire;
use Onelegdev\Index\Console\AboutSection;
use Onelegdev\Index\Console\Commands\CacheCommand;
use Onelegdev\Index\Console\Commands\CheckCommand;
use Onelegdev\Index\Console\Commands\ClearCommand;
use Onelegdev\Index\Console\Commands\InstallCommand;
use Onelegdev\Index\Console\Commands\KitCommand;
use Onelegdev\Index\Console\Commands\PublishCommand;
use Onelegdev\Index\Console\Commands\PullCommand;
use Onelegdev\Index\Console\Commands\SecretCommand;
use Onelegdev\Index\Console\Commands\SnapshotCommand;
use Onelegdev\Index\Examples\ExampleResolver;
use Onelegdev\Index\Http\RateLimits;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Kits\Tabs;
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

        // Remembers what it read for one request, and reads config, the gate
        // and the container of that request: Octane and the queue worker
        // forget scoped instances between requests and jobs.
        $this->app->scoped(Index::class);

        // Built once, because their Markdown environments and kit lookups are
        // costly. Both hold only the shared view factory, and restore what a
        // render changed when it ends.
        $this->app->singleton(Renderer::class);
        $this->app->singleton(KitResolver::class);

        // Collects tab panels while one page renders.
        $this->app->scoped(Tabs::class);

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
        // Under Octane the provider keeps the worker's first app, so the
        // resolver, and the registry it reads, come from the app of the
        // current request.
        Livewire::listen('request', function (mixed $components): void {
            app(ExampleResolver::class)->registerLive(ExampleResolver::componentNames($components));
        });

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->optimizes(optimize: 'index:cache', clear: 'index:clear', key: 'index');

        // Resolved only when `about` runs, from config alone.
        AboutCommand::add('Index', AboutSection::class);

        $this->commands([
            CacheCommand::class,
            CheckCommand::class,
            ClearCommand::class,
            InstallCommand::class,
            KitCommand::class,
            PublishCommand::class,
            PullCommand::class,
            SecretCommand::class,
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
