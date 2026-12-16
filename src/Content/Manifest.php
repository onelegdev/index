<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

/**
 * Everything Index knows about one docs folder: its pages and navigation.
 */
final readonly class Manifest
{
    /**
     * @param  array<string, Page>  $pages  Keyed by slug
     */
    public function __construct(
        public array $pages,
        public Navigation $navigation,
    ) {}

    public function page(string $slug): ?Page
    {
        return $this->pages[trim($slug, '/')] ?? null;
    }

    public function previous(Page $page): ?Page
    {
        return $this->neighbour($page, -1);
    }

    public function next(Page $page): ?Page
    {
        return $this->neighbour($page, 1);
    }

    private function neighbour(Page $page, int $offset): ?Page
    {
        $slugs = $this->navigation->slugs();
        $position = array_search($page->slug, $slugs, true);

        if ($position === false || ! isset($slugs[$position + $offset])) {
            return null;
        }

        return $this->pages[$slugs[$position + $offset]] ?? null;
    }
}
