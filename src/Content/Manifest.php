<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

use Closure;
use UnexpectedValueException;

/**
 * Everything Rubric knows about one docs folder: its pages, navigation and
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
     * The manifest toArray() wrote, or null when the cached value has another
     * shape, such as one written by another release of Rubric, so the caller
     * reads the docs again instead of failing.
     *
     * @param  array<array-key, mixed>  $data  As toArray() returns it
     * @param  Closure(string): string  $body  Reads the Markdown of a page, given its file, when the page needs it
     */
    public static function fromArray(array $data, Closure $body): ?self
    {
        try {
            $pages = [];

            foreach (self::list($data, 'pages') as $page) {
                $file = self::string($page, 'file');
                $slug = self::string($page, 'slug');
                $frontMatter = self::array($page, 'front_matter');

                $pages[$slug] = new Page(
                    file: $file,
                    slug: $slug,
                    title: self::string($page, 'title'),
                    frontMatter: FrontMatter::fromArray(array_filter($frontMatter, fn (mixed $value): bool => $value !== null && $value !== []), $file),
                    body: fn (): string => $body($file),
                );
            }

            $pinned = array_map(self::pageItemFromArray(...), self::list($data, 'pinned'));
            $items = array_map(self::entryFromArray(...), self::list($data, 'items'));
            $redirects = [];

            // PHP keeps a path such as `2024` as an integer key.
            foreach (self::array($data, 'redirects') as $from => $to) {
                if (! is_string($to)) {
                    throw new UnexpectedValueException;
                }

                $redirects[(string) $from] = $to;
            }
        } catch (UnexpectedValueException|InvalidContent) {
            return null;
        }

        return new self($pages, new Navigation($pinned, $items), $redirects);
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
     *
     * @throws UnexpectedValueException
     */
    private static function entryFromArray(array $data): NavigationItem|NavigationGroup|NavigationTab
    {
        if (array_key_exists('tab', $data)) {
            $folders = self::array($data, 'folders');

            if (! array_is_list($folders) || array_filter($folders, is_string(...)) !== $folders) {
                throw new UnexpectedValueException;
            }

            /** @var list<string> $folders */
            return new NavigationTab(
                label: self::string($data, 'tab'),
                items: array_map(self::itemFromArray(...), self::list($data, 'items')),
                folders: $folders,
            );
        }

        return self::itemFromArray($data);
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws UnexpectedValueException
     */
    private static function itemFromArray(array $data): NavigationItem|NavigationGroup
    {
        if (! array_key_exists('group', $data)) {
            return self::pageItemFromArray($data);
        }

        $index = $data['index'] ?? null;

        if ($index !== null && ! is_array($index)) {
            throw new UnexpectedValueException;
        }

        return new NavigationGroup(
            label: self::string($data, 'group'),
            items: array_map(self::itemFromArray(...), self::list($data, 'items')),
            collapsible: self::bool($data, 'collapsible'),
            collapsed: self::bool($data, 'collapsed'),
            index: $index === null ? null : self::pageItemFromArray($index),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws UnexpectedValueException
     */
    private static function pageItemFromArray(array $data): NavigationItem
    {
        return new NavigationItem(
            self::string($data, 'title'),
            self::nullableString($data, 'slug'),
            self::nullableString($data, 'url'),
            self::nullableString($data, 'badge'),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws UnexpectedValueException
     */
    private static function string(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException;
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws UnexpectedValueException
     */
    private static function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return $value === null || is_string($value) ? $value : throw new UnexpectedValueException;
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws UnexpectedValueException
     */
    private static function bool(array $data, string $key): bool
    {
        return is_bool($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     *
     * @throws UnexpectedValueException
     */
    private static function array(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<array<array-key, mixed>>
     *
     * @throws UnexpectedValueException
     */
    private static function list(array $data, string $key): array
    {
        $list = self::array($data, $key);

        if (! array_is_list($list) || array_filter($list, is_array(...)) !== $list) {
            throw new UnexpectedValueException;
        }

        /** @var list<array<array-key, mixed>> $list */
        return $list;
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
