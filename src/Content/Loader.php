<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

use Illuminate\Support\Str;
use League\CommonMark\Extension\FrontMatter\Data\SymfonyYamlFrontMatterParser;
use League\CommonMark\Extension\FrontMatter\Exception\InvalidFrontMatterException;
use League\CommonMark\Extension\FrontMatter\FrontMatterParser;
use Onelegdev\Index\Sources\Source;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads a docs folder into a manifest: one page per Markdown file, and a
 * sidebar generated from the folders.
 *
 * Numeric prefixes such as `01-` set the order and are dropped from URLs.
 * Paths with a segment that starts with `_` or `.` are never routed.
 */
final class Loader
{
    public const array CONFIG_KEYS = ['groups', 'pinned', 'redirects', 'versions'];

    public function load(Source $source): Manifest
    {
        $config = $this->config($source);

        /** @var array{files: array<string, Page>, folders: array<string, mixed>} $tree */
        $tree = ['files' => [], 'folders' => []];
        $pages = [];

        foreach ($source->files() as $file) {
            if (! str_ends_with($file, '.md') || $this->isHidden($file)) {
                continue;
            }

            $page = $this->page($source, $file);
            $pages[$page->slug] = $page;

            $segments = explode('/', $file);
            $name = array_pop($segments);
            $node = &$tree;

            foreach ($segments as $segment) {
                $node['folders'][$segment] ??= ['files' => [], 'folders' => []];
                $node = &$node['folders'][$segment];
            }

            $node['files'][$name] = $page;
            unset($node);
        }

        $pinned = array_map(
            fn (array $link): NavigationItem => new NavigationItem(title: $link['title'], url: $link['url']),
            $config['pinned'],
        );

        $redirects = $config['redirects'];

        foreach ($pages as $page) {
            foreach ($page->frontMatter->redirectFrom as $from) {
                $redirects[trim($from, '/')] ??= $page->slug;
            }
        }

        return new Manifest(
            $pages,
            new Navigation($pinned, $this->items($tree, '', $config['groups'])),
            array_diff_key($redirects, $pages),
        );
    }

    /**
     * Turns a file path into its URL path: prefixes and the `.md` extension
     * are dropped, and `index` stands for its folder.
     */
    public static function slug(string $file): string
    {
        $segments = array_map(
            fn (string $segment): string => self::strip($segment),
            explode('/', Str::beforeLast($file, '.md')),
        );

        if (end($segments) === 'index') {
            array_pop($segments);
        }

        return implode('/', $segments);
    }

    private function isHidden(string $file): bool
    {
        foreach (explode('/', $file) as $segment) {
            if (str_starts_with($segment, '_') || str_starts_with($segment, '.')) {
                return true;
            }
        }

        return false;
    }

    private function page(Source $source, string $file): Page
    {
        try {
            $parsed = (new FrontMatterParser(new SymfonyYamlFrontMatterParser))->parse($source->get($file));
        } catch (InvalidFrontMatterException $e) {
            throw InvalidContent::unreadable($file, $e->getMessage());
        }

        $data = $parsed->getFrontMatter() ?? [];

        if (! is_array($data)) {
            throw InvalidContent::unreadable($file, 'frontmatter must be a map of keys and values.');
        }

        $frontMatter = FrontMatter::fromArray($data, $file);
        $body = $parsed->getContent();

        return new Page(
            file: $file,
            slug: self::slug($file),
            title: $frontMatter->title ?? $this->heading($body) ?? $this->humanize(self::strip(basename($file, '.md'))),
            frontMatter: $frontMatter,
            body: $body,
        );
    }

    /**
     * The text of the first level-one heading outside a code fence.
     */
    private function heading(string $markdown): ?string
    {
        $fence = null;

        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            if (preg_match('/^\s{0,3}(`{3,}|~{3,})/', $line, $match) === 1) {
                $fence = match (true) {
                    $fence === null => $match[1][0],
                    $fence === $match[1][0] => null,
                    default => $fence,
                };

                continue;
            }

            if ($fence === null && preg_match('/^\s{0,3}#\s+(.+?)\s*#*\s*$/', $line, $match) === 1) {
                return trim(str_replace(['`', '*', '_'], '', $match[1]));
            }
        }

