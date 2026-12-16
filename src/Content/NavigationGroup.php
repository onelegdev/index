<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

/**
 * A sidebar group generated from a folder.
 */
final readonly class NavigationGroup
{
    /**
     * @param  list<NavigationItem|NavigationGroup>  $items
     */
    public function __construct(
        public string $label,
        public array $items,
    ) {}
}
