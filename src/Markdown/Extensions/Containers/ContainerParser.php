<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Containers;

use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

/**
 * Keeps a container open until a line of at least as many colons as
 * opened it, so an outer `::::` can hold an inner `:::`.
 */
final class ContainerParser extends AbstractBlockContinueParser
{
    private Container $block;

    public function __construct(
        private readonly int $fenceLength,
        string $type,
        ?string $title,
    ) {
        $this->block = new Container($type, $title);
    }

    public function getBlock(): Container
    {
        return $this->block;
    }

    public function isContainer(): bool
    {
        return true;
    }

    public function canContain(AbstractBlock $childBlock): bool
    {
        return true;
    }

    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): BlockContinue
    {
        if (! $cursor->isIndented() && preg_match('/^\s*(:{3,})[ \t]*$/', $cursor->getRemainder(), $match) === 1
            && strlen($match[1]) >= $this->fenceLength) {
            return BlockContinue::finished();
        }

        return BlockContinue::at($cursor);
    }
}
