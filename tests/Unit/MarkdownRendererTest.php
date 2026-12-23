<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Onelegdev\Rubric\Content\InvalidContent;
use Onelegdev\Rubric\Examples\ExampleMode;
use Onelegdev\Rubric\Examples\ExampleRepository;
use Onelegdev\Rubric\Markdown\Extensions\CodeBlocks\CodeInfo;
use Onelegdev\Rubric\Markdown\Heading;
use Onelegdev\Rubric\Markdown\RenderedMarkdown;
use Onelegdev\Rubric\Markdown\Renderer;
use Onelegdev\Rubric\Sources\PathSource;

function markdown(string $markdown, bool $trusted = true): RenderedMarkdown
{
    return app(Renderer::class)->render($markdown, $trusted);
}

it('renders CommonMark and GitHub Flavored Markdown', function () {
    $html = markdown("Some **bold** text.\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n- [x] Done\n\n~~gone~~")->html;

    expect($html)
        ->toContain('<strong>bold</strong>')
        ->toContain('<table>')
        ->toContain('type="checkbox"')
        ->toContain('<del>gone</del>');
});

it('anchors headings and lists level two and three in the table of contents', function () {
    $rendered = markdown("# Title\n\n## Install it\n\n### With `composer`\n\n#### Deep\n\n## Install it");

    expect($rendered->hasTitle)->toBeTrue()
        ->and($rendered->headings)->toEqual([
            new Heading(2, 'install-it', 'Install it'),
            new Heading(3, 'with-composer', 'With composer'),
            new Heading(2, 'install-it-1', 'Install it'),
        ])
        ->and($rendered->html)
        ->toContain('<h2 id="install-it">')
        ->toContain('href="#install-it"')
        ->toContain('<h4 id="deep">')
        ->not->toContain('<h1 id=');
});

it('reports pages without their own title', function () {
    expect(markdown('Just text.')->hasTitle)->toBeFalse();
});

it('renders containers as callouts with default and custom titles', function () {
    $html = markdown("::: tip\nUse **this**.\n:::\n\n::: danger Do not\nDelete it.\n:::")->html;

    expect($html)
        ->toContain('data-variant="tip"')
        ->toContain('>Tip</p>')
        ->toContain('<p>Use <strong>this</strong>.</p>')
        ->toContain('data-variant="danger"')
        ->toContain('>Do not</p>');
});

it('renders details containers as disclosures', function () {
    $html = markdown("::: details\nHidden.\n:::\n\n::: details Show more\nMore.\n:::")->html;

    expect($html)
        ->toContain('<details')
        ->toContain('>Details</summary>')
        ->toContain('>Show more</summary>')
        ->toContain('<p>Hidden.</p>');
});

it('renders code-group containers as tabs over their code blocks', function (bool $trusted) {
    $html = markdown(<<<'MD'
    ::: code-group
    ```bash title="npm"
    npm install
    ```

    ```bash title="pnpm" {1}
    pnpm install
    ```

    Then build.

    ```php
    $a = 1;
    ```
    :::
    MD, $trusted)->html;

    expect($html)
        ->toContain('data-rubric-code-group', 'data-sync="code-group"', '>npm</button>', '>pnpm</button>', '>php</button>')
        ->toContain('data-rubric-tab="pnpm"', 'class="line highlight"')
        // Titles name the tabs instead of framing the code.
        ->not->toContain('<figcaption')
        ->and(substr_count($html, 'role="tabpanel"'))->toBe(3)
        // Text after a code block stays in that block's panel.
        ->and($html)->toMatch('#data-rubric-tab="pnpm".*pnpm.*Then build\..*data-rubric-tab="php"#s');
})->with(['trusted' => true, 'untrusted' => false]);

