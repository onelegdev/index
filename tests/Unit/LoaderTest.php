<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Onelegdev\Index\Content\InvalidContent;
use Onelegdev\Index\Content\Loader;
use Onelegdev\Index\Content\Manifest;
use Onelegdev\Index\Content\NavigationGroup;
use Onelegdev\Index\Content\NavigationItem;
use Onelegdev\Index\Content\NavigationTab;
use Onelegdev\Index\Content\Page;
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
        ->and($pages['onboarding/tools']->body())->toBe("# Tools\n");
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

it('keeps every letter of a title taken from the first heading', function () {
    // The UTF-8 of Å ends in the byte 0x85, which \R takes for a line break outside UTF-8 mode.
    $this->docs = docsFolder(['page.md' => "# Åtgärder\n\nText."]);

    expect((new Loader)->load(new PathSource($this->docs))->page('page')?->title)->toBe('Åtgärder');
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

it('rejects pinned links with a scheme other than http or https', function (string $url) {
    $this->docs = docsFolder(['docs.yaml' => 'pinned:'.PHP_EOL.'  - title: Link'.PHP_EOL.'    url: '.json_encode($url).PHP_EOL]);

    (new Loader)->load(new PathSource($this->docs));
})->with([
    'javascript' => 'javascript:alert(1)',
    'uppercase' => 'JavaScript:alert(1)',
    'leading space' => ' javascript:alert(1)',
    'tab inside' => "java\tscript:alert(1)",
    'newline inside' => "java\nscript:alert(1)",
    'data' => 'data:text/html,<script>alert(1)</script>',
    'vbscript' => 'vbscript:msgbox(1)',
])->throws(InvalidContent::class, 'must be a list of links with an http, https or relative url');

it('accepts pinned links over http, https and relative urls', function (string $url) {
    $this->docs = docsFolder(['docs.yaml' => 'pinned:'.PHP_EOL.'  - title: Link'.PHP_EOL.'    url: '.json_encode($url).PHP_EOL]);

    expect((new Loader)->load(new PathSource($this->docs))->navigation->pinned[0]->url)->toBe($url);
})->with([
    'https' => 'https://example.com',
    'http' => 'HTTP://example.com',
    'protocol-relative' => '//example.com/path',
    'absolute path' => '/changelog',
    'relative path' => 'guide/install',
    'fragment' => '#top',
]);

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

it('tells redirect targets that leave the site', function (string $target, bool $external) {
    expect(Loader::isExternal($target))->toBe($external);
})->with([
    'https url' => ['https://example.com/new', true],
    'other scheme' => ['javascript:alert(1)', true],
    'protocol-relative' => ['//example.com', true],
    'backslash' => ['/\\example.com', true],
    'whitespace' => [" /\t/example.com", true],
    'absolute path' => ['/elsewhere', false],
    'slug' => ['components/button', false],
]);

it('fails on malformed redirects', function () {
    $this->docs = docsFolder(['docs.yaml' => "redirects:\n  - old\n  - [new]\n"]);

    (new Loader)->load(new PathSource($this->docs));
})->throws(InvalidContent::class, 'The [redirects] key in [docs.yaml] must be a map of old paths to new paths or URLs.');

it('reads the version declaration from docs.yaml', function () {
    $this->docs = docsFolder(['docs.yaml' => "versions: folders\n"]);

    expect((new Loader)->versions(new PathSource($this->docs)))->toBe('folders')
        ->and((new Loader)->versions(new PathSource(TestCase::fixture('handbook'))))->toBeNull();
});

it('makes top-level folders headings and nested folders collapsible', function () {
    $this->docs = docsFolder([
        '01-guides/01-intro.md' => '# Intro',
        '01-guides/02-forms/index.md' => '# Forms overview',
        '01-guides/02-forms/01-inputs.md' => '# Inputs',
    ]);

    [$guides] = (new Loader)->load(new PathSource($this->docs))->navigation->items;

    expect($guides)->toBeInstanceOf(NavigationGroup::class)
        ->collapsible->toBeFalse()
        ->and($guides->items[1])
        ->label->toBe('Forms')
        ->collapsible->toBeTrue()
        ->collapsed->toBeTrue()
        ->index->toEqual(new NavigationItem(title: 'Forms overview', slug: 'guides/forms'))
        ->and(outline($guides->items[1]->items))->toBe(['Inputs']);
});

it('reads group labels, styles and collapsed state from docs.yaml', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "groups:\n  01-guides:\n    label: Start here\n    style: collapsible\n    collapsed: false\n  01-guides/02-forms:\n    style: heading\n  reference: API\n",
        '01-guides/01-intro.md' => '# Intro',
        '01-guides/02-forms/index.md' => '# Forms',
        'reference/index.md' => '# Reference',
    ]);

    [$guides, $reference] = (new Loader)->load(new PathSource($this->docs))->navigation->items;

    expect($guides)
        ->label->toBe('Start here')
        ->collapsible->toBeTrue()
        ->collapsed->toBeFalse()
        ->and($guides->items[1])
        ->collapsible->toBeFalse()
        ->index->toBeNull()
        ->and(outline($guides->items[1]->items))->toBe(['Forms'])
        ->and($reference)
        ->label->toBe('API')
        ->collapsible->toBeFalse();
});

