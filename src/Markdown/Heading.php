<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown;

/**
 * A heading listed in a page's table of contents.
 */
final readonly class Heading
{
    public function __construct(
        public int $level,
        public string $id,
        public string $text,
    ) {}
}
