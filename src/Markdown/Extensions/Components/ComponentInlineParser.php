<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Components;

use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * Reads a component tag inside a paragraph, such as
 * `<x-rubric::since version="1.3" />`, as inline HTML.
 */
final class ComponentInlineParser implements InlineParserInterface
{
    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex(ComponentTag::PATTERN);
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $tag = $inlineContext->getFullMatch();

        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new HtmlInline($tag));

        return true;
    }
}
