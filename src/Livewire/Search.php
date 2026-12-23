<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Livewire;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Onelegdev\Rubric\Http\RateLimits;
use Onelegdev\Rubric\Kits\KitResolver;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Search\SearchDriver;
use Onelegdev\Rubric\Search\SearchResult;

/**
 * The search dialog of one version. Queries run on the server through the
 * configured driver, and every query asks the `viewRubric` gate again.
 * Queries count against the `rubric-search` rate limiter, because Livewire's
 * update endpoint runs none of the project's route middleware.
 */
final class Search extends Component
{
    public const int LIMIT = 10;

    #[Locked]
    public string $project = '';

    #[Locked]
    public ?string $version = null;

    public string $query = '';

    /** Seconds until a reader who searched too often may search again. */
    private ?int $retryAfter = null;

    public function mount(string $project, ?string $version = null): void
    {
        $this->project = $project;
        $this->version = $version;
    }

    public function render(Rubric $rubric, SearchDriver $driver, KitResolver $kits, Factory $views, RateLimits $limits, Request $request): View
    {
        $project = $rubric->project($this->project);
        $results = $this->results($rubric, $driver, $limits, $request);

        $html = $kits->using($project->kit, fn (): string => $views->make('rubric::markdown.search', [
            'project' => $project,
            'query' => $this->query,
            'results' => $results,
            'retryAfter' => $this->retryAfter,
        ])->render());

        return view('rubric::livewire.search', ['html' => new HtmlString($html)]);
    }

    /**
     * @return list<SearchResult>
     */
    private function results(Rubric $rubric, SearchDriver $driver, RateLimits $limits, Request $request): array
    {
        $query = trim($this->query);

        if (mb_strlen($query) < 2) {
            return [];
        }

        $project = $rubric->project($this->project);
        $version = $this->version === null ? null : $rubric->versions($project)->find($this->version);

        if ($this->version !== null && $version === null) {
            return [];
        }

        abort_unless($rubric->allows($project, $version), 403);

        if (($this->retryAfter = $limits->availableIn(RateLimits::SEARCH, $request)) !== null) {
            return [];
        }

        $limits->hit(RateLimits::SEARCH, $request);

        return $driver->search($project, $rubric->version($project, $version), mb_substr($query, 0, 100), self::LIMIT);
    }
}
