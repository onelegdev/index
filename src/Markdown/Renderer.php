<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown;

use Illuminate\Contracts\View\Factory;
use Illuminate\View\Compilers\BladeCompiler;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading as HeadingNode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalink;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;
use Onelegdev\Index\Examples\ExampleRepository;
use Onelegdev\Index\Markdown\Extensions\CodeBlocks\CodeBlockRenderer;
use Onelegdev\Index\Markdown\Extensions\CodeBlocks\CodeInfo;
use Onelegdev\Index\Markdown\Extensions\Components\ComponentExtension;
use Onelegdev\Index\Markdown\Extensions\Containers\ContainerExtension;
use Onelegdev\Index\Markdown\Extensions\Examples\ExampleExtension;
use Phiki\Phiki;

/**
 * Turns a page's Markdown into HTML: CommonMark and GitHub Flavored
 * Markdown, heading anchors, containers, highlighted code, examples and
 * snippets.
 *
 * In trusted docs, component tags, live examples and `+live` blocks stay
 * live Blade; the HTML around them is compiled into a Blade view only as
 * data, so `{{ }}` and `@` in docs stay text (see BladeEscaper). Untrusted
 * docs never reach Blade. `{{version}}` in link URLs is filled in.
 */
final class Renderer
{
    /** @var array<string, Environment> */
    private array $environments = [];

    private readonly RenderContext $context;

    private readonly Highlighter $highlighter;

    public function __construct(
        private readonly Factory $views,
        Phiki $phiki = new Phiki,
    ) {
        $this->context = new RenderContext;
        $this->highlighter = new Highlighter($views, $phiki);
    }

    /**
     * @param  bool  $trusted  Untrusted Markdown has its raw HTML escaped and shows examples as source.
     * @param  string|null  $version  Replaces `{{version}}` in link URLs; null drops the segment,
     *                                as latest and unversioned pages are served without one
     * @param  ExampleRepository|null  $examples  The version's examples and snippets, and whether they run live
     */
    public function render(string $markdown, bool $trusted = true, ?string $version = null, ?ExampleRepository $examples = null): RenderedMarkdown
    {
        $this->context->reset($trusted, $examples);

        $environment = $this->environment($trusted);
        $document = (new MarkdownParser($environment))->parse($markdown);

        $headings = [];
        $hasTitle = false;

        foreach ($document->iterator() as $node) {
            if ($node instanceof Link) {
                $node->setUrl(self::versionUrl($node->getUrl(), $version));

                continue;
            }

            if (! $node instanceof HeadingNode) {
                continue;
            }

            if ($node->getLevel() === 1) {
                $hasTitle = true;
            } elseif ($node->getLevel() <= 3 && ($id = $this->id($node)) !== null) {
                $headings[] = new Heading($node->getLevel(), $id, trim($this->text($node)));
            }
        }

        $html = (new HtmlRenderer($environment))->renderDocument($document)->getContent();
        $fragments = $this->context->fragments();

        if ($fragments !== []) {
            [$template, $segments] = BladeEscaper::escape($html, $this->context->nonce(), $fragments);

            $html = BladeCompiler::render($template, [BladeEscaper::SEGMENTS => $segments]);
        }

        return new RenderedMarkdown(
            html: $html,
            headings: $headings,
            hasTitle: $hasTitle,
        );
    }

    /**
     * The code of every `+live` block in a page, as snapshots are keyed.
     *
     * @return list<string>
     */
    public function liveBlocks(string $markdown): array
    {
        $blocks = [];

        foreach ((new MarkdownParser($this->environment(true)))->parse($markdown)->iterator() as $node) {
            if ($node instanceof FencedCode && CodeInfo::parse($node->getInfo() ?? '')->live) {
                $blocks[] = rtrim($node->getLiteral(), "\n");
            }
        }

        return $blocks;
    }

    /**
     * Fills the `{{version}}` placeholder of a link, as laravel/docs writes
     * `/docs/{{version}}/installation`. Only link URLs are rewritten, so the
     * placeholder stays as written in text and code.
     */
    public static function versionUrl(string $url, ?string $version): string
    {
        // CommonMark percent-encodes the braces of a link destination.
        $url = (string) preg_replace('/%7B%7Bversion%7D%7D/i', '{{version}}', $url);

        if (! str_contains($url, '{{version}}')) {
            return $url;
        }

        if ($version === null) {
            return (string) preg_replace('#/\{\{version\}\}(?=[/?\#]|$)|\{\{version\}\}/?#', '', $url);
        }

        return str_replace('{{version}}', rawurlencode($version), $url);
    }

    private function environment(bool $trusted): Environment
    {
        $key = $trusted ? 'trusted' : 'untrusted';

        if (isset($this->environments[$key])) {
            return $this->environments[$key];
        }

        $environment = new Environment([
            'html_input' => $trusted ? 'allow' : 'escape',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'html_class' => 'index-anchor',
                'id_prefix' => '',
                'fragment_prefix' => '',
                'apply_id_to_heading' => true,
                'insert' => 'after',
                'min_heading_level' => 2,
                'max_heading_level' => 4,
                'symbol' => '#',
                'title' => '',
            ],
        ]);

        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new HeadingPermalinkExtension);
        $environment->addExtension(new ContainerExtension($this->views));
        $environment->addExtension(new ComponentExtension($this->context, $trusted));
        $environment->addExtension(new ExampleExtension($this->context, $this->highlighter, $this->views));
        $environment->addRenderer(FencedCode::class, new CodeBlockRenderer($this->highlighter, $this->context), 10);

        return $this->environments[$key] = $environment;
    }

    private function id(HeadingNode $heading): ?string
    {
        foreach ($heading->children() as $child) {
            if ($child instanceof HeadingPermalink) {
                return $child->getSlug();
            }
        }

        return null;
    }

    private function text(Node $node): string
    {
        $text = '';

        foreach ($node->children() as $child) {
            $text .= match (true) {
                $child instanceof HeadingPermalink => '',
                $child instanceof Text, $child instanceof Code => $child->getLiteral(),
                default => $this->text($child),
            };
        }

        return $text;
    }
}
