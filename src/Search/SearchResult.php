<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Search;

use Illuminate\Support\HtmlString;

/**
 * A section that matched a query, ready to list.
 */
final readonly class SearchResult
{
    /**
     * @param  string  $url  The page's URL, with the heading's anchor
     * @param  HtmlString  $excerpt  Escaped text around the first match, with matches in `<mark>`
     */
    public function __construct(
        public string $url,
        public string $title,
        public ?string $heading,
        public HtmlString $excerpt,
        public float $score,
    ) {}
}
