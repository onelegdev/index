<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Components;

/**
 * Matches the Blade component tags that stay live in trusted docs:
 * `<x-…>`, `</x-…>`, `<livewire:… />` and `</livewire:…>`.
 */
final class ComponentTag
{
    /**
     * A whole tag, attributes included. Quoted values may contain `>`.
     */
    public const string PATTERN = '<\/?(?:x-[\w\-.:]+|livewire:[\w\-.:]+)(?:\s+[^\s"\'>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*\s*\/?>';

    /**
     * A line that opens with a component tag.
     */
    public const string LINE_START = '/^ {0,3}<\/?(?:x-[\w\-.:]|livewire:[\w\-.:])/';

    /**
     * Splits raw HTML into alternating runs of HTML and component tags.
     *
     * @return list<string> HTML at even indexes, tags at odd ones
     */
    public static function split(string $html): array
    {
        return preg_split('/('.self::PATTERN.')/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
    }
}
