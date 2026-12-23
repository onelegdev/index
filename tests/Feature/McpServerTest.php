<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Facades\Mcp;
use Onelegdev\Rubric\Http\RateLimits;
use Onelegdev\Rubric\Mcp\DocsServer;
use Onelegdev\Rubric\Mcp\Tools\ReadPage;
use Onelegdev\Rubric\Mcp\Tools\SearchDocs;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Tests\TestCase;
use Onelegdev\Rubric\Versions\Version;

beforeEach(function () {
    $this->withProjects([
        'widgets' => [
            'title' => 'Widgets',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
            'versions' => [
                '3.0.0-beta.2' => [],
                '2.x' => [],
                '1.3.x' => ['status' => 'maintained'],
                '0.x' => ['status' => 'unmaintained'],
            ],
        ],
        'handbook' => [
            'title' => 'Handbook',
            'prefix' => 'handbook',
            'source' => ['driver' => 'path', 'path' => TestCase::fixture('handbook')],
        ],
    ]);
});

it('searches a version and links each section', function () {
    DocsServer::tool(SearchDocs::class, ['query' => 'legacy themes', 'project' => 'widgets', 'version' => '1.3.x'])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertSee([
            'Sections of Widgets 1.3.x that match "legacy themes":',
            '1. Configuration › Legacy themes',
            'URL: http://localhost/docs/widgets/1.3.x/getting-started/configuration#legacy-themes',
            'Themes from 1.2',
        ])
        ->assertDontSee('<mark>');
});

it('searches latest when no version is named, and says when nothing matches', function () {
    DocsServer::tool(SearchDocs::class, ['query' => 'modal', 'project' => 'widgets'])
        ->assertSee('URL: http://localhost/docs/widgets/components/modal');

    DocsServer::tool(SearchDocs::class, ['query' => 'legacy themes', 'project' => 'widgets'])
        ->assertHasNoErrors()
        ->assertSee('No sections of Widgets 2.x match "legacy themes".');

    DocsServer::tool(SearchDocs::class, ['query' => 'modal', 'project' => 'widgets', 'version' => 'next'])
        ->assertSee('Sections of Widgets 3.0.0-beta.2 that match "modal":');
});

it('needs a project when there is more than one, and a version the project has', function () {
    DocsServer::tool(SearchDocs::class, ['query' => 'modal'])
        ->assertHasErrors(['Name a project: widgets, handbook.']);

    DocsServer::tool(SearchDocs::class, ['query' => 'modal', 'project' => 'gadgets'])
        ->assertHasErrors(['There is no project [gadgets].']);

    DocsServer::tool(SearchDocs::class, ['query' => 'modal', 'project' => 'widgets', 'version' => '9.x'])
        ->assertHasErrors(['Project [widgets] has no version [9.x]. Versions: 3.0.0-beta.2, 2.x, 1.3.x, 0.x.']);

    DocsServer::tool(SearchDocs::class, ['query' => 'first', 'project' => 'handbook', 'version' => '1.x'])
        ->assertHasErrors(['Project [handbook] has no versions.']);

    DocsServer::tool(SearchDocs::class, ['query' => 'm', 'project' => 'widgets'])->assertHasErrors();
});

it('uses the only project the reader may see when none is named', function () {
    Gate::define('viewRubric', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $project->handle === 'widgets');

    DocsServer::tool(SearchDocs::class, ['query' => 'modal'])
        ->assertHasNoErrors()
        ->assertSee('Sections of Widgets 2.x');

    DocsServer::tool(SearchDocs::class, ['query' => 'first', 'project' => 'handbook'])
        ->assertHasErrors(['There is no project [handbook].']);
});

