<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown\Extensions\Containers;

use Illuminate\Contracts\View\Factory;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Renders a container through the kit: `details` as a disclosure, every
 * other type as a callout.
 */
final readonly class ContainerRenderer implements NodeRendererInterface
{
    public function __construct(private Factory $views) {}

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (! $node instanceof Container) {
            throw new InvalidArgumentException('Expected a '.Container::class.' node.');
        }

        return $this->views->make('index::markdown.container', [
            'type' => $node->type,
            'title' => $node->title,
            'content' => new HtmlString($childRenderer->renderNodes($node->children())),
        ])->render();
    }
}
