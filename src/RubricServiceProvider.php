<?php

declare(strict_types=1);

namespace Onelegdev\Rubric;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Livewire\Livewire;
use Onelegdev\Rubric\Console\AboutSection;
use Onelegdev\Rubric\Console\Commands\CacheCommand;
use Onelegdev\Rubric\Console\Commands\CheckCommand;
use Onelegdev\Rubric\Console\Commands\ClearCommand;
use Onelegdev\Rubric\Console\Commands\InstallCommand;
use Onelegdev\Rubric\Console\Commands\KitCommand;
use Onelegdev\Rubric\Console\Commands\PublishCommand;
use Onelegdev\Rubric\Console\Commands\PullCommand;
use Onelegdev\Rubric\Console\Commands\SecretCommand;
use Onelegdev\Rubric\Console\Commands\SnapshotCommand;
use Onelegdev\Rubric\Examples\ExampleResolver;
use Onelegdev\Rubric\Http\RateLimits;
use Onelegdev\Rubric\Kits\KitResolver;
use Onelegdev\Rubric\Kits\Tabs;
use Onelegdev\Rubric\Livewire\LiveReload;
use Onelegdev\Rubric\Livewire\Playground;
use Onelegdev\Rubric\Livewire\Search;
use Onelegdev\Rubric\Markdown\Renderer;
use Onelegdev\Rubric\Search\LocalDriver;
use Onelegdev\Rubric\Search\SearchDriver;
use Onelegdev\Rubric\Sources\BundleStore;

class RubricServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/rubric.php', 'rubric');

        // Remembers what it read for one request, and reads config, the gate
        // and the container of that request: Octane and the queue worker
        // forget scoped instances between requests and jobs.
        $this->app->scoped(Rubric::class);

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
            $driver = $app->make(Repository::class)->get('rubric.search.driver', 'local');
            $driver = $driver === 'local' || $driver === null ? LocalDriver::class : $driver;

            if (! is_string($driver) || ! is_subclass_of($driver, SearchDriver::class)) {
                throw new InvalidArgumentException('The Rubric search driver must be [local] or the class of a '.SearchDriver::class.'.');
            }

            return $app->make($driver);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/rubric.php');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'rubric');

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'rubric');

        Livewire::component('rubric-live-reload', LiveReload::class);
        Livewire::component('rubric-playground', Playground::class);
        Livewire::component('rubric-search', Search::class);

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

        $this->optimizes(optimize: 'rubric:cache', clear: 'rubric:clear', key: 'rubric');

        // Resolved only when `about` runs, from config alone.
        AboutCommand::add('Rubric', AboutSection::class);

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
            __DIR__.'/../config/rubric.php' => config_path('rubric.php'),
        ], ['rubric', 'rubric-config']);

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/rubric'),
        ], ['rubric', 'rubric-views']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/rubric'),
        ], ['rubric', 'rubric-lang']);

        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/rubric'),
        ], ['rubric', 'rubric-assets']);
    }
}
