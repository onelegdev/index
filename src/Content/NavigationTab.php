<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

/**
 * A section of the docs above the sidebar: the sidebar shows the links of
 * the tab that holds the current page.
 */
final readonly class NavigationTab
{
    /**
     * @param  list<NavigationItem|NavigationGroup>  $items
     * @param  list<string>  $folders  URL paths of the top-level folders in the tab
     */
    public function __construct(
        public string $label,
        public array $items,
        public array $folders = [],
    ) {}

    /**
     * The tab's first page in reading order, which its link opens.
     */
    public function first(): ?string
    {
        return Navigation::slugsOf($this->items)[0] ?? null;
    }

    /**
     * Whether the page with this slug is linked from the tab, or lives in one
     * of its folders without being linked, as a hidden page does.
     */
    public function contains(string $slug): bool
    {
        if (in_array($slug, Navigation::slugsOf($this->items), true)) {
            return true;
        }

        foreach ($this->folders as $folder) {
            if ($slug === $folder || str_starts_with($slug, $folder.'/')) {
                return true;
            }
        }

        return false;
    }
}
