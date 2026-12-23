<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Containers;

use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

/**
 * Opens a container on a line such as `::: warning Breaking change` or
 * `::: code-group`.
 */
final class ContainerStartParser implements BlockStartParserInterface
{
    public const array TYPES = ['note', 'info', 'tip', 'warning', 'danger', 'details', 'code-group'];

    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented() || $cursor->getNextNonSpaceCharacter() !== ':') {
            return BlockStart::none();
        }

        $matched = preg_match('/^\s*(:{3,})[ \t]*([a-z]+(?:-[a-z]+)*)(?:[ \t]+(.*?))?[ \t]*$/', $cursor->getRemainder(), $match);

        if ($matched !== 1 || ! in_array($match[2], self::TYPES, true)) {
            return BlockStart::none();
        }

        $title = ($match[3] ?? '') !== '' ? $match[3] : null;

        $cursor->advanceToEnd();

        return BlockStart::of(new ContainerParser(strlen($match[1]), $match[2], $title))->at($cursor);
    }
}
