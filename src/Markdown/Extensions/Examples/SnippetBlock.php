<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Examples;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * `<<< examples/button-variants.blade.php#primary {2}`: a file's source,
 * or a region of it, imported as a code block.
 */
final class SnippetBlock extends AbstractBlock
{
    public function __construct(
        public readonly string $path,
        public readonly ?string $region = null,
        public readonly ?string $highlights = null,
    ) {
        parent::__construct();
    }
}
