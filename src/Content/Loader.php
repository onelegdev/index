<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

use Illuminate\Support\Str;
use League\CommonMark\Extension\FrontMatter\Data\SymfonyYamlFrontMatterParser;
use League\CommonMark\Extension\FrontMatter\Exception\InvalidFrontMatterException;
use League\CommonMark\Extension\FrontMatter\FrontMatterParser;
use League\CommonMark\Extension\FrontMatter\Input\MarkdownInputWithFrontMatter;
use Onelegdev\Rubric\Sources\Source;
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
    public const array CONFIG_KEYS = ['groups', 'pinned', 'redirects', 'tabs', 'versions'];

    public const array GROUP_KEYS = ['label', 'style', 'collapsed'];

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
            new Navigation($pinned, $this->navigation($tree, $config['groups'], $config['tabs'])),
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

    /**
     * The Markdown of one page without its frontmatter.
     */
    public function body(Source $source, string $file): string
    {
        return $this->parse($source, $file)->getContent();
    }

    private function parse(Source $source, string $file): MarkdownInputWithFrontMatter
    {
        try {
            return (new FrontMatterParser(new SymfonyYamlFrontMatterParser))->parse($source->get($file));
        } catch (InvalidFrontMatterException $e) {
            throw InvalidContent::unreadable($file, $e->getMessage());
        }
    }

    private function page(Source $source, string $file): Page
    {
        $parsed = $this->parse($source, $file);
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

        // Not \R, which outside UTF-8 mode also matches the byte 0x85 inside Å.
        foreach (preg_split('/\r\n|\n|\r/', $markdown) ?: [] as $line) {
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
     * The sidebar's items, or its tabs when docs.yaml declares them. Pages at
     * the root and folders no tab names belong to the first tab.
     *
     * @param  array{files: array<string, Page>, folders: array<string, mixed>}  $tree
     * @param  array<string, array{label?: string, style?: string, collapsed?: bool}>  $groups
     * @param  array<array-key, list<string>>  $tabs
     * @return list<NavigationItem|NavigationGroup>|list<NavigationTab>
     */
    private function navigation(array $tree, array $groups, array $tabs): array
    {
        if ($tabs === []) {
            return $this->items($tree, '', $groups);
        }

        $owners = [];

        foreach ($tabs as $label => $folders) {
            foreach ($folders as $folder) {
                $name = $this->topLevelFolder($tree, $folder)
                    ?? throw InvalidContent::invalidValue('docs.yaml', "tabs.{$label}", "a list of top-level folders, and [{$folder}] is not one");

                if (isset($owners[$name])) {
                    throw InvalidContent::invalidValue('docs.yaml', "tabs.{$label}", "a list of folders no other tab names, and [{$folder}] is in [{$owners[$name]}]");
                }

                $owners[$name] = (string) $label;
            }
        }

        $first = (string) array_key_first($tabs);

        /** @var array<string, array<string, mixed>> $folders */
        $folders = array_fill_keys(array_map(strval(...), array_keys($tabs)), []);

        foreach ($tree['folders'] as $name => $folder) {
            $folders[$owners[(string) $name] ?? $first][$name] = $folder;
        }

        $navigation = [];

        foreach ($folders as $label => $owned) {
            // PHP keeps a label such as `2024` as an integer key.
            $label = (string) $label;
            $items = $this->items(['files' => $label === $first ? $tree['files'] : [], 'folders' => $owned], '', $groups);

            if ($items !== []) {
                $navigation[] = new NavigationTab(
                    label: $label,
                    items: $items,
                    folders: array_map(fn (int|string $name): string => self::slug((string) $name), array_keys($owned)),
                );
            }
        }

        return $navigation;
    }

    /**
     * The name of the top-level folder a tab names, with or without its prefix.
     *
     * @param  array{files: array<string, Page>, folders: array<string, mixed>}  $tree
     */
    private function topLevelFolder(array $tree, string $folder): ?string
    {
        foreach (array_keys($tree['folders']) as $name) {
            if ((string) $name === $folder || self::strip((string) $name) === $folder) {
                return (string) $name;
            }
        }

        return null;
    }

    /**
     * @param  array{files: array<string, Page>, folders: array<string, mixed>}  $node
     * @param  array<string, array{label?: string, style?: string, collapsed?: bool}>  $groups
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
                if (! $entry->frontMatter->hidden) {
                    $items[] = new NavigationItem(title: $entry->frontMatter->sidebarLabel ?? $entry->title, slug: $entry->slug, badge: $entry->frontMatter->badge);
                }

                continue;
            }

            /** @var array{files: array<string, Page>, folders: array<string, mixed>} $entry */
            $folder = ltrim($path.'/'.$name, '/');
            $group = $groups[$folder] ?? $groups[self::slug($folder)] ?? [];

            // Top-level folders are headings; folders inside them collapse.
            $collapsible = ($group['style'] ?? ($path === '' ? 'heading' : 'collapsible')) === 'collapsible';
            $children = $this->items($entry, $folder, $groups);
            $first = $children[0] ?? null;
            $index = null;

            // A collapsible group's label links to the folder's index page.
            if ($collapsible && $first instanceof NavigationItem && $first->slug === self::slug($folder)) {
                $index = $first;
                $children = array_slice($children, 1);
            }

            if ($children === [] && $index === null) {
                continue;
            }

            $items[] = new NavigationGroup(
                label: $group['label'] ?? $this->humanize(self::strip((string) $name)),
                items: $children,
                collapsible: $collapsible,
                collapsed: $collapsible && ($group['collapsed'] ?? true),
                index: $index,
            );
        }

        return $items;
    }

    /**
     * Rubric pages first, then prefixed entries by number, then the rest by name.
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
     * @return array{groups: array<string, array{label?: string, style?: string, collapsed?: bool}>, pinned: list<array{title: string, url: string}>, redirects: array<string, string>, tabs: array<array-key, list<string>>}
     */
    private function config(Source $source): array
    {
        $data = $this->yaml($source);
        $config = ['groups' => [], 'pinned' => [], 'redirects' => [], 'tabs' => []];

        $groups = $data['groups'] ?? [];

        if (! is_array($groups)) {
            throw InvalidContent::invalidValue('docs.yaml', 'groups', 'a map of folder names to labels or group settings');
        }

        foreach ($groups as $folder => $group) {
            $config['groups'][trim((string) $folder, '/')] = $this->group((string) $folder, $group);
        }

        $pinned = $data['pinned'] ?? [];

        if (! is_array($pinned) || ! array_is_list($pinned)) {
            throw InvalidContent::invalidValue('docs.yaml', 'pinned', 'a list of links with a title and a url');
        }

        foreach ($pinned as $link) {
            if (! is_array($link) || ! is_string($link['title'] ?? null) || ! is_string($link['url'] ?? null)) {
                throw InvalidContent::invalidValue('docs.yaml', 'pinned', 'a list of links with a title and a url');
            }

            if (! self::isSafeLink($link['url'])) {
                throw InvalidContent::invalidValue('docs.yaml', 'pinned', "a list of links with an http, https or relative url, not [{$link['url']}]");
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

        $tabs = $data['tabs'] ?? [];

        if (! is_array($tabs) || ($tabs !== [] && array_is_list($tabs))) {
            throw InvalidContent::invalidValue('docs.yaml', 'tabs', 'a map of tab labels to lists of folders');
        }

        foreach ($tabs as $label => $folders) {
            if (! is_array($folders) || ! array_is_list($folders) || array_filter($folders, is_string(...)) !== $folders) {
                throw InvalidContent::invalidValue('docs.yaml', "tabs.{$label}", 'a list of folder names');
            }

            $config['tabs'][$label] = array_map(fn (string $folder): string => trim($folder, '/'), $folders);
        }

        return $config;
    }

    /**
     * One entry of `groups` in docs.yaml: a label, or a map of settings.
     *
     * @return array{label?: string, style?: string, collapsed?: bool}
     */
    private function group(string $folder, mixed $group): array
    {
        if (is_string($group)) {
            return ['label' => $group];
        }

        $key = "groups.{$folder}";

        if (! is_array($group) || ($group !== [] && array_is_list($group))) {
            throw InvalidContent::invalidValue('docs.yaml', $key, 'a label or a map of group settings');
        }

        foreach (array_keys($group) as $setting) {
            if (! in_array($setting, self::GROUP_KEYS, true)) {
                throw InvalidContent::unknownKey('docs.yaml', "{$key}.{$setting}", array_map(fn (string $name): string => "{$key}.{$name}", self::GROUP_KEYS));
            }
        }

        $settings = [];

        if (isset($group['label'])) {
            $settings['label'] = is_string($group['label']) ? $group['label'] : throw InvalidContent::invalidValue('docs.yaml', "{$key}.label", 'a string');
        }

        if (isset($group['style'])) {
            $settings['style'] = in_array($group['style'], ['heading', 'collapsible'], true)
                ? $group['style']
                : throw InvalidContent::invalidValue('docs.yaml', "{$key}.style", 'heading or collapsible');
        }

        if (isset($group['collapsed'])) {
            $settings['collapsed'] = is_bool($group['collapsed']) ? $group['collapsed'] : throw InvalidContent::invalidValue('docs.yaml', "{$key}.collapsed", 'true or false');
        }

        return $settings;
    }

    /**
     * Whether a redirect target leaves the version: an absolute path or URL.
     */
    public static function isUrl(string $target): bool
    {
        return str_starts_with($target, '/') || preg_match('#^[a-z][a-z0-9+.-]*://#i', $target) === 1;
    }

    /**
     * Whether a redirect target leaves the site: a URL with a scheme, or a
     * protocol-relative one. Browsers drop control characters and whitespace
     * and read `\` as `/` in a Location header, so `/\evil.com` counts too.
     */
    public static function isExternal(string $target): bool
    {
        $normalized = str_replace('\\', '/', preg_replace('/[\x00-\x20\x7F]+/', '', $target) ?? '');

        return str_starts_with($normalized, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $normalized) === 1;
    }

    /**
     * Whether a link from docs.yaml may go into an href: http, https or a
     * relative URL. Browsers drop control characters and whitespace before
     * reading the scheme, so `java\tscript:` is checked as `javascript:`.
     */
    private static function isSafeLink(string $url): bool
    {
        $normalized = preg_replace('/[\x00-\x20\x7F]+/', '', $url) ?? '';

        if (preg_match('#^([a-z][a-z0-9+.-]*):#i', $normalized, $matches) !== 1) {
            return true;
        }

        return in_array(strtolower($matches[1]), ['http', 'https'], true);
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
