<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Onelegdev\Index\Content\Navigation;
use Onelegdev\Index\Content\NavigationGroup;
use Onelegdev\Index\Content\NavigationItem;
use Onelegdev\Index\Content\NavigationTab;
use Onelegdev\Index\Kits\FileTree;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Tests\TestCase;

it('shows breadcrumbs above a page in a group', function () {
    $this->withProjects(['widgets' => [
        'title' => 'Widgets',
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => 'folders',
    ]]);

    $html = $this->get('/docs/widgets/getting-started/installation')->assertOk()->getContent();

    expect($html)->toContain('data-index-breadcrumbs')
        ->toMatch('#<span>Getting started</span>.*<span aria-current="page"[^>]*>Installation</span>#s');

    expect($this->get('/docs/widgets')->assertOk()->getContent())->not->toContain('data-index-breadcrumbs');
});

it('traces a page through its tab and groups', function () {
    $navigation = new Navigation([], [
        new NavigationTab('Guide', [
            new NavigationItem('Home', ''),
            new NavigationGroup('Forms', [
                new NavigationGroup('Inputs', [new NavigationItem('Text', 'forms/inputs/text')], index: new NavigationItem('Inputs', 'forms/inputs')),
            ]),
        ]),
    ]);

    expect($navigation->trail('forms/inputs/text'))->toBe([
        ['label' => 'Guide', 'slug' => ''],
        ['label' => 'Forms', 'slug' => null],
        ['label' => 'Inputs', 'slug' => 'forms/inputs'],
    ])
        // A group's index page is the group itself.
        ->and($navigation->trail('forms/inputs'))->toBe([['label' => 'Guide', 'slug' => ''], ['label' => 'Forms', 'slug' => null]])
        ->and((new Navigation([], [new NavigationItem('Home', '')]))->trail(''))->toBe([]);
});

it('renders tabs with Markdown in their panels', function () {
    $html = app(Renderer::class)->render(<<<'MD'
    <x-index::tabs>
    <x-index::tab label="Composer">

    Run **composer**.

    </x-index::tab>
    <x-index::tab label="Manual">

    Copy the files.

    </x-index::tab>
    </x-index::tabs>
    MD)->html;

    expect($html)
        ->toMatch('#role="tab"[^>]*aria-selected="true"[^>]*>Composer</button>#s')
        ->toMatch('#role="tab"[^>]*aria-selected="false"[^>]*>Manual</button>#s')
        ->toContain('data-index-tab="Composer"', 'x-show="active === 0"', 'data-index-tab="Manual"', 'x-show="active === 1"', '<strong>composer</strong>')
        ->and(substr_count($html, 'x-cloak'))->toBe(1);
});

it('keeps the panels of nested tabs apart', function () {
    $html = Blade::render(<<<'BLADE'
    <x-index::tabs>
        <x-index::tab label="Outer A">
            <x-index::tabs>
                <x-index::tab label="Inner 1">one</x-index::tab>
                <x-index::tab label="Inner 2">two</x-index::tab>
            </x-index::tabs>
        </x-index::tab>
        <x-index::tab label="Outer B">b</x-index::tab>
    </x-index::tabs>
    BLADE);

    preg_match_all('#role="tablist".*?</div>#s', $html, $lists);

    expect($lists[0])->toHaveCount(2)
        ->and($lists[0][0])->toContain('Outer A', 'Outer B')->not->toContain('Inner')
        ->and($lists[0][1])->toContain('Inner 1', 'Inner 2')->not->toContain('Outer');
});

it('syncs the reader’s choice across code groups', function () {
    $html = app(Renderer::class)->render(<<<'MD'
    <x-index::code-group>
    <x-index::tab label="npm">

    ```bash
    npm install
    ```

    </x-index::tab>
    <x-index::tab label="pnpm">

    ```bash
    pnpm install
    ```

    </x-index::tab>
    </x-index::code-group>
    MD)->html;

    expect($html)->toContain('data-index-code-group', 'data-sync="code-group"', 'x-on:index-tabs.window', '>npm</button>', '>pnpm</button>', 'data-language="bash"');
});

it('reads a file tree from a nested list', function () {
    $html = app(Renderer::class)->render(<<<'MD'
    <x-index::file-tree>

    - docs/
      - **index.md** the home page
      - 01-guides
        - install.md
    - README.md

    </x-index::file-tree>
    MD)->html;

    expect(FileTree::parse("<ul>\n<li>docs/\n<ul>\n<li><strong>index.md</strong> the home page</li>\n<li>01-guides\n<ul><li>install.md</li></ul></li>\n</ul>\n</li>\n<li>README.md</li>\n</ul>"))->toBe([
        ['name' => 'docs', 'directory' => true, 'comment' => '', 'highlighted' => false, 'children' => [
            ['name' => 'index.md', 'directory' => false, 'comment' => 'the home page', 'highlighted' => true, 'children' => []],
            ['name' => '01-guides', 'directory' => true, 'comment' => '', 'highlighted' => false, 'children' => [
                ['name' => 'install.md', 'directory' => false, 'comment' => '', 'highlighted' => false, 'children' => []],
            ]],
        ]],
        ['name' => 'README.md', 'directory' => false, 'comment' => '', 'highlighted' => false, 'children' => []],
    ])
        ->and(FileTree::parse('<p>No list</p>'))->toBe([])
        ->and($html)->toContain('data-index-file-tree', '<li data-directory>', '<li data-highlighted>', 'the home page')
        ->not->toContain('<strong>index.md</strong>');
});

it('numbers the steps of an ordered list', function () {
    $html = app(Renderer::class)->render("<x-index::steps>\n\n1. Install\n2. Configure\n\n</x-index::steps>")->html;

    expect($html)->toContain('data-index-steps')->toMatch('#<ol>\s*<li>Install</li>#');
});
