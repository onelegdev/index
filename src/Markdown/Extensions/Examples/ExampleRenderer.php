<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown\Extensions\Examples;

use InvalidArgumentException;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Onelegdev\Index\Examples\Region;
use Onelegdev\Index\Markdown\Highlighter;
use Onelegdev\Index\Markdown\RenderContext;

/**
 * Renders an example beside its source, and a snippet as highlighted code.
 */
final readonly class ExampleRenderer implements NodeRendererInterface
{
    public function __construct(
        private RenderContext $context,
        private Highlighter $highlighter,
    ) {}

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        $examples = $this->context->examples();

        if ($node instanceof SnippetBlock) {
            $code = Region::extract($examples->file($node->path), $node->region, $node->path);

            return $this->highlighter->frame($code, Highlighter::language($node->path), basename($node->path), $node->highlights)->toHtml();
        }

        if (! $node instanceof ExampleBlock) {
            throw new InvalidArgumentException('Expected an example or snippet node.');
        }

        $example = $examples->find($node->file);
        [$preview, $static] = $this->context->preview($example->name, fn (): string => $examples->fragment($example));

        return $this->highlighter->example(
            $preview,
            $static,
            $this->highlighter->frame($example->source($node->region), 'blade', basename($example->file)),
        );
    }
}
