<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown;

use Illuminate\Contracts\View\Factory;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading as HeadingNode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalink;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;
use Onelegdev\Index\Markdown\Extensions\CodeBlocks\CodeBlockRenderer;
use Onelegdev\Index\Markdown\Extensions\Containers\ContainerExtension;
use Phiki\Phiki;

/**
 * Turns a page's Markdown into HTML: CommonMark and GitHub Flavored
 * Markdown, heading anchors, containers and highlighted code.
 *
 * The HTML is never compiled as Blade, so `{{ }}` and `@` in docs stay text.
 */
final class Renderer
{
    /** @var array<string, Environment> */
    private array $environments = [];

    public function __construct(
        private readonly Factory $views,
        private readonly Phiki $phiki = new Phiki,
    ) {}

    /**
     * @param  bool  $trusted  Untrusted Markdown has its raw HTML escaped.
     */
    public function render(string $markdown, bool $trusted = true): RenderedMarkdown
    {
        $environment = $this->environment($trusted);
        $document = (new MarkdownParser($environment))->parse($markdown);

        $headings = [];
        $hasTitle = false;

        foreach ($document->iterator() as $node) {
            if (! $node instanceof HeadingNode) {
                continue;
            }

            if ($node->getLevel() === 1) {
                $hasTitle = true;
            } elseif ($node->getLevel() <= 3 && ($id = $this->id($node)) !== null) {
                $headings[] = new Heading($node->getLevel(), $id, trim($this->text($node)));
            }
        }

        return new RenderedMarkdown(
            html: (new HtmlRenderer($environment))->renderDocument($document)->getContent(),
            headings: $headings,
            hasTitle: $hasTitle,
        );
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
        $environment->addRenderer(FencedCode::class, new CodeBlockRenderer($this->views, $this->phiki), 10);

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