        return null;
    }

    /**
     * @param  array{files: array<string, Page>, folders: array<string, mixed>}  $node
     * @param  array<string, string>  $groups
     * @return list<NavigationItem|NavigationGroup>
     */
    private function items(array $node, string $path, array $groups): array
    {
        // Keys are file and folder names; `+` keeps numeric names such as `2024` intact.
        $entries = array_map(fn (Page $page): array => ['file', $page], $node['files'])
            + array_map(fn (mixed $folder): array => ['folder', $folder], $node['folders']);

        uksort($entries, fn (int|string $a, int|string $b): int => $this->sortKey((string) $a) <=> $this->sortKey((string) $b));

        $items = [];

        foreach ($entries as $name => [$type, $entry]) {
            if ($type === 'file') {
                /** @var Page $entry */
                $items[] = new NavigationItem(title: $entry->title, slug: $entry->slug, badge: $entry->frontMatter->badge);

                continue;
            }

            /** @var array{files: array<string, Page>, folders: array<string, mixed>} $entry */
            $folder = ltrim($path.'/'.$name, '/');
            $label = $groups[$folder] ?? $groups[self::slug($folder)] ?? $this->humanize(self::strip((string) $name));

            $items[] = new NavigationGroup($label, $this->items($entry, $folder, $groups));
        }

        return $items;
    }

    /**
     * Index pages first, then prefixed entries by number, then the rest by name.
     *
     * @return array{int, int, int, string}
     */
    private function sortKey(string $name): array
    {
        $prefixed = preg_match('/^(\d+)-/', $name, $match) === 1;
        $stripped = strtolower(Str::beforeLast(self::strip($name), '.md'));

        return [
            $stripped === 'index' ? 0 : 1,
            $prefixed ? 0 : 1,
            $prefixed ? (int) $match[1] : 0,
            $stripped,
        ];
    }

    private static function strip(string $segment): string
    {
        return (string) preg_replace('/^\d+-/', '', $segment);
    }

    private function humanize(string $name): string
    {
        return Str::ucfirst(str_replace(['-', '_'], ' ', $name));
    }

    /**
     * The `versions` declaration in the docs.yaml at the root of a source,
     * for docs that keep their versions as folders.
     */
    public function versions(Source $source): mixed
    {
        return $this->yaml($source)['versions'] ?? null;
    }

    /**
     * Reads the optional docs.yaml at the docs root.
     *
     * @return array{groups: array<string, string>, pinned: list<array{title: string, url: string}>, redirects: array<string, string>}
     */
    private function config(Source $source): array
    {
        $data = $this->yaml($source);
        $config = ['groups' => [], 'pinned' => [], 'redirects' => []];

        $groups = $data['groups'] ?? [];

        if (! is_array($groups) || array_filter($groups, is_string(...)) !== $groups) {
            throw InvalidContent::invalidValue('docs.yaml', 'groups', 'a map of folder names to labels');
        }

        foreach ($groups as $folder => $label) {
            $config['groups'][trim((string) $folder, '/')] = $label;
        }

        $pinned = $data['pinned'] ?? [];

        if (! is_array($pinned) || ! array_is_list($pinned)) {
            throw InvalidContent::invalidValue('docs.yaml', 'pinned', 'a list of links with a title and a url');
        }

        foreach ($pinned as $link) {
            if (! is_array($link) || ! is_string($link['title'] ?? null) || ! is_string($link['url'] ?? null)) {
                throw InvalidContent::invalidValue('docs.yaml', 'pinned', 'a list of links with a title and a url');
            }

            $config['pinned'][] = ['title' => $link['title'], 'url' => $link['url']];
        }

        $redirects = $data['redirects'] ?? [];

        if (! is_array($redirects) || array_filter($redirects, is_string(...)) !== $redirects) {
            throw InvalidContent::invalidValue('docs.yaml', 'redirects', 'a map of old paths to new paths or URLs');
        }

        foreach ($redirects as $from => $to) {
            $config['redirects'][trim((string) $from, '/')] = self::isUrl($to) ? $to : trim($to, '/');
        }

        return $config;
    }

    /**
     * Whether a redirect target leaves the version: an absolute path or URL.
     */
    public static function isUrl(string $target): bool
    {
        return str_starts_with($target, '/') || preg_match('#^[a-z][a-z0-9+.-]*://#i', $target) === 1;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function yaml(Source $source): array
    {
        if (! $source->exists('docs.yaml')) {
            return [];
        }

        try {
            $data = Yaml::parse($source->get('docs.yaml')) ?? [];
        } catch (ParseException $e) {
            throw InvalidContent::unreadable('docs.yaml', $e->getMessage());
        }

        if (! is_array($data)) {
            throw InvalidContent::unreadable('docs.yaml', 'it must be a map of keys and values.');
        }

        foreach (array_keys($data) as $key) {
            if (! in_array($key, self::CONFIG_KEYS, true)) {
                throw InvalidContent::unknownKey('docs.yaml', (string) $key, self::CONFIG_KEYS);
            }
        }

        return $data;
    }
}
