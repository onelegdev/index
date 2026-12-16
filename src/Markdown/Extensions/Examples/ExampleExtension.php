<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown\Extensions\Examples;

use Illuminate\Contracts\View\Factory;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\ExtensionInterface;
use Onelegdev\Index\Markdown\Highlighter;
use Onelegdev\Index\Markdown\RenderContext;

/**
 * Live examples and playgrounds from a version's `examples/` folder, and
 * snippets imported from any file in the docs folder.
 */
final readonly class ExampleExtension implements ExtensionInterface
{
    public function __construct(
        private RenderContext $context,
        private Highlighter $highlighter,
        private Factory $views,
    ) {}

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $renderer = new ExampleRenderer($this->context, $this->highlighter, $this->views);

        $environment
            // Ahead of component tags, which would otherwise claim <x-index::example>.
            ->addBlockStartParser(new ExampleStartParser, 50)
            ->addRenderer(ExampleBlock::class, $renderer)
            ->addRenderer(SnippetBlock::class, $renderer)
            ->addRenderer(PlaygroundBlock::class, $renderer);
    }
}
