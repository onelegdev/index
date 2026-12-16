<?php

declare(strict_types=1);

use Onelegdev\Index\Markdown\Extensions\CodeBlocks\CodeInfo;
use Onelegdev\Index\Markdown\Heading;
use Onelegdev\Index\Markdown\RenderedMarkdown;
use Onelegdev\Index\Markdown\Renderer;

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
    'live flag is not a title' => ['blade +live', new CodeInfo('blade')],
]);

it('keeps Blade syntax in docs inert', function () {
    $html = markdown("Write `{{ \$user->name }}` and @if or email hello@example.com.\n\n```blade\n@foreach (\$users as \$user)\n{{ \$user->name }}\n@endforeach\n```")->html;

    expect($html)
        ->toContain('<code>{{ $user-&gt;name }}</code>')
        ->toContain('@if or email')
        ->toContain('@foreach');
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
