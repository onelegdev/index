<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Onelegdev\Rubric\Content\Navigation;
use Onelegdev\Rubric\Content\NavigationGroup;
use Onelegdev\Rubric\Content\NavigationItem;
use Onelegdev\Rubric\Examples\Playground;
use Onelegdev\Rubric\Kits\KitResolver;
use Onelegdev\Rubric\Markdown\Heading;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Search\SearchResult;
use Onelegdev\Rubric\Tests\TestCase;
use Onelegdev\Rubric\Versions\Version;
use Onelegdev\Rubric\Versions\VersionStatus;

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
 * A folder that stands in for the app's resources/views/vendor/rubric.
 *
 * @param  array<string, string>  $views
 */
function appViews(array $views): string
{
    $root = docsFolder($views);

    app('view')->prependNamespace('rubric', $root);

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
        ->toContain('data-flux-modal', 'data-modal="rubric-search"', 'wire:model.live.debounce.200ms="query"')
        ->toContain('data-version="2.x"')
        ->toContain('data-status="maintained"')
        ->toContain('Publish the config with');
});

it('renders every page of every version with both kits', function (string $kit) {
    $this->withProjects(kitWidgets($kit));

    $this->artisan('rubric:check', ['project' => 'widgets'])->assertSuccessful();

    foreach (['', '2.x/components/modal', '1.3.x/components/button', '0.x/components/buttons', '3.0.0-beta.2/components/button'] as $path) {
        $this->get('/docs/widgets/'.$path)->assertOk();
    }
})->with(['default', 'flux']);

it('falls back to the default kit for components a kit leaves out', function () {
    $this->withProjects(kitWidgets('flux'));

    $resolver = app(KitResolver::class);

    expect($resolver->view('callout', 'flux'))->toBe('rubric::kits.flux.callout')
        ->and($resolver->view('toc', 'flux'))->toBe('rubric::kits.default.toc')
        ->and($resolver->view('callout'))->toBe('rubric::kits.default.callout');

    // Accordions need Flux Pro, so details keep the default disclosure.
    expect(KitResolver::fluxHas('accordion'))->toBeFalse()
        ->and(KitResolver::fluxProView('details'))->toBeNull()
        ->and(KitResolver::fluxHas('callout'))->toBeTrue()
        ->and(Blade::render('<x-rubric::details title="More">Body</x-rubric::details>'))->toContain('<details');
});

