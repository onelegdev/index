<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown\Extensions\CodeBlocks;

use Illuminate\Contracts\View\Factory;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Phiki\Adapters\CommonMark\Transformers\MetaTransformer;
use Phiki\Phiki;
use Phiki\Transformers\Meta;

/**
 * Highlights fenced code with Phiki in a light and a dark theme, and
 * frames it through the kit with its optional title.
 */
final readonly class CodeBlockRenderer implements NodeRendererInterface
{
    public const array THEMES = ['light' => 'github-light', 'dark' => 'github-dark'];

    public function __construct(
        private Factory $views,
        private Phiki $phiki,
    ) {}

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (! $node instanceof FencedCode) {
            throw new InvalidArgumentException('Expected a '.FencedCode::class.' node.');
        }

        $info = CodeInfo::parse($node->getInfo() ?? '');
        $grammar = $info->language !== '' && $this->phiki->environment->grammars->has($info->language)
            ? $info->language
            : 'txt';

        $html = $this->phiki->codeToHtml(rtrim($node->getLiteral(), "\n"), $grammar, self::THEMES)
            ->withMeta(new Meta(markdownInfo: $info->highlights))
            ->transformer(new MetaTransformer)
            ->toString();

        return $this->views->make('index::markdown.code', [
            'language' => $info->language,
            'title' => $info->title,
            'code' => new HtmlString($html),
        ])->render();
    }
}
