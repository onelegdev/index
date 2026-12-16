<?php

declare(strict_types=1);

namespace Onelegdev\Index\Livewire;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Onelegdev\Index\Index;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Search\SearchResult;

/**
 * The search dialog of one version. Queries run on the server through the
 * configured driver, and every query asks the `viewIndex` gate again.
 */
final class Search extends Component
{
    public const int LIMIT = 10;

    #[Locked]
    public string $project = '';

    #[Locked]
    public ?string $version = null;

    public string $query = '';

    public function mount(string $project, ?string $version = null): void
    {
        $this->project = $project;
        $this->version = $version;
    }

    public function render(Index $index, KitResolver $kits, Factory $views): View
    {
        $project = $index->project($this->project);
        $results = $this->results($index);

        $html = $kits->using($project->kit, fn (): string => $views->make('index::markdown.search', [
            'project' => $project,
            'query' => $this->query,
            'results' => $results,
        ])->render());

        return view('index::livewire.search', ['html' => new HtmlString($html)]);
    }

    /**
     * @return list<SearchResult>
     */
    private function results(Index $index): array
    {
        $query = trim($this->query);

        if (mb_strlen($query) < 2) {
            return [];
        }

        $project = $index->project($this->project);
        $version = $this->version === null ? null : $index->versions($project)->find($this->version);

        if ($this->version !== null && $version === null) {
            return [];
        }

        abort_unless($index->allows($project, $version), 403);

        return $index->search($project, $version, mb_substr($query, 0, 100), self::LIMIT);
    }
}
