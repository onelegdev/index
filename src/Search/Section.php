<?php

declare(strict_types=1);

namespace Onelegdev\Index\Search;

/**
 * One searchable part of a page: its introduction, or the text below one
 * of its level-two or level-three headings.
 */
final readonly class Section
{
    /**
     * @param  string  $slug  The page's slug
     * @param  string  $title  The page's title
     * @param  string|null  $heading  The heading's text; null for the text above the first heading
     * @param  string|null  $anchor  The heading's id
     * @param  string  $text  The section's prose as plain text
     */
    public function __construct(
        public string $slug,
        public string $title,
        public ?string $heading,
        public ?string $anchor,
        public string $text,
    ) {}
}
