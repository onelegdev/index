<?php

declare(strict_types=1);

namespace Onelegdev\Index\Search;

use Illuminate\Contracts\Cache\Factory as Cache;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;
use Onelegdev\Index\Cache\Chunked;
use Onelegdev\Index\Index;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Versions\Version;

/**
 * Builds the search index of one version: every page split at its
 * headings. Indexes are kept in Laravel's cache store with a fingerprint
 * of the docs folder, so an edited page is indexed again on the next
 * search. `index:cache` builds them ahead of time.
 */
final readonly class Indexer
{
    public function __construct(
        private Index $index,
        private Renderer $renderer,
        private Cache $cache,
        private Config $config,
    ) {}

    /**
     * @return list<Section>
     */
    public function sections(Project $project, ?Version $version): array
    {
        $fingerprint = $this->index->fingerprint($project, $version);
        $cached = Chunked::get($this->store(), self::key($project, $version));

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
        $fingerprint ??= $this->index->fingerprint($project, $version);
        $sections = [];

        foreach ($this->index->manifest($project, $version)->pages as $page) {
            $intro = $page->frontMatter->description;

            foreach ($this->renderer->sections($page->body()) as [$heading, $anchor, $text]) {
                if ($heading === null && $intro !== null) {
                    $text = trim($intro.' '.$text);
                }

                $sections[] = Section::make($page->slug, $page->title, $heading, $anchor, $text);
            }
        }

        // Plain arrays, because the cache store may refuse to unserialize objects.
        Chunked::put($this->store(), self::key($project, $version), [
            'fingerprint' => $fingerprint,
            'sections' => array_map(fn (Section $section): array => (array) $section, $sections),
        ]);

        return $sections;
    }

    public function forget(Project $project, ?Version $version): void
    {
        Chunked::forget($this->store(), self::key($project, $version));
    }

    public static function key(Project $project, ?Version $version): string
    {
        return 'index:search:'.$project->handle.($version === null ? '' : ':'.$version->label);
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

    private function store(): Repository
    {
        $store = $this->config->get('index.cache.store');

        return $this->cache->store(is_string($store) && $store !== '' ? $store : null);
    }
}
