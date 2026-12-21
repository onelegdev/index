<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Onelegdev\Index\Content\Navigation;
use Onelegdev\Index\Content\NavigationGroup;
use Onelegdev\Index\Content\NavigationItem;
use Onelegdev\Index\Examples\Playground;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Markdown\Heading;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Search\SearchResult;
use Onelegdev\Index\Tests\TestCase;
use Onelegdev\Index\Versions\Version;
use Onelegdev\Index\Versions\VersionStatus;

function kitWidgets(string $kit): array
{
    return ['widgets' => [
        'title' => 'Widgets',
        'source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')],
        'versions' => 'folders',
        'kit' => $kit,
    ]];
}

/**
 * A folder that stands in for the app's resources/views/vendor/index.
 *
 * @param  array<string, string>  $views
 */
function appViews(array $views): string
{
    $root = docsFolder($views);

    app('view')->prependNamespace('index', $root);

    return $root;
}

it('renders the same fixture with the default kit', function () {
    $this->withProjects(kitWidgets('default'));

    $html = $this->get('/docs/widgets/1.3.x/getting-started/configuration')->assertOk()->getContent();

    expect($html)
        ->toContain('role="note" data-variant="tip"')
        ->toContain('data-version="2.x"')
        ->toContain('data-status="maintained"')
        ->not->toContain('data-flux-');
});

it('renders the same fixture with the Flux kit', function () {
    $this->withProjects(kitWidgets('flux'));

    $html = $this->get('/docs/widgets/1.3.x/getting-started/configuration')->assertOk()->getContent();

    expect($html)
        ->toContain('data-flux-callout')
        ->toContain('data-variant="tip"')
        ->toContain('data-flux-navlist')
        ->toContain('data-flux-menu')
        ->toContain('data-flux-modal', 'data-modal="index-search"', 'wire:model.live.debounce.200ms="query"')
        ->toContain('data-version="2.x"')
        ->toContain('data-status="maintained"')
        ->toContain('Publish the config with');
});

it('renders every page of every version with both kits', function (string $kit) {
    $this->withProjects(kitWidgets($kit));

    $this->artisan('index:check', ['project' => 'widgets'])->assertSuccessful();

    foreach (['', '2.x/components/modal', '1.3.x/components/button', '0.x/components/buttons', '3.0.0-beta.2/components/button'] as $path) {
        $this->get('/docs/widgets/'.$path)->assertOk();
    }
})->with(['default', 'flux']);

it('falls back to the default kit for components a kit leaves out', function () {
    $this->withProjects(kitWidgets('flux'));

    $resolver = app(KitResolver::class);

    expect($resolver->view('callout', 'flux'))->toBe('index::kits.flux.callout')
        ->and($resolver->view('toc', 'flux'))->toBe('index::kits.default.toc')
        ->and($resolver->view('callout'))->toBe('index::kits.default.callout');

    // Accordions need Flux Pro, so details keep the default disclosure.
    expect(KitResolver::fluxHas('accordion'))->toBeFalse()
        ->and(KitResolver::fluxProView('details'))->toBeNull()
        ->and(KitResolver::fluxHas('callout'))->toBeTrue()
        ->and(Blade::render('<x-index::details title="More">Body</x-index::details>'))->toContain('<details');
});

it('prefers an app override, then the project kit, then the default kit', function () {
    $root = appViews([
        'overrides/badge.blade.php' => '<em data-override>{{ $slot }}</em>',
        'kits/acme/callout.blade.php' => '@props([\'variant\' => \'note\'])<aside data-acme="{{ $variant }}">{{ $slot }}</aside>',
    ]);

    $resolver = app(KitResolver::class);

    expect($resolver->kits())->toContain('default', 'flux', 'acme')
        ->and($resolver->using('acme', fn (): string => Blade::render('<x-index::callout variant="warning">Careful</x-index::callout>')))
        ->toContain('<aside data-acme="warning">Careful</aside>')
        ->and($resolver->using('acme', fn (): string => Blade::render('<x-index::details>Body</x-index::details>')))->toContain('<details')
        ->and(Blade::render('<x-index::badge>New</x-index::badge>'))->toBe('<em data-override>New</em>')
        ->and(Blade::render('<x-index::callout>Plain</x-index::callout>'))->toContain('data-variant="note"');
});

