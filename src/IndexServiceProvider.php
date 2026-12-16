<?php

declare(strict_types=1);

namespace Onelegdev\Index;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Onelegdev\Index\Console\Commands\CheckCommand;
use Onelegdev\Index\Console\Commands\KitCommand;
use Onelegdev\Index\Console\Commands\SnapshotCommand;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Livewire\LiveReload;
use Onelegdev\Index\Livewire\Playground;
use Onelegdev\Index\Markdown\Renderer;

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

        // Livewire must find live examples again on every request that updates one.
        $this->app->booted(fn () => $this->app->make(Index::class)->registerExamples());

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            CheckCommand::class,
            KitCommand::class,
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
