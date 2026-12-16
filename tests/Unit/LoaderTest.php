<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Onelegdev\Index\Content\InvalidContent;
use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Content\Manifest;
use Onelegdev\Index\Content\NavigationGroup;
use Onelegdev\Index\Content\NavigationItem;
use Onelegdev\Index\Sources\PathSource;
use Onelegdev\Index\Tests\TestCase;

function load(string $fixture): Manifest
{
    return (new Loader)->load(new PathSource(TestCase::fixture($fixture)));
}

/**
 * @param  list<NavigationItem|NavigationGroup>  $items
 * @return list<mixed>
 */
function outline(array $items): array
{
    return array_map(
        fn (NavigationItem|NavigationGroup $item): mixed => $item instanceof NavigationGroup
            ? [$item->label => outline($item->items)]
            : $item->title,
        $items,
    );
}

afterEach(function () {
    if (isset($this->docs)) {
        File::deleteDirectory($this->docs);
    }
});

it('routes every Markdown file without its numeric prefixes', function () {
    expect(array_keys(load('handbook')->pages))->toEqualCanonicalizing([
        '',
        'onboarding/first-day',
        'onboarding/tools',
        '2024/retro',
    ]);
});

it('never routes underscore paths or non-Markdown files', function () {
    expect(array_keys(load('widgets/2.x')->pages))->toEqualCanonicalizing([
        '',
        'getting-started/installation',
        'getting-started/configuration',
        'components/button',
        'components/modal',
    ]);
});

it('builds the sidebar from folders in prefix order', function () {
    expect(outline(load('widgets/2.x')->navigation->items))->toBe([
        'Widgets 2.x',
        ['Getting started' => ['Installation', 'Configuration']],
        ['Components' => ['Button', 'Modal']],
    ]);
});

it('labels groups from docs.yaml and keeps numeric folder names as sections', function () {
    expect(outline(load('handbook')->navigation->items))->toBe([
        'Handbook',
        ['Getting started' => ['Your first day', 'Tools']],
        ['2024' => ['2024 retro']],
    ]);
});

it('adds pinned links from docs.yaml', function () {
    expect(load('handbook')->navigation->pinned)->toEqual([
        new NavigationItem(title: 'Status page', url: 'https://status.example.com'),
    ]);
});

it('takes titles from frontmatter, then the first heading', function () {
    $pages = load('handbook')->pages;

    expect($pages['onboarding/first-day']->title)->toBe('Your first day')
        ->and($pages['onboarding/tools']->title)->toBe('Tools')
        ->and($pages['onboarding/tools']->body)->toBe("# Tools\n");
});

it('carries frontmatter badges into the sidebar', function () {
    $components = load('widgets/2.x')->navigation->items[2];

    expect($components)->toBeInstanceOf(NavigationGroup::class)
        ->and($components->items[1])->toEqual(new NavigationItem(title: 'Modal', slug: 'components/modal', badge: 'New'));
});

it('finds pages and their neighbours in reading order', function () {
    $manifest = load('widgets/2.x');
    $installation = $manifest->page('/getting-started/installation/');

    expect($installation?->title)->toBe('Installation')
        ->and($manifest->previous($installation)?->slug)->toBe('')
        ->and($manifest->next($installation)?->slug)->toBe('getting-started/configuration')
        ->and($manifest->previous($manifest->page('')))->toBeNull()
        ->and($manifest->next($manifest->page('components/modal')))->toBeNull()
        ->and($manifest->page('missing'))->toBeNull();
});

it('orders unprefixed entries after prefixed ones, alphabetically', function () {
    $this->docs = docsFolder([
        'zebra.md' => '# Zebra',
        'apple.md' => '# Apple',
        '02-second.md' => '# Second',
        '10-tenth.md' => '# Tenth',
        '01-first.md' => '# First',
        'index.md' => '# Home',
    ]);

    expect(outline((new Loader)->load(new PathSource($this->docs))->navigation->items))
        ->toBe(['Home', 'First', 'Second', 'Tenth', 'Apple', 'Zebra']);
});

it('falls back to the file name when a page has no title', function () {
    $this->docs = docsFolder(['01-getting_started.md' => 'No heading here.']);

    expect((new Loader)->load(new PathSource($this->docs))->page('getting_started')?->title)->toBe('Getting started');
});

it('ignores headings inside code fences when finding a title', function () {
    $this->docs = docsFolder(['page.md' => "```md\n# Not this\n```\n\n# This one"]);

    expect((new Loader)->load(new PathSource($this->docs))->page('page')?->title)->toBe('This one');
});

it('fails on an unknown docs.yaml key', function () {
    $this->docs = docsFolder(['docs.yaml' => "group:\n  a: b\n", 'index.md' => '# Home']);

    (new Loader)->load(new PathSource($this->docs));
})->throws(InvalidContent::class, 'Unknown key [group] in [docs.yaml]. Did you mean [groups]?');

it('fails on invalid frontmatter with the file name', function () {
    $this->docs = docsFolder(['guide/page.md' => "---\ntitel: Page\n---\n# Page"]);

    (new Loader)->load(new PathSource($this->docs));
})->throws(InvalidContent::class, 'Unknown key [titel] in [guide/page.md].');

it('fails on malformed pinned links', function () {
    $this->docs = docsFolder(['docs.yaml' => "pinned:\n  - title: Missing url\n"]);

    (new Loader)->load(new PathSource($this->docs));
})->throws(InvalidContent::class, 'The [pinned] key in [docs.yaml] must be a list of links with a title and a url.');

it('loads an empty manifest from a missing folder', function () {
    $manifest = (new Loader)->load(new PathSource(TestCase::fixture('missing')));

    expect($manifest->pages)->toBe([])
        ->and($manifest->navigation->items)->toBe([]);
});

it('collects redirects from docs.yaml and redirect_from', function () {
    expect(load('handbook')->redirects)->toBe(['welcome' => 'onboarding/first-day'])
        ->and(load('widgets/2.x')->redirect('/components/buttons/'))->toBe('components/button')
        ->and(load('widgets/2.x')->redirect('components/modal'))->toBeNull();
});

it('keeps absolute redirect targets and never shadows a page', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "redirects:\n  old: https://example.com/new\n  /legacy/: /elsewhere\n  page: other\n",
        'page.md' => '# Page',
    ]);

    expect((new Loader)->load(new PathSource($this->docs))->redirects)
        ->toBe(['old' => 'https://example.com/new', 'legacy' => '/elsewhere']);
});

it('fails on malformed redirects', function () {
    $this->docs = docsFolder(['docs.yaml' => "redirects:\n  - old\n  - [new]\n"]);

    (new Loader)->load(new PathSource($this->docs));
})->throws(InvalidContent::class, 'The [redirects] key in [docs.yaml] must be a map of old paths to new paths or URLs.');

it('reads the version declaration from docs.yaml', function () {
    $this->docs = docsFolder(['docs.yaml' => "versions: folders\n"]);

    expect((new Loader)->versions(new PathSource($this->docs)))->toBe('folders')
        ->and((new Loader)->versions(new PathSource(TestCase::fixture('handbook'))))->toBeNull();
});
