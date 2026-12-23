<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Livewire;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Onelegdev\Rubric\Examples\ExampleMode;
use Onelegdev\Rubric\Examples\ExampleResolver;
use Onelegdev\Rubric\Examples\Playground as Declaration;
use Onelegdev\Rubric\Kits\KitResolver;
use Onelegdev\Rubric\Markdown\Highlighter;
use Onelegdev\Rubric\Rubric;

/**
 * A props playground: the component declared in `examples/{file}.yaml`,
 * rendered with the values a reader picks. Which component and file are
 * locked; every value is checked against the declaration before use, and
 * every render asks the `viewRubric` gate again, as search does.
 */
final class Playground extends Component
{
    #[Locked]
    public string $project = '';

    #[Locked]
    public ?string $version = null;

    #[Locked]
    public string $file = '';

    /** @var array<array-key, mixed> */
    public array $values = [];

    public function mount(Rubric $rubric, ExampleResolver $examples, string $project, string $file, ?string $version = null): void
    {
        $this->project = $project;
        $this->version = $version;
        $this->file = $file;
        $this->values = $this->declaration($rubric, $examples)->defaults();
    }

    public function render(Rubric $rubric, ExampleResolver $examples, KitResolver $kits, Factory $views, Highlighter $highlighter): View
    {
        $playground = $this->declaration($rubric, $examples);
        $values = $this->values = $playground->accept($this->values);

        $html = $kits->using($rubric->project($this->project)->kit, fn (): string => $views->make('rubric::markdown.playground', [
            'playground' => $playground,
            'values' => $values,
            'preview' => new HtmlString(Blade::render($playground->blade(), ['values' => $values])),
            'code' => $highlighter->frame($playground->usage($values), 'blade'),
        ])->render());

        return view('rubric::livewire.playground', ['html' => new HtmlString($html)]);
    }

    private function declaration(Rubric $rubric, ExampleResolver $resolver): Declaration
    {
        $project = $rubric->project($this->project);
        $version = $this->version === null ? null : $rubric->versions($project)->find($this->version);

        abort_unless($rubric->allows($project, $version), 403);

        $examples = $resolver->resolve($this->project, $this->version);

        if ($examples->mode !== ExampleMode::Live) {
            throw new InvalidArgumentException("Playgrounds of [{$this->project}] {$this->version} don't run live on this server.");
        }

        return $examples->playground($this->file);
    }
}