it('asks the viewRubric gate for the version', function () {
    Gate::define('viewRubric', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $version?->label !== '3.0.0-beta.2');

    DocsServer::tool(SearchDocs::class, ['query' => 'modal', 'project' => 'widgets', 'version' => '3.0.0-beta.2'])
        ->assertHasErrors(['You may not read Widgets 3.0.0-beta.2.']);

    DocsServer::tool(ReadPage::class, ['page' => 'http://localhost/docs/widgets/3.0.0-beta.2/components/modal'])
        ->assertHasErrors(['You may not read Widgets 3.0.0-beta.2.']);

    DocsServer::tool(ReadPage::class, ['page' => 'http://localhost/docs/widgets/components/modal'])
        ->assertHasNoErrors();
});

it('counts searches against the rubric-search rate limiter', function () {
    RateLimiter::for(RateLimits::SEARCH, fn (): Limit => Limit::perMinute(1)->by('reader'));

    DocsServer::tool(SearchDocs::class, ['query' => 'modal', 'project' => 'widgets'])->assertHasNoErrors();
    DocsServer::tool(SearchDocs::class, ['query' => 'modal', 'project' => 'widgets'])
        ->assertHasErrors(['Too many searches.']);
});

it('reads a page by its URL as Markdown, with its source', function () {
    DocsServer::tool(ReadPage::class, ['page' => 'http://localhost/docs/widgets/1.3.x/components/button#props'])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertSee([
            "# Button\nSource: http://localhost/docs/widgets/1.3.x/components/button\n",
            '```blade',
        ])
        ->assertDontSee('<x-rubric::example');
});

it('reads a page by its path, its Markdown URL or an old slug', function () {
    DocsServer::tool(ReadPage::class, ['page' => 'getting-started/installation', 'project' => 'widgets'])
        ->assertSee('Source: http://localhost/docs/widgets/getting-started/installation');

    DocsServer::tool(ReadPage::class, ['page' => '1.3.x/getting-started/installation.md', 'project' => 'widgets'])
        ->assertSee('Source: http://localhost/docs/widgets/1.3.x/getting-started/installation');

    DocsServer::tool(ReadPage::class, ['page' => 'http://localhost/docs/widgets/index.md'])
        ->assertSee('Source: http://localhost/docs/widgets');

    DocsServer::tool(ReadPage::class, ['page' => 'http://localhost/handbook/onboarding/first-day'])
        ->assertSee('Source: http://localhost/handbook/onboarding/first-day');

    DocsServer::tool(ReadPage::class, ['page' => 'components/buttons', 'project' => 'widgets'])
        ->assertSee('Source: http://localhost/docs/widgets/components/button');
});

it('says when a page or project is not there', function () {
    DocsServer::tool(ReadPage::class, ['page' => 'components/missing', 'project' => 'widgets'])
        ->assertHasErrors(['Widgets 2.x has no page at [components/missing].']);

    DocsServer::tool(ReadPage::class, ['page' => 'https://example.com/docs/widgets/components/button'])
        ->assertHasErrors(['[https://example.com/docs/widgets/components/button] is not a page of these docs.']);

    DocsServer::tool(ReadPage::class, ['page' => 'http://localhost/docs/widgets/components/button', 'project' => 'handbook'])
        ->assertHasErrors(['[http://localhost/docs/widgets/components/button] is not a page of Handbook.']);
});

it('lists the projects the reader may see in the tool schemas', function () {
    Gate::define('viewRubric', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $project->handle === 'widgets');

    $tools = collect((new SearchDocs)->toArray()['inputSchema']['properties']);

    expect($tools['project']['enum'])->toBe(['widgets'])
        ->and($tools['project']['description'])->toContain('widgets: Widgets (versions 3.0.0-beta.2, 2.x, 1.3.x, 0.x)')
        ->and($tools['project']['description'])->not->toContain('handbook');
});

it('answers over HTTP once the app registers it', function () {
    Mcp::web('mcp/docs', DocsServer::class);

    $response = $this->postJson('mcp/docs', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'read-page', 'arguments' => ['page' => 'http://localhost/handbook']],
    ], ['Accept' => 'application/json, text/event-stream']);

    $response->assertOk();

    expect($response->json('result.content.0.text'))->toContain('Source: http://localhost/handbook');
});
