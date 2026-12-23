<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Components;

use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Parser\Block\HtmlBlockParser;
use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

/**
 * Opens an HTML block on a line that starts with a component tag. CommonMark
 * doesn't, because `x-rubric::callout` and `livewire:counter` aren't HTML
 * tag names. Like any HTML block, it ends at a blank line.
 */
final class ComponentBlockStartParser implements BlockStartParserInterface
{
    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented() || $cursor->getNextNonSpaceCharacter() !== '<') {
            return BlockStart::none();
        }

        if (preg_match(ComponentTag::LINE_START, $cursor->getRemainder()) !== 1) {
            return BlockStart::none();
        }

        // Like CommonMark's own seventh kind of HTML block, it can't interrupt a paragraph.
        if ($parserState->getParagraphContent() !== null) {
            return BlockStart::none();
        }

        return BlockStart::of(new HtmlBlockParser(HtmlBlock::TYPE_7_MISC_ELEMENT))->at($cursor);
    }
}
