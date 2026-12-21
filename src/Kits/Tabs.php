<?php

declare(strict_types=1);

namespace Onelegdev\Index\Kits;

/**
 * Collects the panels of `<x-index::tabs>` and `<x-index::code-group>` while
 * they render.
 *
 * Blade renders a component's slot before the component itself, so each
 * `<x-index::tab>` registers here before the tabs around it render. Nested
 * tabs take their own panels first, so the panels waiting when tabs render
 * are always that group's.
 */
final class Tabs
{
    /** @var list<array{id: string, label: string}> */
    private array $pending = [];

    private int $count = 0;

    /**
     * Registers a panel and returns its id and its position in its group.
     *
     * @return array{id: string, label: string, index: int}
     */
    public function add(string $label): array
    {
        $panel = ['id' => 'index-tab-'.++$this->count, 'label' => $label];

        $this->pending[] = $panel;

        return [...$panel, 'index' => count($this->pending) - 1];
    }

    /**
     * The panels registered since the last group took its own.
     *
     * @return list<array{id: string, label: string}>
     */
    public function take(): array
    {
        [$panels, $this->pending] = [$this->pending, []];

        return $panels;
    }
}