it('restores the previous kit after rendering', function () {
    $resolver = app(KitResolver::class);

    $inner = $resolver->using('flux', fn (): string => $resolver->current());

    expect($inner)->toBe('flux')->and($resolver->current())->toBe('default');

    expect(fn () => $resolver->using('flux', fn () => throw new RuntimeException('render failed')))->toThrow(RuntimeException::class)
        ->and($resolver->current())->toBe('default');
});

it('rejects a kit that does not exist', function () {
    expect(fn () => app(KitResolver::class)->using('mary', fn (): null => null))
        ->toThrow(InvalidArgumentException::class, 'Run `php artisan index:kit mary`');

    $this->withProjects(kitWidgets('mary'));

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/docs/widgets'))->toThrow(InvalidArgumentException::class, 'The Index kit [mary] does not exist');
});

it('finds a kit by its folder alone', function () {
    $root = appViews(['kits/acme/callout.blade.php' => '<aside>{{ $slot }}</aside>']);

    $resolver = app(KitResolver::class);

    expect($resolver->using('acme', fn (): string => $resolver->current()))->toBe('acme')
        ->and($resolver->using('default', fn (): string => $resolver->current()))->toBe('default');

    foreach (['', '.', '..', 'acme/..', '../kits/acme', 'kits'] as $kit) {
        expect(fn () => $resolver->ensureExists($kit))->toThrow(InvalidArgumentException::class, 'does not exist');
    }
});

it('reports an unknown kit in index:check', function () {
    $this->withProjects(kitWidgets('mary'));

    $this->artisan('index:check')
        ->expectsOutputToContain('The Index kit [mary] does not exist')
        ->assertFailed();
});

/**
 * Sample props for every semantic component, as Index renders them.
 *
 * @return array<string, array<string, mixed>>
 */
function componentSamples(): array
{
    $project = Project::fromConfig('widgets', ['source' => ['driver' => 'path', 'path' => TestCase::fixture('widgets')]]);
    $navigation = new Navigation(
        pinned: [new NavigationItem('Website', url: 'https://example.com')],
        items: [new NavigationItem('Home', ''), new NavigationGroup('Guides', [new NavigationItem('Install', 'guides/install', badge: 'New')])],
    );
    $playground = Playground::parse('button', "component: widgets::button\nprops:\n  variant: { type: select, options: [primary, danger] }\n  disabled: { type: boolean }\n  slot: { type: text, default: Save }", 'examples/button.yaml');

    return [
        'badge' => ['slot' => 'New'],
        'banner' => ['status' => VersionStatus::Maintained, 'href' => '/docs/widgets'],
        'breadcrumbs' => ['items' => [['label' => 'Guides', 'href' => '/docs/guides'], ['label' => 'Install']]],
        'callout' => ['variant' => 'warning', 'title' => 'Careful', 'slot' => '<p>Body</p>'],
        'card' => ['title' => 'Fast', 'slot' => '<p>Body</p>'],
        'code' => ['title' => 'app.php', 'language' => 'php', 'slot' => '<pre>code</pre>'],
        'code-group' => ['slot' => '<div role="tabpanel"><pre>code</pre></div>'],
        'details' => ['title' => 'More', 'slot' => '<p>Body</p>'],
        'example' => ['preview' => new HtmlString('<button>Preview</button>'), 'static' => true, 'slot' => '<pre>code</pre>'],
        'file-tree' => ['slot' => '<ul><li>src/<ul><li>Index.php</li></ul></li></ul>'],
        'link-card' => ['title' => 'Install', 'href' => '/docs/install', 'description' => 'Get started.'],
        'nav.group' => ['label' => 'Guides', 'slot' => '<li>Item</li>'],
        'nav.item' => ['href' => '/docs/install', 'badge' => 'New', 'current' => true, 'slot' => 'Install'],
        'nav.tabs' => ['tabs' => [['label' => 'Guide', 'href' => '/docs', 'current' => true], ['label' => 'API', 'href' => '/docs/api', 'current' => false]]],
        'page-actions' => ['markdown' => '/docs/widgets/index.md'],
        'pager' => ['previous' => ['title' => 'Intro', 'href' => '/a'], 'next' => ['title' => 'Install', 'href' => '/b']],
        'playground' => ['playground' => $playground, 'values' => $playground->defaults(), 'preview' => new HtmlString('<button>Save</button>'), 'code' => new HtmlString('<pre>code</pre>')],
        'props-table' => ['props' => $playground->props],
        'prose' => ['slot' => '<h2>Heading</h2><p>Text</p>'],
        'search' => ['project' => $project, 'query' => 'inst', 'results' => [new SearchResult('/docs/guides/install#setup', 'Install', 'Setup', new HtmlString('<mark>Inst</mark>all it.'), 12.0)]],
        'search-trigger' => [],
        'sidebar' => ['project' => $project, 'navigation' => $navigation, 'url' => fn (string $slug): string => '/docs/'.$slug, 'current' => 'index'],
        'steps' => ['slot' => '<ol><li>Install</li></ol>'],
        'tab' => ['label' => 'npm', 'slot' => '<p>npm install</p>'],
        'table' => ['columns' => ['Name', 'Type'], 'rows' => [['id', 'int']]],
        'tabs' => ['slot' => '<div role="tabpanel">Panel</div>'],
        'toc' => ['headings' => [new Heading(2, 'install', 'Install')]],
        'version-switcher' => [
            'current' => Version::fromLabel('2.x'),
            'versions' => [
                ['label' => '3.0.0-beta.2', 'href' => '/next', 'status' => VersionStatus::Next, 'current' => false],
                ['label' => '3.0.0-alpha.1', 'href' => '/alpha', 'status' => VersionStatus::PreRelease, 'current' => false],
                ['label' => '2.x', 'href' => '/latest', 'status' => VersionStatus::Latest, 'current' => true],
                ['label' => '0.x', 'href' => '/old', 'status' => VersionStatus::Unmaintained, 'current' => false],
            ],
        ],
    ];
}

