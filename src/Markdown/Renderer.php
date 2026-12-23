<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown;

use Illuminate\Contracts\View\Factory;
use Illuminate\View\Compilers\BladeCompiler;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading as HeadingNode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalink;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;
use Onelegdev\Rubric\Content\InvalidContent;
use Onelegdev\Rubric\Examples\ExampleRepository;
use Onelegdev\Rubric\Examples\Region;
use Onelegdev\Rubric\Markdown\Extensions\CodeBlocks\CodeBlockRenderer;
use Onelegdev\Rubric\Markdown\Extensions\CodeBlocks\CodeInfo;
use Onelegdev\Rubric\Markdown\Extensions\Components\ComponentExtension;
use Onelegdev\Rubric\Markdown\Extensions\Containers\ContainerExtension;
use Onelegdev\Rubric\Markdown\Extensions\Examples\ExampleBlock;
use Onelegdev\Rubric\Markdown\Extensions\Examples\ExampleExtension;
use Onelegdev\Rubric\Markdown\Extensions\Examples\PlaygroundBlock;
use Onelegdev\Rubric\Markdown\Extensions\Examples\SnippetBlock;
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
        $previous = $this->context->begin($trusted, $examples);

        try {
            [$html, $headings, $hasTitle, $fragments, $nonce] = $this->toHtml($markdown, $trusted, $version);
        } finally {
            $this->context->end($previous);
        }

        if ($fragments !== []) {
            [$template, $segments] = BladeEscaper::escape($html, $nonce, $fragments);

            $html = BladeCompiler::render($template, [BladeEscaper::SEGMENTS => $segments]);
        }

        return new RenderedMarkdown(
            html: $html,
            headings: $headings,
            hasTitle: $hasTitle,
            live: $fragments !== [],
        );
    }

    /**
     * The HTML of a page with live Blade left as placeholders, its headings,
     * whether it has a title, and the Blade fragments with their nonce.
     *
     * @return array{string, list<Heading>, bool, list<string>, string}
     */
    private function toHtml(string $markdown, bool $trusted, ?string $version): array
    {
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

        return [$html, $headings, $hasTitle, $this->context->fragments(), $this->context->nonce()];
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
     * A page split at its level-two and level-three headings, as plain text
     * for search: the text above the first heading has no heading. Code,
     * examples and raw HTML are left out. Nothing is rendered, so no
     * example runs.
     *
     * @return list<array{0: string|null, 1: string|null, 2: string}> Heading, its anchor, and the text below it
     */
    public function sections(string $markdown): array
    {
        $document = (new MarkdownParser($this->environment(true)))->parse($markdown);
        $sections = [];
        [$heading, $anchor, $text] = [null, null, ''];

        foreach ($document->children() as $node) {
            if ($node instanceof HeadingNode && $node->getLevel() <= 3) {
                if ($node->getLevel() === 1 || ($id = $this->id($node)) === null) {
                    continue;
                }

                if ($heading !== null || trim($text) !== '') {
                    $sections[] = [$heading, $anchor, self::squish($text)];
                }

                [$heading, $anchor, $text] = [self::squish($this->text($node)), $id, ''];

                continue;
            }

            $text .= ' '.$this->plain($node);
        }

        if ($heading !== null || trim($text) !== '') {
            $sections[] = [$heading, $anchor, self::squish($text)];
        }

        return $sections;
    }

    /**
     * A page as Markdown for readers that aren't browsers: examples and
     * playgrounds become their source, snippets are imported, `+live`
     * fences become plain code and `{{version}}` links are filled in.
     * Nothing is rendered, so no example runs. A missing example keeps
     * its tag, as `rubric:check` reports it.
     *
     * @param  string|null  $title  Added as a level-one heading when the Markdown has none
     */
    public function export(string $markdown, ?string $version = null, ?ExampleRepository $examples = null, ?string $title = null): string
    {
        $document = (new MarkdownParser($this->environment(true)))->parse($markdown);
        // Lines as CommonMark counts them. \R would also match the byte 0x85
        // inside characters such as Å, because the pattern isn't in UTF-8 mode.
        $lines = preg_split('/\r\n|\n|\r/', $markdown) ?: [];
        $replacements = [];
        $code = [];

        foreach ($document->iterator() as $node) {
            if ($node instanceof HeadingNode && $node->getLevel() === 1) {
                $title = null;
            }

            if (! $node instanceof AbstractBlock || $node->getStartLine() === null) {
                continue;
            }

            $start = $node->getStartLine() - 1;
            $end = ($node->getEndLine() ?? $node->getStartLine()) - 1;

            if ($node instanceof FencedCode || $node instanceof IndentedCode) {
                array_push($code, ...range($start, $end));

                if ($node instanceof FencedCode && CodeInfo::parse($node->getInfo() ?? '')->live) {
                    $replacements[$start] = [$start, (string) preg_replace('/\s\+live\b/', '', $lines[$start] ?? '')];
                }

                continue;
            }

            if ($examples !== null && ($source = $this->source($node, $examples)) !== null) {
                $replacements[$start] = [$end, self::fence(...$source)];
            }
        }

        $code = array_flip($code);
        $output = [];

        for ($line = 0, $count = count($lines); $line < $count; $line++) {
            if (isset($replacements[$line])) {
                [$end, $replacement] = $replacements[$line];
                $output[] = $replacement;
                $line = $end;

                continue;
            }

            $output[] = isset($code[$line])
                ? $lines[$line]
                : (string) preg_replace_callback(
                    '/(\]\(\s*<?|^\s{0,3}\[[^\]]+\]:\s*<?)([^\s)>]*\{\{version\}\}[^\s)>]*)/',
                    fn (array $match): string => $match[1].self::versionUrl($match[2], $version),
                    $lines[$line],
                );
        }

        $markdown = trim(implode("\n", $output), "\n")."\n";

        return $title === null ? $markdown : "# {$title}\n\n".$markdown;
    }

    /**
     * The code an example, snippet or playground stands for, and its language.
     *
     * @return array{0: string, 1: string}|null
     */
    private function source(Node $node, ExampleRepository $examples): ?array
    {
        try {
            return match (true) {
                $node instanceof ExampleBlock => [$examples->find($node->file)->source($node->region), 'blade'],
                $node instanceof SnippetBlock => [Region::extract($examples->file($node->path), $node->region, $node->path), Highlighter::language($node->path)],
                $node instanceof PlaygroundBlock => [($playground = $examples->playground($node->file))->usage($playground->defaults()), 'blade'],
                default => null,
            };
        } catch (InvalidContent) {
            return null;
        }
    }

    /**
     * A fenced code block long enough that the code's own backticks can't close it.
     */
    private static function fence(string $code, string $language): string
    {
        preg_match_all('/`+/', $code, $runs);
        $fence = str_repeat('`', max([3, ...array_map(fn (string $run): int => strlen($run) + 1, $runs[0])]));

        return $fence.$language."\n".$code."\n".$fence;
    }

    /**
     * The prose of a block as plain text, without code, examples or raw HTML.
     */
    private function plain(Node $node): string
    {
        if ($node instanceof FencedCode || $node instanceof IndentedCode || $node instanceof HtmlBlock
            || $node instanceof ExampleBlock || $node instanceof SnippetBlock || $node instanceof PlaygroundBlock) {
            return '';
        }

        if ($node instanceof Text || $node instanceof Code) {
            return $node->getLiteral();
        }

        if ($node instanceof Newline) {
            return ' ';
        }

        $text = '';

        foreach ($node->children() as $child) {
            if (! $child instanceof HeadingPermalink) {
                $text .= ($child instanceof AbstractBlock ? ' ' : '').$this->plain($child);
            }
        }

        return $text;
    }

    private static function squish(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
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
                'html_class' => 'rubric-anchor',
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
