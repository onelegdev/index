<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

/**
 * The sidebar for one version of a project: pinned links first, then the
 * pages and groups generated from folders, or the tabs that hold them.
 */
final readonly class Navigation
{
    /**
     * @param  list<NavigationItem>  $pinned
     * @param  list<NavigationItem|NavigationGroup>|list<NavigationTab>  $items  Tabs when docs.yaml declares them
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
        return self::slugsOf($this->items);
    }

    /**
     * @return list<NavigationTab>
     */
    public function tabs(): array
    {
        return array_values(array_filter($this->items, fn (object $item): bool => $item instanceof NavigationTab));
    }

    /**
     * The tab that holds the page with this slug; the first tab when no tab
     * does, and null without tabs.
     */
    public function tab(string $slug): ?NavigationTab
    {
        $tabs = $this->tabs();

        foreach ($tabs as $tab) {
            if ($tab->contains($slug)) {
                return $tab;
            }
        }

        return $tabs[0] ?? null;
    }

    /**
     * The sidebar of one tab: the pinned links and that tab's items.
     */
    public function within(?NavigationTab $tab): self
    {
        return $tab === null ? $this : new self($this->pinned, $tab->items);
    }

    /**
     * The tab and groups that hold the page with this slug, outermost first,
     * each with the slug of the page its label opens. A group whose index
     * is the page itself is left out.
     *
     * @return list<array{label: string, slug: string|null}>
     */
    public function trail(string $slug): array
    {
        $trail = [];
        $items = $this->items;

        if (($tab = $this->tab($slug)) !== null) {
            $trail[] = ['label' => $tab->label, 'slug' => $tab->first()];
            $items = $tab->items;
        }

        while (($group = self::groupOf($items, $slug)) !== null && $group->index?->slug !== $slug) {
            $trail[] = ['label' => $group->label, 'slug' => $group->index?->slug];
            $items = $group->items;
        }

        return $trail;
    }

    /**
     * @param  list<NavigationItem|NavigationGroup>|list<NavigationTab>  $items
     */
    private static function groupOf(array $items, string $slug): ?NavigationGroup
    {
        foreach ($items as $item) {
            if ($item instanceof NavigationGroup && $item->contains($slug)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param  list<NavigationItem|NavigationGroup|NavigationTab>  $items
     * @return list<string>
     */
    public static function slugsOf(array $items): array
    {
        $slugs = [];

        foreach ($items as $item) {
            if ($item instanceof NavigationTab) {
                array_push($slugs, ...self::slugsOf($item->items));
            } elseif ($item instanceof NavigationGroup) {
                if ($item->index?->slug !== null) {
                    $slugs[] = $item->index->slug;
                }

                array_push($slugs, ...self::slugsOf($item->items));
            } elseif ($item->slug !== null) {
                $slugs[] = $item->slug;
            }
        }

        return $slugs;
    }
}