it('declares a sample for every semantic component', function () {
    expect(array_keys(componentSamples()))->toEqualCanonicalizing(KitResolver::COMPONENTS);
});

it('renders every component in every kit', function (string $kit) {
    $resolver = app(KitResolver::class);

    foreach (componentSamples() as $component => $data) {
        $slot = $data['slot'] ?? '';
        unset($data['slot']);

        $bindings = implode(' ', array_map(fn (string $key): string => ':'.$key.'="$'.str_replace('-', '_', $key).'"', array_keys($data)));
        $variables = array_combine(array_map(fn (string $key): string => str_replace('-', '_', $key), array_keys($data)), $data);

        $html = $resolver->using($kit, fn (): string => Blade::render(
            "<x-index::{$component} {$bindings}>{!! \$__slot !!}</x-index::{$component}>",
            [...$variables, '__slot' => $slot],
        ));

        expect(trim($html))->not->toBe('', "<x-index::{$component}> rendered nothing in the [{$kit}] kit.");
    }

    expect($resolver->current())->toBe('default');
})->with(['default', 'flux']);

it('keeps the markers Index and its tests rely on in every kit', function (string $kit) {
    $samples = componentSamples();
    $render = fn (string $blade, array $data = []): string => app(KitResolver::class)->using($kit, fn (): string => Blade::render($blade, $data));

    expect($render('<x-index::callout variant="danger">x</x-index::callout>'))->toContain('data-variant="danger"')
        ->and($render('<x-index::banner :status="$status" />', ['status' => VersionStatus::Unmaintained]))->toContain('data-status="unmaintained"')
        ->and($render('<x-index::nav.item href="/a" :current="true">A</x-index::nav.item>'))->toContain('data-current')
        ->and($render('<x-index::nav.group label="Forms" :collapsible="true" :open="true" href="/forms" title="Forms" :current="true"><li>Inputs</li></x-index::nav.group>'))->toContain('data-index-nav-group', 'open', 'href="/forms"', 'data-current', 'Inputs')
        ->and($render('<x-index::nav.tabs :tabs="$tabs" />', $samples['nav.tabs']))->toContain('href="/docs/api"', 'data-current', 'wire:current.ignore')
        ->and($render('<x-index::nav.group label="Forms" :collapsible="true" :open="false"><li>Inputs</li></x-index::nav.group>'))->toContain('data-index-nav-group')->not->toMatch('#data-index-nav-group[^>]*\sopen#')
        ->and($render('<x-index::version-switcher :versions="$versions" :current="$current" />', $samples['version-switcher']))->toContain('data-version="3.0.0-beta.2"', 'Pre-releases', 'data-version="3.0.0-alpha.1"')
        ->and(html_entity_decode($render('<x-index::props-table :props="$props" />', $samples['props-table']), ENT_QUOTES))->toContain('data-prop="variant"', "'primary' | 'danger'")
        ->and($render('<x-index::search :project="$project" :query="$query" :results="$results" />', $samples['search']))->toContain('data-index-search-result', 'wire:model.live.debounce.200ms="query"', 'x-on:index-search.window')
        ->and($render('<x-index::breadcrumbs :items="$items" />', $samples['breadcrumbs']))->toContain('data-index-breadcrumbs', 'href="/docs/guides"', 'aria-current="page"')
        ->and($render('<x-index::card title="Fast">Body</x-index::card>'))->toContain('data-index-card', 'Fast', 'Body')
        ->and($render('<x-index::link-card title="Install" href="/docs/install" description="Get started." />'))->toContain('data-index-link-card', 'href="/docs/install"', 'wire:navigate', 'Get started.')
        ->and($render('<x-index::link-card title="Flux" href="https://fluxui.dev" />'))->not->toContain('wire:navigate')
        ->and($render('<x-index::table :columns="$columns" :rows="$rows" />', $samples['table']))->toContain('data-index-table', 'Type', 'int')
        ->and($render('<x-index::tabs><x-index::tab label="npm">A</x-index::tab><x-index::tab label="pnpm">B</x-index::tab></x-index::tabs>'))->toContain('data-index-tabs', 'role="tab"', 'data-index-tab="pnpm"', 'aria-controls=')
        ->and($render('<x-index::code-group><x-index::tab label="npm">A</x-index::tab></x-index::code-group>'))->toContain('data-index-code-group', 'data-sync="code-group"', 'data-index-tab="npm"')
        ->and($render('<x-index::file-tree><ul><li>src/<ul><li>Index.php</li></ul></li></ul></x-index::file-tree>'))->toContain('data-index-file-tree', 'data-directory', 'Index.php')
        ->and($render('<x-index::steps><ol><li>Install</li></ol></x-index::steps>'))->toContain('data-index-steps', 'Install')
        ->and($render('<x-index::search-trigger />'))->toContain('data-index-search-trigger', "\$dispatch('index-search')")
        ->and($render('<x-index::page-actions :markdown="$markdown" />', $samples['page-actions']))->toContain('data-index-page-actions', '/docs/widgets/index.md', 'https://claude.ai/new?q=')
        ->and(html_entity_decode($render('<x-index::toc :headings="$headings" />', $samples['toc']), ENT_QUOTES))->toContain('href="#install"', 'x-on:scroll.window.passive="update()"', "x-bind:aria-current=\"active === 'install' ? 'location' : null\"");
})->with(['default', 'flux']);

