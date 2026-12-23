<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Onelegdev\Rubric\Tests\TestCase;

function playgroundWidgets(array $config = []): array
{
    return ['widgets' => [
        'title' => 'Widgets',
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => 'folders',
        ...$config,
    ]];
}

it('renders a live playground with its defaults', function () {
    $this->withProjects(playgroundWidgets());

    $html = $this->get('/docs/widgets/components/button')->assertOk()->getContent();

    expect($html)
        ->toContain('data-rubric-playground')
        ->toContain('wire:model.live="values.variant"')
        ->toMatch('/data-rubric-preview[^>]*><button type="button" data-widgets-button="primary"\s*>Save<\/button>/')
        ->toContain('data-prop="disabled"');
});

it('changes the preview and usage as a reader changes props', function () {
    $this->withProjects(playgroundWidgets());

    $html = Livewire::test('rubric-playground', ['project' => 'widgets', 'version' => '2.x', 'file' => 'button'])
        ->assertSet('values', ['variant' => 'primary', 'disabled' => false, 'slot' => 'Save'])
        ->set('values.variant', 'danger')
        ->set('values.disabled', true)
        ->set('values.slot', 'Delete')
        ->html();

    expect($html)->toMatch('/<button type="button" data-widgets-button="danger"\s*disabled="disabled">Delete<\/button>/')
        ->and(html_entity_decode(strip_tags($html)))->toContain('<x-widgets::button variant="danger" disabled>Delete</x-widgets::button>');
});

it('replaces values that do not fit the declaration with defaults', function () {
    $this->withProjects(playgroundWidgets());

    Livewire::test('rubric-playground', ['project' => 'widgets', 'version' => '2.x', 'file' => 'button'])
        ->set('values.variant', '" onclick="alert(1)')
        ->set('values.slot', str_repeat('x', 41))
        ->set('values.extra', 'ignored')
        ->assertSet('values', ['variant' => 'primary', 'disabled' => false, 'slot' => 'Save'])
        ->set('values.slot', '<script>alert(1)</script>')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertSeeHtml('&lt;script&gt;alert(1)&lt;/script&gt;</button>');
});

it('locks the project, version and file', function () {
    $this->withProjects(playgroundWidgets());

    Livewire::test('rubric-playground', ['project' => 'widgets', 'version' => '2.x', 'file' => 'button'])
        ->set('file', 'other');
})->throws(CannotUpdateLockedPropertyException::class);

it('asks the viewRubric gate on every update', function () {
    $allowed = true;
    Gate::define('viewRubric', function (?Authenticatable $user) use (&$allowed): bool {
        return $allowed;
    });
    $this->withProjects(playgroundWidgets());

    $component = Livewire::test('rubric-playground', ['project' => 'widgets', 'version' => '2.x', 'file' => 'button'])
        ->assertOk();

    $allowed = false;

    $component->set('values.variant', 'danger')->assertForbidden();
});

it('runs only where the version is installed', function () {
    $this->withProjects(playgroundWidgets());

    Livewire::test('rubric-playground', ['project' => 'widgets', 'version' => '1.3.x', 'file' => 'button']);
})->throws("Playgrounds of [widgets] 1.3.x don't run live on this server.");

it('shows props and default usage for a version that is not installed', function () {
    $this->withProjects(playgroundWidgets());

    $html = $this->get('/docs/widgets/1.3.x/components/button')->assertOk()->getContent();

    expect($html)
        ->toContain('data-rubric-playground-frame')
        ->toContain('data-prop="variant"')
        ->not->toContain('wire:model.live="values.variant"')
        ->not->toContain('data-rubric-preview')
        ->and(strip_tags($html))->toContain('&lt;x-widgets::button variant=&quot;primary&quot;&gt;Save&lt;/x-widgets::button&gt;');
});

it('renders the playground with the project kit', function () {
    $this->withProjects(playgroundWidgets(['kit' => 'flux']));

    $this->get('/docs/widgets/components/button')->assertOk()
        ->assertSee('data-flux-table', false)
        ->assertSee('data-flux-switch', false);

    Livewire::test('rubric-playground', ['project' => 'widgets', 'version' => '2.x', 'file' => 'button'])
        ->set('values.variant', 'secondary')
        ->assertSeeHtml('data-flux-select')
        ->assertSeeHtml('data-widgets-button="secondary"');
});

it('reports an invalid playground declaration in rubric:check', function () {
    $docs = docsFolder([
        'index.md' => "# Home\n\n<x-rubric::playground file=\"button\" />",
        'examples/button.yaml' => "component: widgets::button\nprops:\n  variant: { type: select }",
    ]);

    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $docs]]]);

    $this->artisan('rubric:check')
        ->expectsOutputToContain('The select prop [variant] in [examples/button.yaml] needs a list of options.')
        ->assertFailed();
});