it('nests containers opened with more colons', function () {
    $html = markdown(":::: warning\nOuter.\n\n::: tip\nInner.\n:::\n\nStill outer.\n::::\n\nAfter.")->html;

    $warning = strpos($html, 'data-variant="warning"');
    $tip = strpos($html, 'data-variant="tip"');
    $outer = strpos($html, 'Still outer.');
    $after = strpos($html, '<p>After.</p>');

    expect($warning)->toBeLessThan($tip)
        ->and($tip)->toBeLessThan($outer)
        ->and($outer)->toBeLessThan($after)
        ->and(substr_count($html, 'role="note"'))->toBe(2);
});

it('leaves unknown container types as text', function () {
    expect(markdown("::: unknown\nText.\n:::")->html)
        ->not->toContain('role="note"')
        ->toContain('::: unknown');
});

it('highlights code with a light and a dark theme', function () {
    $html = markdown("```php\n\$a = 1;\n```")->html;

    expect($html)
        ->toContain('data-language="php"')
        ->toContain('class="phiki language-php github-light phiki-themes github-dark"')
        ->toContain('--phiki-dark-color');
});

it('frames code with a title and highlighted lines', function () {
    $html = markdown("```php title=\"config/widgets.php\" {2}\n\$a = 1;\n\$b = 2;\n```")->html;

    expect($html)
        ->toContain('<figcaption')
        ->toContain('config/widgets.php</figcaption>')
        ->toContain('class="line highlight"')
        ->and(substr_count($html, 'line highlight'))->toBe(1);
});

it('falls back to plain text for unknown languages', function () {
    expect(markdown("```nope\ntext\n```")->html)
        ->toContain('<pre class="phiki github-light')
        ->toContain('<span class="token">text')
        ->not->toContain('language-nope');
});

it('parses fence info strings', function (string $info, CodeInfo $expected) {
    expect(CodeInfo::parse($info))->toEqual($expected);
})->with([
    'language only' => ['php', new CodeInfo('php')],
    'empty' => ['', new CodeInfo('')],
    'title with spaces' => ['blade title="My view.blade.php" {1,3-4}', new CodeInfo('blade', 'My view.blade.php', '{1,3-4}')],
    'single quotes' => ["bash title='Terminal'", new CodeInfo('bash', 'Terminal')],
    'bare title' => ['js title=app.js', new CodeInfo('js', 'app.js')],
    'live flag is not a title' => ['blade +live', new CodeInfo('blade', live: true)],
    'live flag with a title' => ['blade title="Demo" +live {2}', new CodeInfo('blade', 'Demo', '{2}', true)],
    'live inside a word is not a flag' => ['blade title=a+live', new CodeInfo('blade', 'a+live')],
]);

it('keeps Blade syntax in docs inert', function () {
    $html = markdown("Write `{{ \$user->name }}` and @if or email hello@example.com.\n\n```blade\n@foreach (\$users as \$user)\n{{ \$user->name }}\n@endforeach\n```")->html;

    expect($html)
        ->toContain('<code>{{ $user-&gt;name }}</code>')
        ->toContain('@if or email')
        ->toContain('@foreach');
});

it('still filters disallowed tags from trusted raw HTML', function () {
    expect(markdown('<x-rubric::badge>ok</x-rubric::badge> <script>alert(1)</script>')->html)
        ->toContain('&lt;script>')
        ->toContain('>ok</span>');
});

it('allows raw HTML from trusted sources and escapes it from untrusted ones', function () {
    expect(markdown('<div class="raw">Hi</div>')->html)->toContain('<div class="raw">Hi</div>')
        ->and(markdown('<div class="raw">Hi</div>', trusted: false)->html)->toContain('&lt;div class="raw"&gt;');
});

it('never renders unsafe links', function () {
    expect(markdown('[Click](javascript:alert(1))')->html)->not->toContain('javascript:');
});

it('fills {{version}} in link URLs only', function () {
    $markdown = "[Install](/docs/widgets/{{version}}/installation) and `/docs/{{version}}/x`\n\n```md\n[Install](/docs/{{version}}/installation)\n```";
    $html = app(Renderer::class)->render($markdown, version: '1.3.x')->html;

    expect($html)->toContain('href="/docs/widgets/1.3.x/installation"')
        ->toContain('<code>/docs/{{version}}/x</code>')
        ->toContain('{{version}}/installation');
});

