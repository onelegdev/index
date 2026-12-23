<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\CodeBlocks;

use InvalidArgumentException;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Onelegdev\Rubric\Examples\ExampleRepository;
use Onelegdev\Rubric\Markdown\Highlighter;
use Onelegdev\Rubric\Markdown\RenderContext;

/**
 * Highlights fenced code. A fence flagged `+live` is Blade that also
 * renders above its source, as a live example does.
 */
final readonly class CodeBlockRenderer implements NodeRendererInterface
{
    public function __construct(
        private Highlighter $highlighter,
        private RenderContext $context,
    ) {}

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (! $node instanceof FencedCode) {
            throw new InvalidArgumentException('Expected a '.FencedCode::class.' node.');
        }

        $info = CodeInfo::parse($node->getInfo() ?? '');
        $code = $this->highlighter->frame($node->getLiteral(), $info->language, $info->title, $info->highlights);

        if (! $info->live) {
            return $code->toHtml();
        }

        $blade = rtrim($node->getLiteral(), "\n");
        [$preview, $static] = $this->context->preview(ExampleRepository::liveKey($blade), fn (): string => $blade);

        return $this->highlighter->example($preview, $static, $code);
    }
}
