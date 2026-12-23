<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Tests;

use Flux\FluxServiceProvider;
use Illuminate\Support\Facades\Blade;
use Laravel\Mcp\Server\McpServiceProvider;
use Livewire\LivewireServiceProvider;
use Onelegdev\Rubric\RubricServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * Rubric projects the app is configured with before it boots, for the
     * next refreshApplication().
     *
     * @var array<string, array<string, mixed>>
     */
    public array $projectsAtBoot = [];

    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            FluxServiceProvider::class,
            McpServiceProvider::class,
            RubricServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The fixture projects' examples use the components of a package named widgets.
        Blade::anonymousComponentPath(__DIR__.'/Fixtures/components/widgets', 'widgets');
    }

    protected function defineEnvironment($app): void
    {
        // Page routes use the web middleware group, which encrypts cookies.
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Search indexes live in the cache; a fresh Testbench skeleton has no cache table.
        $app['config']->set('cache.default', 'array');

        if ($this->projectsAtBoot !== []) {
            $app['config']->set('rubric.projects', $this->projectsAtBoot);
        }
    }

    /**
     * Configures Rubric projects and registers their routes, as booting an
     * app with this config would.
     *
     * @param  array<string, array<string, mixed>>  $projects
     */
    public function withProjects(array $projects): static
    {
        config(['rubric.projects' => $projects]);

        require __DIR__.'/../routes/rubric.php';

        $routes = $this->app['router']->getRoutes();
        $routes->refreshNameLookups();
        $routes->refreshActionLookups();

        return $this;
    }

    public static function fixture(string $path = ''): string
    {
        return rtrim(__DIR__.'/Fixtures/projects/'.$path, '/');
    }
}