it('drops the {{version}} segment for latest and unversioned pages', function (string $url, string $expected) {
    expect(Renderer::versionUrl($url, null))->toBe($expected);
})->with([
    ['/docs/{{version}}/installation', '/docs/installation'],
    ['/docs/%7B%7Bversion%7D%7D', '/docs'],
    ['{{version}}/installation', 'installation'],
    ['/docs/{{version}}#intro', '/docs#intro'],
    ['/docs/installation', '/docs/installation'],
]);

it('renders component tags in trusted docs as live Blade', function () {
    $html = markdown("<x-rubric::callout variant=\"tip\">\nFrom a **component**.\n</x-rubric::callout>\n\nAdded <x-rubric::since version=\"1.3\" /> here.")->html;

    expect($html)
        ->toContain('data-variant="tip"')
        ->toContain('From a **component**.')
        ->toContain('data-rubric-since="1.3"')
        ->toContain('Since 1.3')
        ->not->toContain('&lt;x-rubric');
});

it('keeps Blade syntax inert around live component tags', function () {
    $markdown = <<<'MD'
    <x-rubric::callout variant="note">
    {{ $secret }} @php echo 'ran'; @endphp <?php echo 'ran'; ?> {!! 'ran' !!}
    </x-rubric::callout>

    Write `{{ $user->name }}`, @if, @verbatim, @endverbatim and hello@example.com.

    ```blade
    @foreach ($users as $user)
        {{ $user->name }}
    @endforeach
    ```
    MD;

    $html = markdown($markdown)->html;

    expect($html)
        ->toContain('data-variant="note"')
        ->toContain("{{ \$secret }} @php echo 'ran'; @endphp <?php echo 'ran'; ?> {!! 'ran' !!}")
        ->toContain('<code>{{ $user-&gt;name }}</code>, @if, @verbatim, @endverbatim and <a href="mailto:hello@example.com">')
        ->toContain('@foreach')
        ->not->toContain('>ran<');
});

it('keeps the live Blade of a render that a view renders Markdown inside', function () {
    // A view composer, like an app's kit override, may render Markdown while the page becomes HTML.
    View::composer('rubric::markdown.container', function ($view): void {
        $view->with('title', new HtmlString(app(Renderer::class)->render('<x-rubric::since version="2.0" />')->html));
    });

    $html = markdown("<x-rubric::since version=\"1.3\" />\n\n::: tip\nNested.\n:::\n\n<x-rubric::since version=\"1.4\" />")->html;

    expect($html)
        ->toContain('Since 1.3')
        ->toContain('Since 2.0')
        ->toContain('Since 1.4')
        ->not->toContain('<!--rubric-blade:');
});

it('keeps the live Blade of a render when a render inside it throws', function () {
    View::composer('rubric::markdown.container', function ($view): void {
        try {
            // Without a docs folder, the example throws while its Markdown becomes HTML.
            app(Renderer::class)->render('<x-rubric::since version="2.0" />'."\n\n".'<x-rubric::example file="counter" />');
        } catch (InvalidContent) {
            $view->with('title', 'Caught');
        }
    });

    $html = markdown("<x-rubric::since version=\"1.3\" />\n\n::: tip\nNested.\n:::\n\n<x-rubric::since version=\"1.4\" />")->html;

    expect($html)
        ->toContain('Caught')
        ->toContain('Since 1.3')
        ->toContain('Since 1.4')
        ->not->toContain('Since 2.0')
        ->not->toContain('<!--rubric-blade:');
});

it('can not be tricked into compiling text as Blade by a forged placeholder', function () {
    $html = markdown("<x-rubric::badge>ok</x-rubric::badge>\n\n<!--rubric-blade:0000000000000000:0-->\n\nAnd `<!--rubric-blade:0000000000000000:0-->`")->html;

    expect($html)->toContain('<!--rubric-blade:0000000000000000:0-->')
        ->toContain('&lt;!--rubric-blade:0000000000000000:0--&gt;');
});