it('prefers an app override, then the project kit, then the default kit', function () {
    $root = appViews([
        'overrides/badge.blade.php' => '<em data-override>{{ $slot }}</em>',
        'kits/acme/callout.blade.php' => '@props([\'variant\' => \'note\'])<aside data-acme="{{ $variant }}">{{ $slot }}</aside>',
    ]);

    $resolver = app(KitResolver::class);

    expect($resolver->kits())->toContain('default', 'flux', 'acme')
        ->and($resolver->using('acme', fn (): string => Blade::render('<x-rubric::callout variant="warning">Careful</x-rubric::callout>')))
        ->toContain('<aside data-acme="warning">Careful</aside>')
        ->and($resolver->using('acme', fn (): string => Blade::render('<x-rubric::details>Body</x-rubric::details>')))->toContain('<details')
        ->and(Blade::render('<x-rubric::badge>New</x-rubric::badge>'))->toBe('<em data-override>New</em>')
        ->and(Blade::render('<x-rubric::callout>Plain</x-rubric::callout>'))->toContain('data-variant="note"');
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
        ->toThrow(InvalidArgumentException::class, 'Run `php artisan rubric:kit mary`');

    $this->withProjects(kitWidgets('mary'));

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/docs/widgets'))->toThrow(InvalidArgumentException::class, 'The Rubric kit [mary] does not exist');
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

it('reports an unknown kit in rubric:check', function () {
    $this->withProjects(kitWidgets('mary'));

    $this->artisan('rubric:check')
        ->expectsOutputToContain('The Rubric kit [mary] does not exist')
        ->assertFailed();
});

/**
 * Sample props for every semantic component, as Rubric renders them.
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
        'file-tree' => ['slot' => '<ul><li>src/<ul><li>Rubric.php</li></ul></li></ul>'],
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
            "<x-rubric::{$component} {$bindings}>{!! \$__slot !!}</x-rubric::{$component}>",
            [...$variables, '__slot' => $slot],
        ));

        expect(trim($html))->not->toBe('', "<x-rubric::{$component}> rendered nothing in the [{$kit}] kit.");
    }

    expect($resolver->current())->toBe('default');
})->with(['default', 'flux']);

it('keeps the markers Rubric and its tests rely on in every kit', function (string $kit) {
    $samples = componentSamples();
    $render = fn (string $blade, array $data = []): string => app(KitResolver::class)->using($kit, fn (): string => Blade::render($blade, $data));

    expect($render('<x-rubric::callout variant="danger">x</x-rubric::callout>'))->toContain('data-variant="danger"')
        ->and($render('<x-rubric::banner :status="$status" />', ['status' => VersionStatus::Unmaintained]))->toContain('data-status="unmaintained"')
        ->and($render('<x-rubric::nav.item href="/a" :current="true">A</x-rubric::nav.item>'))->toContain('data-current')
        ->and($render('<x-rubric::nav.group label="Forms" :collapsible="true" :open="true" href="/forms" title="Forms" :current="true"><li>Inputs</li></x-rubric::nav.group>'))->toContain('data-rubric-nav-group', 'open', 'href="/forms"', 'data-current', 'Inputs')
        ->and($render('<x-rubric::nav.tabs :tabs="$tabs" />', $samples['nav.tabs']))->toContain('href="/docs/api"', 'data-current', 'wire:current.ignore')
        ->and($render('<x-rubric::nav.group label="Forms" :collapsible="true" :open="false"><li>Inputs</li></x-rubric::nav.group>'))->toContain('data-rubric-nav-group')->not->toMatch('#data-rubric-nav-group[^>]*\sopen#')
        ->and($render('<x-rubric::version-switcher :versions="$versions" :current="$current" />', $samples['version-switcher']))->toContain('data-version="3.0.0-beta.2"', 'Pre-releases', 'data-version="3.0.0-alpha.1"')
        ->and(html_entity_decode($render('<x-rubric::props-table :props="$props" />', $samples['props-table']), ENT_QUOTES))->toContain('data-prop="variant"', "'primary' | 'danger'")
        ->and($render('<x-rubric::search :project="$project" :query="$query" :results="$results" />', $samples['search']))->toContain('data-rubric-search-result', 'wire:model.live.debounce.200ms="query"', 'x-on:rubric-search.window')
        ->and($render('<x-rubric::breadcrumbs :items="$items" />', $samples['breadcrumbs']))->toContain('data-rubric-breadcrumbs', 'href="/docs/guides"', 'aria-current="page"')
        ->and($render('<x-rubric::card title="Fast">Body</x-rubric::card>'))->toContain('data-rubric-card', 'Fast', 'Body')
        ->and($render('<x-rubric::link-card title="Install" href="/docs/install" description="Get started." />'))->toContain('data-rubric-link-card', 'href="/docs/install"', 'wire:navigate', 'Get started.')
        ->and($render('<x-rubric::link-card title="Flux" href="https://fluxui.dev" />'))->not->toContain('wire:navigate')
        ->and($render('<x-rubric::table :columns="$columns" :rows="$rows" />', $samples['table']))->toContain('data-rubric-table', 'Type', 'int')
        ->and($render('<x-rubric::tabs><x-rubric::tab label="npm">A</x-rubric::tab><x-rubric::tab label="pnpm">B</x-rubric::tab></x-rubric::tabs>'))->toContain('data-rubric-tabs', 'role="tab"', 'data-rubric-tab="pnpm"', 'aria-controls=')
        ->and($render('<x-rubric::code-group><x-rubric::tab label="npm">A</x-rubric::tab></x-rubric::code-group>'))->toContain('data-rubric-code-group', 'data-sync="code-group"', 'data-rubric-tab="npm"')
        ->and($render('<x-rubric::file-tree><ul><li>src/<ul><li>Rubric.php</li></ul></li></ul></x-rubric::file-tree>'))->toContain('data-rubric-file-tree', 'data-directory', 'Rubric.php')
        ->and($render('<x-rubric::steps><ol><li>Install</li></ol></x-rubric::steps>'))->toContain('data-rubric-steps', 'Install')
        ->and($render('<x-rubric::search-trigger />'))->toContain('data-rubric-search-trigger', "\$dispatch('rubric-search')")
        ->and($render('<x-rubric::page-actions :markdown="$markdown" />', $samples['page-actions']))->toContain('data-rubric-page-actions', '/docs/widgets/index.md', 'https://claude.ai/new?q=')
        ->and(html_entity_decode($render('<x-rubric::toc :headings="$headings" />', $samples['toc']), ENT_QUOTES))->toContain('href="#install"', 'x-on:scroll.window.passive="update()"', "x-bind:aria-current=\"active === 'install' ? 'location' : null\"");
})->with(['default', 'flux']);

it('scaffolds a kit with every component stubbed', function () {
    $target = resource_path('views/vendor/rubric/kits/mary');

    $this->artisan('rubric:kit', ['name' => 'mary'])
        ->expectsOutputToContain("'kit' => 'mary'")
        ->assertSuccessful();

    foreach (KitResolver::COMPONENTS as $component) {
        expect($target.'/'.str_replace('.', '/', $component).'.blade.php')->toBeFile();
    }

    expect(File::get($target.'/callout.blade.php'))
        ->toContain("<x-rubric::callout> in this kit.\n    Props: ['variant' => 'note', 'title' => null]")
        ->toContain("@include('rubric::kits.default.callout')");

    // The app registers its vendor views when it boots.
    app('view')->prependNamespace('rubric', resource_path('views/vendor/rubric'));

    expect(app(KitResolver::class)->using('mary', fn (): string => Blade::render('<x-rubric::callout variant="tip">Hi</x-rubric::callout>')))
        ->toContain('data-variant="tip"');

    File::put($target.'/callout.blade.php', 'mine');

    $this->artisan('rubric:kit', ['name' => 'mary'])->assertSuccessful();
    expect(File::get($target.'/callout.blade.php'))->toBe('mine');

    $this->artisan('rubric:kit', ['name' => 'mary', '--copy' => true, '--force' => true])->assertSuccessful();
    expect(File::get($target.'/callout.blade.php'))->toBe(File::get(__DIR__.'/../../resources/views/kits/default/callout.blade.php'));

    File::deleteDirectory(resource_path('views/vendor/rubric'));
});

it('refuses kit names it cannot scaffold', function (string $name) {
    $this->artisan('rubric:kit', ['name' => $name])->assertFailed();
})->with(['default', 'Mary', '../mary']);
