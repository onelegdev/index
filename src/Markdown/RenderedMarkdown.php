<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown;

/**
 * The HTML of a page, with the headings its table of contents lists.
 */
final readonly class RenderedMarkdown
{
    /**
     * @param  list<Heading>  $headings  Level two and three headings, in order
     * @param  bool  $hasTitle  Whether the Markdown has its own level-one heading
     */
    public function __construct(
        public string $html,
        public array $headings,
        public bool $hasTitle,
    ) {}
}