it('keeps a collapsible group\'s index page in reading order', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "groups:\n  guides: { style: collapsible }\n",
        'index.md' => '# Home',
        'guides/index.md' => '# Guides',
        'guides/setup.md' => '# Setup',
    ]);

    $manifest = (new Loader)->load(new PathSource($this->docs));

    expect($manifest->navigation->slugs())->toBe(['', 'guides', 'guides/setup'])
        ->and($manifest->next($manifest->page('guides')))->title->toBe('Setup')
        ->and($manifest->navigation->items[1]->contains('guides/setup'))->toBeTrue()
        ->and($manifest->navigation->items[1]->contains(''))->toBeFalse();
});

it('labels sidebar links from sidebar_label and leaves hidden pages out', function () {
    $this->docs = docsFolder([
        'index.md' => "---\nsidebar_label: Overview\n---\n# Welcome to Widgets",
        'upgrade.md' => "---\nhidden: true\n---\n# Upgrading from 1.x",
        'old/legacy.md' => "---\nhidden: true\n---\n# Legacy",
    ]);

    $manifest = (new Loader)->load(new PathSource($this->docs));

    expect(outline($manifest->navigation->items))->toBe(['Overview'])
        ->and($manifest->page('')?->title)->toBe('Welcome to Widgets')
        ->and($manifest->page('upgrade'))->not->toBeNull()
        ->and($manifest->next($manifest->page('')))->toBeNull()
        ->and($manifest->previous($manifest->page('upgrade')))->toBeNull();
});

it('round-trips group settings through the cached manifest', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "groups:\n  guides: { style: collapsible, collapsed: false }\n",
        'guides/index.md' => "---\nhidden: false\nsidebar_label: All guides\n---\n# Guides",
        'guides/setup.md' => '# Setup',
    ]);

    expectRoundTrip(new PathSource($this->docs));
});

it('fails on malformed group settings', function (string $yaml, string $message) {
    $this->docs = docsFolder(['docs.yaml' => $yaml]);

    expect(fn () => (new Loader)->load(new PathSource($this->docs)))->toThrow(InvalidContent::class, $message);
})->with([
    'unknown style' => ["groups:\n  guides: { style: tabs }\n", 'The [groups.guides.style] key in [docs.yaml] must be heading or collapsible.'],
    'unknown setting' => ["groups:\n  guides: { colapsed: true }\n", 'Unknown key [groups.guides.colapsed] in [docs.yaml]. Did you mean [groups.guides.collapsed]?'],
    'collapsed as a string' => ["groups:\n  guides: { collapsed: 'no' }\n", 'The [groups.guides.collapsed] key in [docs.yaml] must be true or false.'],
    'a list' => ["groups:\n  guides: [a]\n", 'The [groups.guides] key in [docs.yaml] must be a label or a map of group settings.'],
]);