it('escapes component tags in untrusted docs', function () {
    $html = markdown("<x-rubric::callout>Hi</x-rubric::callout>\n\nInline <livewire:counter /> too.", trusted: false)->html;

    expect($html)
        ->toContain('&lt;x-rubric::callout&gt;Hi&lt;/x-rubric::callout&gt;')
        ->toContain('&lt;livewire:counter /&gt;')
        ->not->toContain('data-variant');
});

it('does not read a livewire tag as an autolink', function () {
    expect(markdown('<livewire:counter/>', trusted: false)->html)->not->toContain('href=');
});

it('renders +live blocks above their source', function () {
    $html = markdown("```blade +live\n<x-rubric::badge>Live {{ 1 + 1 }}</x-rubric::badge>\n```")->html;

    expect($html)
        ->toContain('data-rubric-example')
        ->toMatch('/<span [^>]*>Live 2<\/span>/')
        ->not->toContain('data-rubric-static')
        ->and(strip_tags($html))->toContain('&lt;x-rubric::badge&gt;Live {{ 1 + 1 }}');
});

it('shows +live blocks as source only in untrusted docs', function () {
    $html = markdown("```blade +live\n<x-rubric::badge>Live {{ 1 + 1 }}</x-rubric::badge>\n```", trusted: false)->html;

    expect($html)->not->toContain('data-rubric-example')
        ->not->toContain('Live 2')
        ->and(strip_tags($html))->toContain('&lt;x-rubric::badge&gt;Live {{ 1 + 1 }}');
});

it('needs a docs folder for examples and snippets', function (string $markdown) {
    markdown($markdown);
})->with([
    '<x-rubric::example file="counter" />',
    '<<< examples/counter.blade.php',
])->throws(InvalidContent::class, 'need a docs folder');

it('imports snippets with regions and highlighted lines', function () {
    $examples = new ExampleRepository(new PathSource(docsFolder([
        'config/widgets.php' => "<?php\n\nreturn [\n    // #region colour\n    'colour' => 'dark',\n    'size' => 'lg',\n    // #endregion\n];\n",
    ])), ExampleMode::Live, 'rubric-docs');

    $html = app(Renderer::class)->render("<<< config/widgets.php#colour {2}\n\n<<< config/widgets.php", examples: $examples)->html;

    expect($html)
        ->toContain('widgets.php</figcaption>')
        ->toContain('data-language="php"')
        ->and(substr_count($html, 'line highlight'))->toBe(1)
        ->and(substr_count($html, '#region'))->toBe(0)
        ->and(substr_count($html, 'colour'))->toBe(2);
});

it('rejects unknown example attributes', function () {
    markdown('<x-rubric::example file="counter" regoin="usage" />');
})->throws(InvalidContent::class, 'Unknown attribute [regoin]');

it('reads a cached page of another shape as missing', function (array $change) {
    $data = markdown("# Title\n\n## Usage\n\nText.")->toArray();

    expect(RenderedMarkdown::fromArray($data))->toEqual(markdown("# Title\n\n## Usage\n\nText."))
        ->and(RenderedMarkdown::fromArray([...$data, ...$change]))->toBeNull();
})->with([
    'a heading level that is not a number' => [['headings' => [['2', 'usage', 'Usage']]]],
    'a heading text that is not a string' => [['headings' => [[2, 'usage', ['Usage']]]]],
    'a heading without its text' => [['headings' => [[2, 'usage']]]],
    'no title flag' => [['has_title' => null]],
]);

it('exports text with Å whole and changes the lines CommonMark found', function () {
    $markdown = "Åsa såg ån.\n\n```blade +live\n<b>Hej</b>\n```";

    expect(app(Renderer::class)->export($markdown))->toBe("Åsa såg ån.\n\n```blade\n<b>Hej</b>\n```\n");
});
