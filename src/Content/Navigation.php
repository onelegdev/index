<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

/**
 * The sidebar for one version of a project: pinned links first, then the
 * pages and groups generated from folders.
 */
final readonly class Navigation
{
    /**
     * @param  list<NavigationItem>  $pinned
     * @param  list<NavigationItem|NavigationGroup>  $items
     */
    public function __construct(
        public array $pinned,
        public array $items,
    ) {}

    /**
     * Page slugs in reading order, as the sidebar lists them.
     *
     * @return list<string>
     */
    public function slugs(): array
    {
        return self::flatten($this->items);
    }

    /**
     * @param  list<NavigationItem|NavigationGroup>  $items
     * @return list<string>
     */
    private static function flatten(array $items): array
    {
        $slugs = [];

        foreach ($items as $item) {
            if ($item instanceof NavigationGroup) {
                if ($item->index?->slug !== null) {
                    $slugs[] = $item->index->slug;
                }

                array_push($slugs, ...self::flatten($item->items));
            } elseif ($item->slug !== null) {
                $slugs[] = $item->slug;
            }
        }

        return $slugs;
    }
}
