<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Onelegdev\Index\Facades\Index;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Tests\TestCase;
use Onelegdev\Index\Versions\Version;

/*
 * M5 is done when search finds a heading in an older version and llms.txt
 * lists every page of the latest one (PLAN.md §14).
 */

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

afterEach(function () {
    if (isset($this->docs)) {
        File::deleteDirectory($this->docs);
    }
});

it('lists every page of latest in llms.txt', function () {
    $response = $this->get('/docs/widgets/llms.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8');

    $text = $response->getContent();

    expect($text)->toStartWith("# Widgets\n\n> Introduction to Widgets 2.x.\n");

    foreach (Index::manifest('widgets')->pages as $page) {
        expect($text)->toContain('('.Index::markdownUrl('widgets', $page->slug).')');
    }

    expect($text)
        ->toContain('- [Widgets 2.x](http://localhost/docs/widgets/index.md): Introduction to Widgets 2.x.')
        ->toContain("## Getting started\n\n- [Installation](http://localhost/docs/widgets/getting-started/installation.md)")
        ->toContain('- [Button](http://localhost/docs/widgets/components/button.md): Primary, secondary and destructive actions.')
        ->toContain('All pages in one file: http://localhost/docs/widgets/llms-full.txt')
        ->toContain("## Other versions\n\n- [3.0.0-beta.2](http://localhost/docs/widgets/3.0.0-beta.2/llms.txt): next")
        ->toContain('- [0.x](http://localhost/docs/widgets/0.x/llms.txt): unmaintained')
        ->not->toContain('[2.x](');
});

it('serves llms.txt for every version and redirects aliases', function () {
    $this->get('/docs/widgets/1.3.x/llms.txt')
        ->assertOk()
        ->assertSee('# Widgets 1.3.x', false)
        ->assertSee('(http://localhost/docs/widgets/1.3.x/components/button.md)', false);

    $this->get('/docs/widgets/next/llms.txt')->assertRedirect('http://localhost/docs/widgets/3.0.0-beta.2/llms.txt');
    $this->get('/docs/widgets/0.x/llms.txt')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/docs/widgets/9.x/llms.txt')->assertNotFound();
    $this->get('/handbook/llms.txt')->assertOk()->assertSee('# Handbook', false)->assertDontSee('Other versions');
    $this->get('/handbook/2024/llms.txt')->assertNotFound();
});

it('puts every page in llms-full.txt with examples as source', function () {
    $text = $this->get('/docs/widgets/llms-full.txt')->assertOk()->getContent();

    expect($text)
        ->toStartWith("# Widgets 2.x\nSource: http://localhost/docs/widgets\n")
        ->toContain("# Button\nSource: http://localhost/docs/widgets/components/button\n")
        ->toContain("# Modal\nSource: http://localhost/docs/widgets/components/modal\n")
        ->toContain("\n---\n\n")
        ->toContain('<x-widgets::button wire:click="increment">')
        ->not->toContain('<x-index::example')
        ->not->toContain('wire:snapshot');
});

it('serves a Markdown twin of every page', function () {
    $markdown = $this->get('/docs/widgets/components/button.md')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
        ->getContent();

    expect($markdown)
        ->toStartWith("# Button\n")
        ->not->toContain('title: Button')
        // The example and snippet become their source…
        ->toContain("```blade\n<x-widgets::button variant=\"primary\">Save</x-widgets::button>\n```")
        ->toContain("```blade\n<x-widgets::button wire:click=\"increment\">\n    Clicked {{ \$count }} times\n</x-widgets::button>\n```")
        // …+live becomes a plain fence, and the playground its default usage.
        ->toContain("```blade\n<x-widgets::button variant=\"secondary\">Inline</x-widgets::button>\n```")
        ->not->toContain('+live')
        ->not->toContain('<x-index::playground')
        ->not->toContain('<<<');
});

it('adds the page title when the Markdown has none and fills version links', function () {
    expect($this->get('/docs/widgets/1.3.x/index.md')->assertOk()->getContent())
        ->toContain('[installation](/docs/widgets/1.3.x/getting-started/installation)')
        ->and($this->get('/docs/widgets/index.md')->getContent())
        ->toContain('[installation](/docs/widgets/getting-started/installation)')
        ->and($this->get('/handbook/onboarding/first-day.md')->getContent())
        ->toStartWith('# Your first day');
});

it('keeps placeholders in code as written', function () {
    $this->docs = docsFolder([
        'index.md' => "# Home\n\n```md\n[Install](/docs/{{version}}/install)\n```\n\nSee [Install](/docs/{{version}}/install).",
    ]);
    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs], 'versions' => null]]);

    expect($this->get('/docs/guide/index.md')->getContent())
        ->toContain("```md\n[Install](/docs/{{version}}/install)\n```")
        ->toContain('See [Install](/docs/install).');
});

