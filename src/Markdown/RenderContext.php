<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown;

use Closure;
use Illuminate\Support\HtmlString;
use Onelegdev\Rubric\Content\InvalidContent;
use Onelegdev\Rubric\Examples\ExampleMode;
use Onelegdev\Rubric\Examples\ExampleRepository;

/**
 * What one render knows beyond the Markdown: whether the source is trusted,
 * the version's examples, and the Blade fragments collected so far.
 *
 * A fragment is Blade that stays live. It is replaced in the HTML by a
 * placeholder carrying a nonce that changes on every render, so text in
 * the docs can never pose as one.
 *
 * The renderer is a singleton, and a view rendered while the Markdown
 * becomes HTML (an app's kit override or view composer) may render
 * Markdown itself. Each render therefore begins with its own state and
 * ends by putting back the state it found.
 */
final class RenderContext
{
    private string $nonce = '';

    /** @var list<string> */
    private array $fragments = [];

    private bool $trusted = true;

    private ?ExampleRepository $examples = null;

    /**
     * Starts a render, and returns the state of the render it interrupts.
     *
     * @return array{string, list<string>, bool, ExampleRepository|null}
     */
    public function begin(bool $trusted, ?ExampleRepository $examples): array
    {
        $previous = [$this->nonce, $this->fragments, $this->trusted, $this->examples];

        $this->nonce = bin2hex(random_bytes(8));
        $this->fragments = [];
        $this->trusted = $trusted;
        $this->examples = $examples;

        return $previous;
    }

    /**
     * Ends a render by putting back the state that begin() returned.
     *
     * @param  array{string, list<string>, bool, ExampleRepository|null}  $previous
     */
    public function end(array $previous): void
    {
        [$this->nonce, $this->fragments, $this->trusted, $this->examples] = $previous;
    }

    /**
     * Keeps a piece of Blade live and returns its placeholder.
     */
    public function blade(string $blade): string
    {
        $this->fragments[] = $blade;

        return '<!--rubric-blade:'.$this->nonce.':'.(count($this->fragments) - 1).'-->';
    }

    public function nonce(): string
    {
        return $this->nonce;
    }

    /**
     * @return list<string>
     */
    public function fragments(): array
    {
        return $this->fragments;
    }

    /**
     * Without a docs folder, trusted Markdown runs `+live` blocks live.
     */
    public function mode(): ExampleMode
    {
        return match (true) {
            ! $this->trusted => ExampleMode::Source,
            $this->examples === null => ExampleMode::Live,
            default => $this->examples->mode,
        };
    }

    /**
     * @throws InvalidContent when the Markdown is rendered without a docs folder
     */
    public function examples(): ExampleRepository
    {
        return $this->examples ?? throw new InvalidContent('Examples and snippets need a docs folder to be read from.');
    }

    /**
     * The preview of an example: a live fragment, a stored snapshot, or
     * nothing when only the source can be shown.
     *
     * @param  Closure(): string  $blade  The Blade that renders the example live
     * @return array{HtmlString|null, bool} The preview, and whether it is a snapshot
     */
    public function preview(string $key, Closure $blade): array
    {
        $mode = $this->mode();

        if ($mode === ExampleMode::Live) {
            return [new HtmlString($this->blade($blade())), false];
        }

        $snapshot = $mode === ExampleMode::Snapshot ? $this->examples?->snapshot($key) : null;

        return $snapshot === null ? [null, false] : [new HtmlString($snapshot), true];
    }
}
