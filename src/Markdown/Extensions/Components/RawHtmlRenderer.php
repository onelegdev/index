<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Components;

use InvalidArgumentException;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Onelegdev\Rubric\Markdown\RenderContext;

/**
 * Renders raw HTML in trusted docs. Component tags become live Blade
 * fragments; the HTML around them stays text.
 */
final readonly class RawHtmlRenderer implements NodeRendererInterface
{
    public function __construct(private RenderContext $context) {}

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (! $node instanceof HtmlBlock && ! $node instanceof HtmlInline) {
            throw new InvalidArgumentException('Expected an HTML block or inline HTML node.');
        }

        $html = '';

        foreach (ComponentTag::split($node->getLiteral()) as $index => $part) {
            $html .= $index % 2 === 1 ? $this->context->blade($part) : $part;
        }

        return $html;
    }
}
