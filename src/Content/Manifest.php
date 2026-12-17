<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

use Closure;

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

    /**
     * The manifest as plain arrays, for a cache store that may refuse to
     * unserialize objects.
     *
     * @return array{pages: list<array<string, mixed>>, pinned: list<array<string, mixed>>, items: list<array<string, mixed>>, redirects: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'pages' => array_values(array_map(fn (Page $page): array => [
                'file' => $page->file,
                'slug' => $page->slug,
                'title' => $page->title,
                'front_matter' => [
                    'title' => $page->frontMatter->title,
                    'description' => $page->frontMatter->description,
                    'since' => $page->frontMatter->since,
                    'badge' => $page->frontMatter->badge,
                    'redirect_from' => $page->frontMatter->redirectFrom,
                    'sidebar_label' => $page->frontMatter->sidebarLabel,
                    'hidden' => $page->frontMatter->hidden,
                ],
            ], $this->pages)),
            'pinned' => array_map(self::itemToArray(...), $this->navigation->pinned),
            'items' => array_map(self::itemToArray(...), $this->navigation->items),
            'redirects' => $this->redirects,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data  As toArray() returns it
     * @param  Closure(string): string  $body  Reads the Markdown of a page, given its file, when the page needs it
     */
    public static function fromArray(array $data, Closure $body): self
    {
        $pages = [];

        foreach (self::list($data['pages'] ?? null) as $page) {
            $frontMatter = is_array($page['front_matter'] ?? null) ? $page['front_matter'] : [];

            $pages[(string) $page['slug']] = new Page(
                file: (string) $page['file'],
                slug: (string) $page['slug'],
                title: (string) $page['title'],
                frontMatter: FrontMatter::fromArray(array_filter($frontMatter, fn (mixed $value): bool => $value !== null && $value !== []), (string) $page['file']),
                body: fn (): string => $body((string) $page['file']),
            );
        }

        /** @var list<NavigationItem> $pinned */
        $pinned = array_map(self::itemFromArray(...), self::list($data['pinned'] ?? null));

        /** @var array<string, string> $redirects */
        $redirects = is_array($data['redirects'] ?? null) ? $data['redirects'] : [];

        return new self($pages, new Navigation($pinned, array_map(self::entryFromArray(...), self::list($data['items'] ?? null))), $redirects);
    }

    /**
     * @return array<string, mixed>
     */
    private static function itemToArray(NavigationItem|NavigationGroup|NavigationTab $item): array
    {
        if ($item instanceof NavigationTab) {
            return ['tab' => $item->label, 'items' => array_map(self::itemToArray(...), $item->items), 'folders' => $item->folders];
        }

        return $item instanceof NavigationGroup
            ? [
                'group' => $item->label,
                'items' => array_map(self::itemToArray(...), $item->items),
                'collapsible' => $item->collapsible,
                'collapsed' => $item->collapsed,
                'index' => $item->index === null ? null : self::itemToArray($item->index),
            ]
            : ['title' => $item->title, 'slug' => $item->slug, 'url' => $item->url, 'badge' => $item->badge];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function entryFromArray(array $data): NavigationItem|NavigationGroup|NavigationTab
    {
        if (isset($data['tab'])) {
            return new NavigationTab(
                label: (string) $data['tab'],
                items: array_map(self::itemFromArray(...), self::list($data['items'] ?? null)),
                folders: array_values(array_map(strval(...), is_array($data['folders'] ?? null) ? $data['folders'] : [])),
            );
        }

        return self::itemFromArray($data);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function itemFromArray(array $data): NavigationItem|NavigationGroup
    {
        if (isset($data['group'])) {
            $index = is_array($data['index'] ?? null) ? self::itemFromArray($data['index']) : null;

            return new NavigationGroup(
                label: (string) $data['group'],
                items: array_map(self::itemFromArray(...), self::list($data['items'] ?? null)),
                collapsible: ($data['collapsible'] ?? false) === true,
                collapsed: ($data['collapsed'] ?? false) === true,
                index: $index instanceof NavigationItem ? $index : null,
            );
        }

        $string = fn (string $key): ?string => isset($data[$key]) ? (string) $data[$key] : null;

        return new NavigationItem((string) $data['title'], $string('slug'), $string('url'), $string('badge'));
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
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
