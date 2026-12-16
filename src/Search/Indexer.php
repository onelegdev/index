<?php

declare(strict_types=1);

namespace Onelegdev\Index\Search;

use Illuminate\Contracts\Cache\Factory as Cache;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;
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
        $fingerprint = $this->index->source($project, $version)->fingerprint();
        $cached = $this->store()->get(self::key($project, $version));

        if (! is_array($cached) || ($cached['fingerprint'] ?? null) !== $fingerprint || ! is_array($cached['sections'] ?? null)) {
            return $this->build($project, $version, $fingerprint);
        }

        $sections = [];

        foreach ($cached['sections'] as $section) {
            if (! is_array($section)) {
                return $this->build($project, $version, $fingerprint);
            }

            $sections[] = new Section(
                slug: (string) $section['slug'],
                title: (string) $section['title'],
                heading: isset($section['heading']) ? (string) $section['heading'] : null,
                anchor: isset($section['anchor']) ? (string) $section['anchor'] : null,
                text: (string) $section['text'],
            );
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
        $fingerprint ??= $this->index->source($project, $version)->fingerprint();
        $sections = [];

        foreach ($this->index->manifest($project, $version)->pages as $page) {
            $intro = $page->frontMatter->description;

            foreach ($this->renderer->sections($page->body) as [$heading, $anchor, $text]) {
                if ($heading === null && $intro !== null) {
                    $text = trim($intro.' '.$text);
                }

                $sections[] = new Section($page->slug, $page->title, $heading, $anchor, $text);
            }
        }

        // Plain arrays, because the cache store may refuse to unserialize objects.
        $this->store()->forever(self::key($project, $version), [
            'fingerprint' => $fingerprint,
            'sections' => array_map(fn (Section $section): array => (array) $section, $sections),
        ]);

        return $sections;
    }

    public function forget(Project $project, ?Version $version): void
    {
        $this->store()->forget(self::key($project, $version));
    }

    public static function key(Project $project, ?Version $version): string
    {
        return 'index:search:'.$project->handle.($version === null ? '' : ':'.$version->label);
    }

    private function store(): Repository
    {
        $store = $this->config->get('index.cache.store');

        return $this->cache->store(is_string($store) && $store !== '' ? $store : null);
    }
}
