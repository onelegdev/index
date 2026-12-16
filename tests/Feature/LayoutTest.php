<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Onelegdev\Index\Tests\TestCase;

function handbookWithLayout(TestCase $test, ?string $layout = null): void
{
    $test->withProjects([
        'handbook' => [
            'title' => 'Handbook',
            'prefix' => 'handbook',
            'layout' => $layout,
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);
}

it('uses the standalone layout when the app has none', function () {
    handbookWithLayout($this);

    $this->get('/handbook')->assertOk()->assertSee('vendor/index/index.css', false);
});

it('prefers the Livewire 4 layouts::app layout', function () {
    View::addNamespace('layouts', __DIR__.'/../Fixtures/views/layouts');
    View::addLocation(__DIR__.'/../Fixtures/views');
    handbookWithLayout($this);

    $this->get('/handbook/onboarding/tools')
        ->assertOk()
        ->assertSee('data-layout="layouts::app"', false)
        ->assertSee('<title>Tools · Handbook</title>', false)
        ->assertSee('x-persist="index-sidebar-handbook"', false)
        ->assertDontSee('vendor/index/index.css', false);
});

it('falls back to the components.layouts.app layout of earlier starter kits', function () {
    View::addLocation(__DIR__.'/../Fixtures/views');
    handbookWithLayout($this);

    $this->get('/handbook')->assertOk()->assertSee('data-layout="components.layouts.app"', false);
});

it('uses the layout a project names', function () {
    View::addNamespace('layouts', __DIR__.'/../Fixtures/views/layouts');
    handbookWithLayout($this, 'index::layouts.standalone');

    $this->get('/handbook')->assertOk()->assertDontSee('data-layout', false)->assertSee('vendor/index/index.css', false);
});

it('injects Livewire so links can use wire:navigate inside an app layout', function () {
    View::addNamespace('layouts', __DIR__.'/../Fixtures/views/layouts');
    handbookWithLayout($this);

    $this->get('/handbook')->assertOk()->assertSee('data-update-uri=', false);
});
