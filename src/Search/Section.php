<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Search;

use Illuminate\Support\Str;

/**
 * One searchable part of a page: its introduction, or the text below one
 * of its level-two or level-three headings. Its words are normalized when
 * the index is built, so a search only compares strings.
 */
final readonly class Section
{
    /**
     * @param  string  $slug  The page's slug
     * @param  string  $title  The page's title
     * @param  string|null  $heading  The heading's text; null for the text above the first heading
     * @param  string|null  $anchor  The heading's id
     * @param  string  $text  The section's prose as plain text
     * @param  string  $titleWords  The title's words, as words() returns them
     * @param  string  $headingWords  The heading's words, as words() returns them
     * @param  string  $textWords  The text's words, as words() returns them
     */
    public function __construct(
        public string $slug,
        public string $title,
        public ?string $heading,
        public ?string $anchor,
        public string $text,
        public string $titleWords,
        public string $headingWords,
        public string $textWords,
    ) {}

    public static function make(string $slug, string $title, ?string $heading, ?string $anchor, string $text): self
    {
        return new self($slug, $title, $heading, $anchor, $text, self::words($title), self::words($heading ?? ''), self::words($text));
    }

    /**
     * Lowercase ASCII words, each preceded and followed by a space, so a
     * word starts wherever ' '.$term is found.
     */
    public static function words(string $text): string
    {
        $words = trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($text))));

        return $words === '' ? ' ' : ' '.$words.' ';
    }
}
