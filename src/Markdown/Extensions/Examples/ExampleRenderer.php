<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Examples;

use Illuminate\Contracts\View\Factory;
use InvalidArgumentException;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Onelegdev\Rubric\Examples\ExampleMode;
use Onelegdev\Rubric\Examples\ExampleRepository;
use Onelegdev\Rubric\Examples\Region;
use Onelegdev\Rubric\Markdown\Highlighter;
use Onelegdev\Rubric\Markdown\RenderContext;

/**
 * Renders an example beside its source, a snippet as highlighted code, and
 * a playground as a live Livewire component or, where the version's code
 * isn't installed, as its props and default usage.
 */
final readonly class ExampleRenderer implements NodeRendererInterface
{
    public function __construct(
        private RenderContext $context,
        private Highlighter $highlighter,
        private Factory $views,
    ) {}

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        $examples = $this->context->examples();

        if ($node instanceof SnippetBlock) {
            $code = Region::extract($examples->file($node->path), $node->region, $node->path);

            return $this->highlighter->frame($code, Highlighter::language($node->path), basename($node->path), $node->highlights)->toHtml();
        }

        if ($node instanceof PlaygroundBlock) {
            return $this->playground($examples, $node->file);
        }

        if (! $node instanceof ExampleBlock) {
            throw new InvalidArgumentException('Expected an example, playground or snippet node.');
        }

        $example = $examples->find($node->file);
        [$preview, $static] = $this->context->preview($example->name, fn (): string => $examples->fragment($example));

        return $this->highlighter->example(
            $preview,
            $static,
            $this->highlighter->frame($example->source($node->region), 'blade', basename($example->file)),
        );
    }

    private function playground(ExampleRepository $examples, string $file): string
    {
        $playground = $examples->playground($file);

        if ($this->context->mode() === ExampleMode::Live && $examples->project !== null) {
            $version = $examples->version === null ? '' : ' version="'.e($examples->version).'"';

            return $this->context->blade('<livewire:rubric-playground project="'.e($examples->project).'"'.$version.' file="'.e($playground->name).'" />');
        }

        return $this->views->make('rubric::markdown.playground', [
            'playground' => $playground,
            'code' => $this->highlighter->frame($playground->usage($playground->defaults()), 'blade'),
        ])->render();
    }
}
