<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Search;

use Onelegdev\Rubric\Cache\Chunked;
use Onelegdev\Rubric\Markdown\Renderer;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Versions\Version;

/**
 * Builds the search index of one version: every page split at its
 * headings. Indexes are kept in Laravel's cache store with a fingerprint
 * of the docs folder, so an edited page is indexed again on the next
 * search. `rubric:cache` builds them ahead of time.
 */
final readonly class Indexer
{
    public function __construct(
        private Rubric $rubric,
        private Renderer $renderer,
    ) {}

    /**
     * @return list<Section>
     */
    public function sections(Project $project, ?Version $version): array
    {
        $fingerprint = $this->rubric->fingerprint($project, $version);
        $cached = Chunked::get($this->rubric->store(), Rubric::searchKey($project, $version));

        if (! is_array($cached) || ($cached['fingerprint'] ?? null) !== $fingerprint || ! is_array($cached['sections'] ?? null)) {
            return $this->build($project, $version, $fingerprint);
        }

        $sections = [];

        foreach ($cached['sections'] as $section) {
            $section = is_array($section) ? self::hydrate($section) : null;

            // An index cached before its words were stored is built again.
            if ($section === null) {
                return $this->build($project, $version, $fingerprint);
            }

            $sections[] = $section;
        }

        return $sections;
    }

    /**
     * Builds and stores the index of one version.
     *
     * @return list<Section>
     */
    public function build(Project $project, ?Version $version, ?string $fingerprint = null): array
    {
        $fingerprint ??= $this->rubric->fingerprint($project, $version);
        $sections = [];

        foreach ($this->rubric->manifest($project, $version)->pages as $page) {
            $intro = $page->frontMatter->description;

            foreach ($this->renderer->sections($page->body()) as [$heading, $anchor, $text]) {
                if ($heading === null && $intro !== null) {
                    $text = trim($intro.' '.$text);
                }

                $sections[] = Section::make($page->slug, $page->title, $heading, $anchor, $text);
            }
        }

        // Plain arrays, because the cache store may refuse to unserialize objects.
        Chunked::put($this->rubric->store(), Rubric::searchKey($project, $version), [
            'fingerprint' => $fingerprint,
            'sections' => array_map(fn (Section $section): array => (array) $section, $sections),
        ]);

        return $sections;
    }

    /**
     * @param  array<mixed>  $section
     */
    private static function hydrate(array $section): ?Section
    {
        foreach (['slug', 'title', 'text', 'titleWords', 'headingWords', 'textWords'] as $key) {
            if (! is_string($section[$key] ?? null)) {
                return null;
            }
        }

        $heading = $section['heading'] ?? null;
        $anchor = $section['anchor'] ?? null;

        if (($heading !== null && ! is_string($heading)) || ($anchor !== null && ! is_string($anchor))) {
            return null;
        }

        return new Section(
            slug: $section['slug'],
            title: $section['title'],
            heading: $heading,
            anchor: $anchor,
            text: $section['text'],
            titleWords: $section['titleWords'],
            headingWords: $section['headingWords'],
            textWords: $section['textWords'],
        );
    }
}