it('splits the sidebar into tabs from docs.yaml', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "tabs:\n  Guide: [01-guides]\n  API: [reference, 03-hooks]\n",
        'index.md' => '# Home',
        '01-guides/intro.md' => '# Intro',
        '02-extras/faq.md' => '# FAQ',
        '03-hooks/boot.md' => '# Boot',
        'reference/index.md' => '# Reference',
        'reference/old.md' => "---\nhidden: true\n---\n# Old",
    ]);

    $navigation = (new Loader)->load(new PathSource($this->docs))->navigation;
    [$guide, $api] = $navigation->tabs();

    expect(array_map(fn (NavigationTab $tab): string => $tab->label, $navigation->tabs()))->toBe(['Guide', 'API'])
        ->and(outline($guide->items))->toBe(['Home', ['Guides' => ['Intro']], ['Extras' => ['FAQ']]])
        ->and(outline($api->items))->toBe([['Hooks' => ['Boot']], ['Reference' => ['Reference']]])
        ->and($api->first())->toBe('hooks/boot')
        ->and($navigation->slugs())->toBe(['', 'guides/intro', 'extras/faq', 'hooks/boot', 'reference'])
        ->and($navigation->tab('reference/old'))->toBe($api)
        ->and($navigation->tab('missing'))->toBe($guide)
        ->and($navigation->within($api)->items)->toBe($api->items);
});

it('round-trips tabs through the cached manifest', function () {
    $this->docs = docsFolder([
        'docs.yaml' => "tabs:\n  Guide: []\n  API: [api]\n",
        'index.md' => '# Home',
        'api/index.md' => '# API',
    ]);

    expectRoundTrip(new PathSource($this->docs));
});

it('labels tabs that are numbers', function () {
    // YAML and PHP both keep `2026` as an integer key.
    $this->docs = docsFolder([
        'docs.yaml' => "tabs:\n  2026: [current]\n  2025: [archive]\n",
        'index.md' => '# Home',
        'current/intro.md' => '# Intro',
        'archive/old.md' => '# Old',
    ]);

    $navigation = (new Loader)->load(new PathSource($this->docs))->navigation;
    [$current, $archive] = $navigation->tabs();

    expect(array_map(fn (NavigationTab $tab): string => $tab->label, $navigation->tabs()))->toBe(['2026', '2025'])
        ->and(outline($current->items))->toBe(['Home', ['Current' => ['Intro']]])
        ->and(outline($archive->items))->toBe([['Archive' => ['Old']]]);

    expectRoundTrip(new PathSource($this->docs));
});

it('fails on malformed tabs', function (string $yaml, string $message) {
    $this->docs = docsFolder(['docs.yaml' => $yaml, 'guides/a.md' => '# A', 'api/b.md' => '# B']);

    expect(fn () => (new Loader)->load(new PathSource($this->docs)))->toThrow(InvalidContent::class, $message);
})->with([
    'a list' => ["tabs:\n  - guides\n", 'The [tabs] key in [docs.yaml] must be a map of tab labels to lists of folders.'],
    'a string of folders' => ["tabs:\n  Guide: guides\n", 'The [tabs.Guide] key in [docs.yaml] must be a list of folder names.'],
    'a missing folder' => ["tabs:\n  Guide: [guide]\n", 'The [tabs.Guide] key in [docs.yaml] must be a list of top-level folders, and [guide] is not one.'],
    'a folder twice' => ["tabs:\n  Guide: [guides]\n  API: [api, guides]\n", 'The [tabs.API] key in [docs.yaml] must be a list of folders no other tab names, and [guides] is in [Guide].'],
]);