it('resolves Markdown URLs like page URLs', function () {
    $this->get('/docs/widgets/next/index.md')->assertRedirect('http://localhost/docs/widgets/3.0.0-beta.2/index.md');
    $this->get('/docs/widgets/components/buttons.md')->assertRedirect('http://localhost/docs/widgets/components/button.md');
    $this->get('/docs/widgets/missing.md')->assertNotFound();
    $this->get('/docs/widgets/0.x/index.md')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/handbook/onboarding/index.md')->assertNotFound();
    $this->get('/handbook/index.md')->assertOk()->assertSee('The handbook is unversioned.');
});

it('serves Markdown to readers that ask for it', function () {
    $this->get('/docs/widgets/components/button', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
        ->assertHeader('Vary', 'Accept')
        ->assertSee("# Button\n", false);

    $this->get('/docs/widgets/components/button', ['Accept' => 'text/html,*/*'])
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=utf-8')
        ->assertHeader('Vary', 'Accept');
});

it('asks the viewIndex gate before serving Markdown and llms.txt', function () {
    Gate::define('viewIndex', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $version?->label !== '3.0.0-beta.2');

    $this->get('/docs/widgets/3.0.0-beta.2/index.md')->assertForbidden();
    $this->get('/docs/widgets/3.0.0-beta.2/llms.txt')->assertForbidden();
    $this->get('/docs/widgets/3.0.0-beta.2/llms-full.txt')->assertForbidden();
    $this->get('/docs/widgets/components/button', ['Accept' => 'text/markdown'])->assertOk();
    $this->get('/docs/widgets/llms.txt')->assertOk()->assertDontSee('3.0.0-beta.2');
});

it('points canonical URLs at the unversioned latest page', function () {
    $this->get('/docs/widgets/components/button')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="http://localhost/docs/widgets/components/button">', false)
        ->assertSee('<link rel="alternate" type="text/markdown" href="http://localhost/docs/widgets/components/button.md">', false)
        ->assertHeader('Link', '<http://localhost/docs/widgets/components/button>; rel="canonical", <http://localhost/docs/widgets/components/button.md>; rel="alternate"; type="text/markdown"');

    $this->get('/docs/widgets/1.3.x/components/button')
        ->assertSee('<link rel="canonical" href="http://localhost/docs/widgets/components/button">', false)
        ->assertSee('<link rel="alternate" type="text/markdown" href="http://localhost/docs/widgets/1.3.x/components/button.md">', false);

    // 0.x calls the page buttons; latest redirects that slug to button.
    $this->get('/docs/widgets/0.x/components/buttons')
        ->assertSee('<link rel="canonical" href="http://localhost/docs/widgets/components/button">', false);

    // Latest has no such page, so the page is its own canonical URL.
    $this->docs = docsFolder([
        '2.x/index.md' => '# Home',
        '1.x/index.md' => '# Home',
        '1.x/legacy.md' => '# Legacy',
    ]);
    $this->withProjects(['guide' => ['source' => ['driver' => 'path', 'path' => $this->docs], 'versions' => 'folders']]);

    $this->get('/docs/guide/1.x/legacy')->assertSee('<link rel="canonical" href="http://localhost/docs/guide/1.x/legacy">', false);
    $this->get('/docs/guide/1.x')->assertSee('<link rel="canonical" href="http://localhost/docs/guide">', false);
});

it('renders page actions that link to the Markdown twin', function () {
    $html = $this->get('/docs/widgets/1.3.x/components/button')->assertOk()->getContent();

    expect($html)
        ->toContain('data-index-page-actions')
        ->toContain('href="http://localhost/docs/widgets/1.3.x/components/button.md"')
        ->toContain('https://claude.ai/new?q='.rawurlencode('Read http://localhost/docs/widgets/1.3.x/components/button.md so I can ask questions about it.'))
        ->toContain('https://chatgpt.com/?hints=search&amp;q=');
});

it('generates a sitemap of canonical URLs per project', function () {
    $xml = $this->get('/docs/widgets/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
        ->getContent();

    expect($xml)
        ->toStartWith('<?xml version="1.0" encoding="UTF-8"?>')
        ->toContain('<loc>http://localhost/docs/widgets</loc>')
        ->toContain('<loc>http://localhost/docs/widgets/components/modal</loc>')
        ->not->toContain('1.3.x/components/button')
        ->not->toContain('/0.x/');

    expect($this->get('/handbook/sitemap.xml')->getContent())
        ->toContain('<loc>http://localhost/handbook/onboarding/first-day</loc>');
});

it('lists only pages that latest lacks from other versions in the sitemap', function () {
    $this->docs = docsFolder([
        '3.0.0-beta.1/index.md' => '# Home',
        '3.0.0-beta.1/preview.md' => '# Preview',
        '2.x/index.md' => '# Home',
        '1.x/index.md' => '# Home',
        '1.x/legacy.md' => '# Legacy',
        '0.x/index.md' => '# Home',
        '0.x/ancient.md' => '# Ancient',
    ]);
    $this->withProjects(['guide' => [
        'source' => ['driver' => 'path', 'path' => $this->docs],
        'versions' => ['3.0.0-beta.1' => [], '2.x' => [], '1.x' => [], '0.x' => ['status' => 'unmaintained']],
    ]]);

    $xml = $this->get('/docs/guide/sitemap.xml')->getContent();

    expect(substr_count($xml, '<loc>'))->toBe(3)
        ->and($xml)->toContain('/docs/guide</loc>', '/docs/guide/3.0.0-beta.1/preview</loc>', '/docs/guide/1.x/legacy</loc>')
        ->not->toContain('ancient');
});

it('leaves versions the viewIndex gate refuses out of the sitemap', function () {
    $this->withProjects(['guide' => [
        'source' => ['driver' => 'path', 'path' => docsFolder([
            '3.0.0-beta.1/index.md' => '# Home',
            '3.0.0-beta.1/preview.md' => '# Preview',
            '2.x/index.md' => '# Home',
            '1.x/index.md' => '# Home',
            '1.x/legacy.md' => '# Legacy',
        ])],
        'versions' => 'folders',
    ]]);

    Gate::define('viewIndex', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $version?->label !== '3.0.0-beta.1');

    expect($this->get('/docs/guide/sitemap.xml')->assertOk()->getContent())
        ->toContain('/docs/guide</loc>', '/docs/guide/1.x/legacy</loc>')
        ->not->toContain('preview');
});

it('lists other versions at their own URLs when the viewIndex gate refuses latest', function () {
    $this->withProjects(['guide' => [
        'source' => ['driver' => 'path', 'path' => docsFolder([
            '2.x/index.md' => '# Home',
            '2.x/secret.md' => '# Secret',
            '1.x/index.md' => '# Home',
            '1.x/legacy.md' => '# Legacy',
        ])],
        'versions' => 'folders',
    ]]);

    Gate::define('viewIndex', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $version?->label !== '2.x');

    $xml = $this->get('/docs/guide/sitemap.xml')->assertOk()->getContent();

    expect(substr_count($xml, '<loc>'))->toBe(2)
        ->and($xml)->toContain('<loc>http://localhost/docs/guide/1.x</loc>', '<loc>http://localhost/docs/guide/1.x/legacy</loc>')
        ->not->toContain('secret');

    // The sitemap and the page agree: latest is hidden, so the page is its own canonical URL.
    $this->get('/docs/guide/1.x')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="http://localhost/docs/guide/1.x">', false)
        ->assertHeader('Link', '<http://localhost/docs/guide/1.x>; rel="canonical", <http://localhost/docs/guide/1.x/index.md>; rel="alternate"; type="text/markdown"');
});

it('refuses the sitemap of an unversioned project the viewIndex gate refuses', function () {
    Gate::define('viewIndex', fn (?Authenticatable $user, Project $project): bool => $project->handle !== 'handbook');

    $this->get('/handbook/sitemap.xml')->assertForbidden();
    $this->get('/docs/widgets/sitemap.xml')->assertOk();
});

it('answers a repeated fetch of Markdown, llms.txt and sitemaps with 304', function (string $uri, array $headers) {
    $first = $this->get($uri, $headers)->assertOk();
    $etag = $first->headers->get('ETag');

    expect($etag)->toBeString()->not->toBe('')
        ->and($first->headers->get('Cache-Control'))->toContain('private');

    $this->get($uri, [...$headers, 'If-None-Match' => $etag])
        ->assertStatus(304)
        ->assertContent('');

    $this->get($uri, [...$headers, 'If-None-Match' => '"stale"'])->assertOk();
})->with([
    'Markdown' => ['/docs/widgets/components/button.md', []],
    'Markdown by Accept' => ['/docs/widgets/components/button', ['Accept' => 'text/markdown']],
    'llms.txt' => ['/docs/widgets/llms.txt', []],
    'llms-full.txt' => ['/docs/widgets/1.3.x/llms-full.txt', []],
    'sitemap' => ['/docs/widgets/sitemap.xml', []],
]);

it('gives llms.txt a new ETag when the reader may see other versions', function () {
    $before = $this->get('/docs/widgets/llms.txt')->headers->get('ETag');

    Gate::define('viewIndex', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $version?->label !== '3.0.0-beta.2');

    $this->get('/docs/widgets/llms.txt', ['If-None-Match' => $before])
        ->assertOk()
        ->assertDontSee('3.0.0-beta.2');
});

it('asks the viewIndex gate before answering with 304', function () {
    $etag = $this->get('/docs/widgets/3.0.0-beta.2/index.md')->headers->get('ETag');

    Gate::define('viewIndex', fn (?Authenticatable $user, Project $project, ?Version $version): bool => $version?->label !== '3.0.0-beta.2');

    $this->get('/docs/widgets/3.0.0-beta.2/index.md', ['If-None-Match' => $etag])->assertForbidden();
});

it('sends no ETag with pages', function () {
    $this->get('/docs/widgets/components/button')
        ->assertOk()
        ->assertHeaderMissing('ETag');
});
