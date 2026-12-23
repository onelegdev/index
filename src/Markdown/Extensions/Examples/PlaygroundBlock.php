<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Examples;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * `<x-rubric::playground file="button" />` on a line of its own.
 */
final class PlaygroundBlock extends AbstractBlock
{
    public function __construct(public readonly string $file)
    {
        parent::__construct();
    }
}
