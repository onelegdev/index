<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Onelegdev\Index\Livewire\LiveReload;

beforeEach(function () {
    $this->docs = docsFolder(['index.md' => '# Home', 'guide.md' => '# Guide']);

    $this->withProjects(['guide' => ['prefix' => 'guide', 'source' => ['driver' => 'path', 'path' => $this->docs]]]);
});

afterEach(function () {
    File::deleteDirectory($this->docs);
});

it('polls for changes in the local environment', function () {
    $this->app['env'] = 'local';

    $this->get('/guide')->assertOk()->assertSee('wire:poll.1s="check"', false);
});

it('does not poll outside the local environment', function (string $environment) {
    $this->app['env'] = $environment;

    $this->get('/guide')->assertOk()->assertDontSee('wire:poll', false);
})->with(['production', 'testing']);

it('does nothing while the docs are unchanged', function () {
    Livewire::test(LiveReload::class, ['project' => 'guide', 'url' => 'http://localhost/guide'])
        ->call('check')
        ->assertNoRedirect();
});

it('reloads softly when only page content changed', function () {
    $component = Livewire::test(LiveReload::class, ['project' => 'guide', 'url' => 'http://localhost/guide']);

    file_put_contents($this->docs.'/guide.md', "# Guide\n\nNew paragraph.");

    $component->call('check')->assertRedirect('http://localhost/guide');

    expect($component->effects['redirectUsingNavigate'] ?? false)->toBeTrue();
});

it('reloads fully when the sidebar changed', function () {
    $component = Livewire::test(LiveReload::class, ['project' => 'guide', 'url' => 'http://localhost/guide']);

    file_put_contents($this->docs.'/another.md', '# Another page');

    $component->call('check')->assertRedirect('http://localhost/guide');

    expect($component->effects['redirectUsingNavigate'] ?? false)->toBeFalse();
});
