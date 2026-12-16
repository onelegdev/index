<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown\Extensions\Examples;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * `<x-index::example file="counter" region="usage" />` on a line of its own.
 */
final class ExampleBlock extends AbstractBlock
{
    public function __construct(
        public readonly string $file,
        public readonly ?string $region = null,
    ) {
        parent::__construct();
    }
}
