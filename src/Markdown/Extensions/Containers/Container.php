<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Containers;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * A `::: tip` … `:::` block.
 */
final class Container extends AbstractBlock
{
    public function __construct(
        public readonly string $type,
        public readonly ?string $title,
    ) {
        parent::__construct();
    }
}
