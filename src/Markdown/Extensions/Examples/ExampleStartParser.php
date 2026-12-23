<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Examples;

use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;
use Onelegdev\Rubric\Content\InvalidContent;

/**
 * Starts an example on a line holding only `<x-rubric::example … />`, a
 * playground on one holding only `<x-rubric::playground … />`, and a
 * snippet on a line such as `<<< examples/counter.blade.php#usage {2}`.
 */
final class ExampleStartParser implements BlockStartParserInterface
{
    public const array ATTRIBUTES = [
        'example' => ['file', 'region'],
        'playground' => ['file'],
    ];

    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented() || ! in_array($cursor->getNextNonSpaceCharacter(), ['<'], true)) {
            return BlockStart::none();
        }

        $line = $cursor->getRemainder();

        if (preg_match('/^\s*<x-rubric::(example|playground)(\s[^>]*?)?\s*\/?>\s*$/', $line, $match) === 1) {
            $tag = $match[1];
            $attributes = self::attributes($tag, $match[2] ?? '');
            $file = $attributes['file'] ?? throw new InvalidContent("<x-rubric::{$tag}> needs a [file] attribute naming a file in the examples folder.");

            $cursor->advanceToEnd();

            return BlockStart::of(new LineParser($tag === 'playground'
                ? new PlaygroundBlock($file)
                : new ExampleBlock($file, $attributes['region'] ?? null),
            ))->at($cursor);
        }

        if (preg_match('/^\s*<<<\s+([^\s#{]+)(?:#([\w-]+))?\s*(\{[\d,\s-]+\})?\s*$/', $line, $match) === 1) {
            $cursor->advanceToEnd();

            return BlockStart::of(new LineParser(new SnippetBlock(
                path: $match[1],
                region: ($match[2] ?? '') !== '' ? $match[2] : null,
                highlights: $match[3] ?? null,
            )))->at($cursor);
        }

        return BlockStart::none();
    }

    /**
     * @return array<string, string>
     */
    private static function attributes(string $tag, string $source): array
    {
        $known = self::ATTRIBUTES[$tag] ?? [];

        preg_match_all('/([\w:-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $source, $matches, PREG_SET_ORDER);

        $attributes = [];

        foreach ($matches as $match) {
            if (! in_array($match[1], $known, true)) {
                throw new InvalidContent("Unknown attribute [{$match[1]}] on <x-rubric::{$tag}>. Known attributes: ".implode(', ', $known).'.');
            }

            $attributes[$match[1]] = ($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? '');
        }

        return $attributes;
    }
}
