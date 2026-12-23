<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Containers;

use Illuminate\Contracts\View\Factory;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Onelegdev\Rubric\Markdown\Extensions\CodeBlocks\CodeInfo;

/**
 * Renders a container through the kit: `details` as a disclosure,
 * `code-group` as tabs over its code blocks, every other type as a callout.
 */
final readonly class ContainerRenderer implements NodeRendererInterface
{
    public function __construct(private Factory $views) {}

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (! $node instanceof Container) {
            throw new InvalidArgumentException('Expected a '.Container::class.' node.');
        }

        if ($node->type === 'code-group') {
            return $this->views->make('rubric::markdown.code-group', [
                'panels' => $this->panels($node, $childRenderer),
            ])->render();
        }

        return $this->views->make('rubric::markdown.container', [
            'type' => $node->type,
            'title' => $node->title,
            'content' => new HtmlString($childRenderer->renderNodes($node->children())),
        ])->render();
    }

    /**
     * One panel per code block, labelled with the block's title, else its
     * language. The title moves to the tab, so the frame drops it. Anything
     * else in the container joins the panel of the block before it.
     *
     * @return list<array{label: string, content: HtmlString}>
     */
    private function panels(Container $node, ChildNodeRendererInterface $childRenderer): array
    {
        /** @var list<string|null> $labels */
        $labels = [];

        /** @var list<list<Node>> $nodes */
        $nodes = [];

        foreach ($node->children() as $child) {
            if ($child instanceof FencedCode || $nodes === []) {
                $labels[] = null;
                $nodes[] = [];
            }

            $last = count($nodes) - 1;

            if ($child instanceof FencedCode) {
                $info = $child->getInfo() ?? '';
                $parsed = CodeInfo::parse($info);

                $labels[$last] = $parsed->title ?? ($parsed->language !== '' ? $parsed->language : null);
                $child->setInfo(trim((string) preg_replace(CodeInfo::TITLE, ' ', $info)));
            }

            $nodes[$last][] = $child;
        }

        $panels = [];

        foreach ($nodes as $index => $group) {
            $panels[] = [
                'label' => $labels[$index] ?? (string) ($index + 1),
                'content' => new HtmlString($childRenderer->renderNodes($group)),
            ];
        }

        return $panels;
    }
}