it('scaffolds a kit with every component stubbed', function () {
    $target = resource_path('views/vendor/index/kits/mary');

    $this->artisan('index:kit', ['name' => 'mary'])
        ->expectsOutputToContain("'kit' => 'mary'")
        ->assertSuccessful();

    foreach (KitResolver::COMPONENTS as $component) {
        expect($target.'/'.str_replace('.', '/', $component).'.blade.php')->toBeFile();
    }

    expect(File::get($target.'/callout.blade.php'))
        ->toContain("<x-index::callout> in this kit.\n    Props: ['variant' => 'note', 'title' => null]")
        ->toContain("@include('index::kits.default.callout')");

    // The app registers its vendor views when it boots.
    app('view')->prependNamespace('index', resource_path('views/vendor/index'));

    expect(app(KitResolver::class)->using('mary', fn (): string => Blade::render('<x-index::callout variant="tip">Hi</x-index::callout>')))
        ->toContain('data-variant="tip"');

    File::put($target.'/callout.blade.php', 'mine');

    $this->artisan('index:kit', ['name' => 'mary'])->assertSuccessful();
    expect(File::get($target.'/callout.blade.php'))->toBe('mine');

    $this->artisan('index:kit', ['name' => 'mary', '--copy' => true, '--force' => true])->assertSuccessful();
    expect(File::get($target.'/callout.blade.php'))->toBe(File::get(__DIR__.'/../../resources/views/kits/default/callout.blade.php'));

    File::deleteDirectory(resource_path('views/vendor/index'));
});

it('refuses kit names it cannot scaffold', function (string $name) {
    $this->artisan('index:kit', ['name' => $name])->assertFailed();
})->with(['default', 'Mary', '../mary']);
