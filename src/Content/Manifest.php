<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

/**
 * Everything Index knows about one docs folder: its pages, navigation and
 * redirects.
 */
final readonly class Manifest
{
    /**
     * @param  array<string, Page>  $pages  Keyed by slug
     * @param  array<string, string>  $redirects  Old slug => new slug, or an absolute path or URL
     */
    public function __construct(
        public array $pages,
        public Navigation $navigation,
        public array $redirects = [],
    ) {}

    /**
     * Where a slug that is not a page has moved to, from `redirect_from` in
     * frontmatter or `redirects` in docs.yaml.
     */
    public function redirect(string $slug): ?string
    {
        return $this->redirects[trim($slug, '/')] ?? null;
    }

    /**
     * The slug of the same page in this manifest, as another version's page
     * is found: by its slug, or through its `redirect_from` paths and this
     * manifest's redirects when it moved. Null when the page isn't here.
     */
    public function counterpart(Page $page): ?string
    {
        foreach ([$page->slug, ...$page->frontMatter->redirectFrom] as $slug) {
            $slug = trim($slug, '/');

            if ($this->page($slug) !== null) {
                return $slug;
            }

            $target = $this->redirect($slug);

            if ($target !== null && ! Loader::isUrl($target) && $this->page($target) !== null) {
                return $target;
            }
        }

        return null;
    }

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
