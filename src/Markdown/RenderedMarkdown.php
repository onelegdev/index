<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown;

/**
 * The HTML of a page, with the headings its table of contents lists.
 */
final readonly class RenderedMarkdown
{
    /**
     * @param  list<Heading>  $headings  Level two and three headings, in order
     * @param  bool  $hasTitle  Whether the Markdown has its own level-one heading
     * @param  bool  $live  Whether Blade ran while rendering, so the HTML may differ between requests
     */
    public function __construct(
        public string $html,
        public array $headings,
        public bool $hasTitle,
        public bool $live = false,
    ) {}

    /**
     * @return array{html: string, headings: list<array{int, string, string}>, has_title: bool}
     */
    public function toArray(): array
    {
        return [
            'html' => $this->html,
            'headings' => array_map(fn (Heading $heading): array => [$heading->level, $heading->id, $heading->text], $this->headings),
            'has_title' => $this->hasTitle,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data  As toArray() returns it
     */
    public static function fromArray(array $data): ?self
    {
        if (! is_string($data['html'] ?? null) || ! is_array($data['headings'] ?? null)) {
            return null;
        }

        $headings = [];

        foreach ($data['headings'] as $heading) {
            if (! is_array($heading) || ! is_int($heading[0] ?? null) || ! is_string($heading[1] ?? null) || ! is_string($heading[2] ?? null)) {
                return null;
            }

            $headings[] = new Heading($heading[0], $heading[1], $heading[2]);
        }

        return is_bool($data['has_title'] ?? null) ? new self($data['html'], $headings, $data['has_title']) : null;
    }
}
