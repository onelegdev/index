<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

/**
 * A sidebar group generated from a folder: a heading over its links, or a
 * collapsible section whose label links to the folder's index page.
 */
final readonly class NavigationGroup
{
    /**
     * @param  list<NavigationItem|NavigationGroup>  $items
     * @param  NavigationItem|null  $index  The folder's index page, when the label links to it
     */
    public function __construct(
        public string $label,
        public array $items,
        public bool $collapsible = false,
        public bool $collapsed = false,
        public ?NavigationItem $index = null,
    ) {}

    /**
     * Whether the page with this slug is the group's index or one of its links.
     */
    public function contains(?string $slug): bool
    {
        if ($slug === null) {
            return false;
        }

        if ($this->index?->slug === $slug) {
            return true;
        }

        foreach ($this->items as $item) {
            if ($item instanceof self ? $item->contains($slug) : $item->slug === $slug) {
                return true;
            }
        }

        return false;
    }
}
