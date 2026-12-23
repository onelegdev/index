<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Components;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\DisallowedRawHtml\DisallowedRawHtmlRenderer;
use League\CommonMark\Extension\ExtensionInterface;
use Onelegdev\Rubric\Markdown\RenderContext;

/**
 * Blade and Livewire component tags written in Markdown. In trusted docs
 * they render live; in untrusted docs they are escaped like any raw HTML.
 */
final readonly class ComponentExtension implements ExtensionInterface
{
    public function __construct(
        private RenderContext $context,
        private bool $trusted,
    ) {}

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment
            ->addBlockStartParser(new ComponentBlockStartParser, 45)
            // Above the autolink parser, which would read `<livewire:counter/>` as a link.
            ->addInlineParser(new ComponentInlineParser, 60);

        // Above GitHub Flavored Markdown's filter, which still removes tags such as <script>.
        if ($this->trusted) {
            $environment
                ->addRenderer(HtmlBlock::class, new DisallowedRawHtmlRenderer(new RawHtmlRenderer($this->context)), 60)
                ->addRenderer(HtmlInline::class, new DisallowedRawHtmlRenderer(new RawHtmlRenderer($this->context)), 60);
        }
    }
}