it('leaves page bodies out of the cached manifest and reads them when asked', function () {
    $this->docs = docsFolder([
        'index.md' => "---\ntitle: Home\n---\n# Welcome\n\nHello.",
        'guide.md' => '# Guide',
    ]);

    $manifest = (new Loader)->load(new PathSource($this->docs));

    expect($manifest->toArray()['pages'])->each->not->toHaveKey('body');

    expectRoundTrip(new PathSource($this->docs));
});

it('keeps redirects from paths that are numbers through the cache', function () {
    // YAML and PHP both keep `2023` and `2024` as integer keys.
    $this->docs = docsFolder([
        'docs.yaml' => "redirects:\n  2023: changelog\n",
        'index.md' => '# Home',
        'changelog.md' => "---\nredirect_from: ['2024', '0']\n---\n# Changelog",
    ]);

    $manifest = (new Loader)->load(new PathSource($this->docs));

    expect($manifest->redirect('2023'))->toBe('changelog')
        ->and($manifest->redirect('2024'))->toBe('changelog')
        ->and($manifest->redirect('0'))->toBe('changelog');

    expectRoundTrip(new PathSource($this->docs));

    // A large manifest is cached as JSON.
    $decoded = json_decode(json_encode($manifest->toArray(), JSON_THROW_ON_ERROR), true);

    expect(Manifest::fromArray($decoded, fn (string $file): string => '')?->redirects)->toBe($manifest->redirects);
});

it('reads a cached manifest of another shape as missing', function (Closure $change) {
    $this->docs = docsFolder([
        'docs.yaml' => "pinned:\n  - { title: Changelog, url: 'https://example.com/changelog' }\nredirects:\n  old: guides/setup\n",
        'index.md' => '# Home',
        'guides/index.md' => '# Guides',
        'guides/setup.md' => "---\nsince: '1.3'\n---\n# Setup",
    ]);

    $data = (new Loader)->load(new PathSource($this->docs))->toArray();

    expect(Manifest::fromArray($data, fn (string $file): string => ''))->not->toBeNull()
        ->and(Manifest::fromArray($change($data), fn (string $file): string => ''))->toBeNull();
})->with([
    'a page without a slug' => [function (array $data): array {
        unset($data['pages'][0]['slug']);

        return $data;
    }],
    'a title that is not a string' => [function (array $data): array {
        $data['pages'][0]['title'] = ['Home'];

        return $data;
    }],
    'a front matter key this release does not know' => [function (array $data): array {
        $data['pages'][0]['front_matter']['layout'] = 'wide';

        return $data;
    }],
    'no navigation' => [function (array $data): array {
        unset($data['items']);

        return $data;
    }],
    'a navigation entry that is not an array' => [function (array $data): array {
        $data['items'][] = 'Guides';

        return $data;
    }],
    'a group that is not collapsible or not' => [function (array $data): array {
        $data['items'] = array_map(fn (array $item): array => isset($item['group']) ? [...$item, 'collapsible' => 'yes'] : $item, $data['items']);

        return $data;
    }],
    'a pinned link without a title' => [function (array $data): array {
        unset($data['pinned'][0]['title']);

        return $data;
    }],
    'a redirect that is not a string' => [function (array $data): array {
        $data['redirects']['old'] = null;

        return $data;
    }],
]);

/**
 * A manifest read back from its cached array has the same pages and
 * navigation, and reads each page's body from its file.
 */
function expectRoundTrip(PathSource $source): void
{
    $loader = new Loader;
    $manifest = $loader->load($source);
    $cached = Manifest::fromArray($manifest->toArray(), fn (string $file): string => $loader->body($source, $file));

    expect($cached)->not->toBeNull();

    $bodies = fn (Manifest $manifest): array => array_map(fn (Page $page): string => $page->body(), $manifest->pages);

    expect($cached->toArray())->toBe($manifest->toArray())
        ->and($cached->navigation)->toEqual($manifest->navigation)
        ->and($bodies($cached))->toBe($bodies($manifest));
}
