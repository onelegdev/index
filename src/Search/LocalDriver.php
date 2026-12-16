<?php

declare(strict_types=1);

namespace Onelegdev\Index\Search;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Onelegdev\Index\Index;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Versions\Version;

/**
 * Searches the cached index of a version on the server, with no service
 * to run. Every word of the query must start a word in the section, its
 * heading or its page title; matches in titles and headings rank first.
 */
final readonly class LocalDriver implements SearchDriver
{
    private const int EXCERPT = 160;

    public function __construct(
        private Indexer $indexer,
        private Index $index,
    ) {}

    public function search(Project $project, ?Version $version, string $query, int $limit = 10): array
    {
        $terms = self::terms($query);

        if ($terms === []) {
            return [];
        }

        $phrase = implode(' ', $terms);
        $results = [];

        foreach ($this->indexer->sections($project, $version) as $position => $section) {
            $score = $this->score($section, $terms, $phrase);

            if ($score > 0) {
                $results[] = [$score, $position, $section];
            }
        }

        usort($results, fn (array $a, array $b): int => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        return array_map(fn (array $result): SearchResult => new SearchResult(
            url: $this->index->url($project->handle, $result[2]->slug, $version).($result[2]->anchor === null ? '' : '#'.$result[2]->anchor),
            title: $result[2]->title,
            heading: $result[2]->heading,
            excerpt: self::excerpt($result[2]->text, $terms),
            score: $result[0],
        ), array_slice($results, 0, $limit));
    }

    /**
     * The words of a query, lowercased and transliterated to ASCII.
     *
     * @return list<string>
     */
    public static function terms(string $query): array
    {
        return array_values(array_unique(array_filter(explode(' ', self::normalize($query)), fn (string $term): bool => $term !== '')));
    }

    /**
     * Every term must start a word of the section. The page title belongs
     * to every section, but a section below a heading also needs a term of
     * its own, so a page's title doesn't list all of its sections.
     *
     * @param  list<string>  $terms
     */
    private function score(Section $section, array $terms, string $phrase): float
    {
        $intro = $section->heading === null;
        $title = ' '.self::normalize($section->title).' ';
        $heading = ' '.self::normalize($section->heading ?? '').' ';
        $text = ' '.self::normalize($section->text).' ';
        $score = 0.0;
        $own = false;

        foreach ($terms as $term) {
            $inTitle = str_contains($title, ' '.$term);
            $inHeading = str_contains($heading, ' '.$term);
            $inText = min(substr_count($text, ' '.$term), 5);

            if (! $inTitle && ! $inHeading && $inText === 0) {
                return 0.0;
            }

            $own = $own || $inHeading || $inText > 0;
            $score += ($inTitle ? ($intro ? 12 : 2) : 0) + ($inHeading ? 8 : 0) + $inText * 0.5;
        }

        if (! $intro && ! $own) {
            return 0.0;
        }

        // A whole-word match of the full query ranks higher.
        if (str_contains($heading, ' '.$phrase.' ')) {
            $score += 3;
        }

        if ($intro && str_contains($title, ' '.$phrase.' ')) {
            $score += 3;
        }

        return $score;
    }

    /**
     * @param  list<string>  $terms
     */
    private static function excerpt(string $text, array $terms): HtmlString
    {
        $start = null;

        foreach ($terms as $term) {
            $found = mb_stripos($text, $term);

            if ($found !== false && ($start === null || $found < $start)) {
                $start = $found;
            }
        }

        $start = max(0, ($start ?? 0) - 40);

        // Start and end on word boundaries.
        if ($start > 0) {
            $space = mb_strpos($text, ' ', $start);
            $start = $space === false ? $start : $space + 1;
        }

        $excerpt = mb_substr($text, $start, self::EXCERPT);

        if ($start + self::EXCERPT < mb_strlen($text)) {
            $excerpt = Str::beforeLast($excerpt, ' ').'…';
        }

        $html = e(($start > 0 ? '…' : '').$excerpt);
        $pattern = implode('|', array_map(fn (string $term): string => preg_quote(e($term), '/'), $terms));

        return new HtmlString((string) preg_replace('/(?<![\p{L}\p{N}])('.$pattern.')/iu', '<mark>$1</mark>', $html));
    }

    /**
     * Lowercase ASCII words separated by single spaces.
     */
    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($text))));
    }
}
