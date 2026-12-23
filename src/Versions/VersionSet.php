<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Versions;

use Composer\Semver\Comparator;
use Countable;
use DateTimeInterface;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

/**
 * A project's versions, newest first, each with its role.
 *
 * Latest is the highest stable version unless the project names a default.
 * Next is the highest version above latest. Older versions are maintained
 * unless declared unmaintained or past their security_until date.
 *
 * @implements IteratorAggregate<int, Version>
 */
final readonly class VersionSet implements Countable, IteratorAggregate
{
    /**
     * @param  list<Version>  $versions  Newest first
     * @param  array<string, VersionStatus>  $statuses  Keyed by label
     * @param  array<string, string>  $aliases  Alias => label
     */
    private function __construct(
        private array $versions,
        private array $statuses,
        private array $aliases,
    ) {}

    public static function unversioned(): self
    {
        return new self([], [], []);
    }

    /**
     * Builds the set from a declaration: null for an unversioned project,
     * `folders` for every top-level folder, a list of folder names, or a
     * map of labels to options.
     *
     * @param  list<string>  $folders  The top-level folders of the docs root
     *
     * @throws InvalidArgumentException
     */
    public static function declare(mixed $declaration, array $folders, ?string $default, DateTimeInterface $today, string $where = 'config'): self
    {
        $versions = [];

        foreach (self::entries($declaration, $folders, $where) as $label => $options) {
            // A label such as `2` comes back from its array key as an integer.
            $versions[] = Version::fromLabel((string) $label, $options, $where);
        }

        return self::resolve($versions, $default, $today, $where);
    }

    /**
     * @param  list<Version>  $versions
     *
     * @throws InvalidArgumentException
     */
    public static function resolve(array $versions, ?string $default, DateTimeInterface $today, string $where = 'config'): self
    {
        if ($versions === []) {
            return self::unversioned();
        }

        usort($versions, fn (Version $a, Version $b): int => match (true) {
            Comparator::greaterThan($a->sortKey, $b->sortKey) => -1,
            Comparator::lessThan($a->sortKey, $b->sortKey) => 1,
            default => 0,
        });

        $labels = array_map(fn (Version $version): string => $version->label, $versions);

        if ($default !== null && ! in_array($default, $labels, true)) {
            throw new InvalidArgumentException("The default version [{$default}] in [{$where}] is not one of its versions: ".implode(', ', $labels).'.');
        }

        $latest = $default ?? self::highestStable($versions)->label;
        $latestIndex = (int) array_search($latest, $labels, true);
        $statuses = [];

        foreach ($versions as $index => $version) {
            $statuses[$version->label] = match (true) {
                $index === $latestIndex => VersionStatus::Latest,
                $index === 0 => VersionStatus::Next,
                $index < $latestIndex => $version->isPreRelease() ? VersionStatus::PreRelease : VersionStatus::Maintained,
                $version->declaredStatus !== null => $version->declaredStatus,
                $version->isPreRelease() => VersionStatus::Unmaintained,
                $version->securityUntil !== null && $version->securityUntil < $today => VersionStatus::Unmaintained,
                default => VersionStatus::Maintained,
            };
        }

        $aliases = ['latest' => $latest];

        if ($latestIndex > 0) {
            $aliases['next'] = $versions[0]->label;
        }

        foreach ($versions as $version) {
            foreach ($version->aliases as $alias) {
                if (in_array($alias, $labels, true) || (isset($aliases[$alias]) && $aliases[$alias] !== $version->label)) {
                    throw new InvalidArgumentException("The alias [{$alias}] of version [{$version->label}] in [{$where}] is already a version or another alias.");
                }

                $aliases[$alias] = $version->label;
            }
        }

        return new self($versions, $statuses, $aliases);
    }

    /**
     * @return list<Version>
     */
    public function all(): array
    {
        return $this->versions;
    }

    public function isVersioned(): bool
    {
        return $this->versions !== [];
    }

    public function find(string $label): ?Version
    {
        foreach ($this->versions as $version) {
            if ($version->label === $label) {
                return $version;
            }
        }

        return null;
    }

    /**
     * The version an alias such as `latest` or `next` points at.
     */
    public function alias(string $alias): ?Version
    {
        return isset($this->aliases[$alias]) ? $this->find($this->aliases[$alias]) : null;
    }

    public function latest(): ?Version
    {
        return $this->alias('latest');
    }

    public function next(): ?Version
    {
        return $this->alias('next');
    }

    public function status(Version|string $version): VersionStatus
    {
        $label = $version instanceof Version ? $version->label : $version;

        return $this->statuses[$label]
            ?? throw new InvalidArgumentException("[{$label}] is not one of the versions.");
    }

    /**
     * The version that covers one of the installed versions of a package,
     * the most specific first: a tag before `1.3.x`, and `1.3.x` before `1.x`.
     *
     * @param  list<string>  $installed  As Installed::versions() reports them
     */
    public function installed(array $installed): ?Version
    {
        $matches = array_filter(
            $this->versions,
            fn (Version $version): bool => array_filter($installed, $version->covers(...)) !== [],
        );

        usort($matches, fn (Version $a, Version $b): int => [$a->isBranch(), -substr_count($a->label, '.')] <=> [$b->isBranch(), -substr_count($b->label, '.')]);

        return $matches[0] ?? null;
    }

    public function isLatest(?Version $version): bool
    {
        return $version !== null && $this->status($version) === VersionStatus::Latest;
    }

    public function count(): int
    {
        return count($this->versions);
    }

    public function getIterator(): Traversable
    {
        yield from $this->versions;
    }

    /**
     * @param  list<Version>  $versions  Newest first
     */
    private static function highestStable(array $versions): Version
    {
        foreach ($versions as $version) {
            if (! $version->isPreRelease()) {
                return $version;
            }
        }

        // With only pre-releases, the newest one is served by default.
        return $versions[0];
    }

    /**
     * @param  list<string>  $folders
     * @return array<string, array<array-key, mixed>>
     */
    private static function entries(mixed $declaration, array $folders, string $where): array
    {
        if ($declaration === null) {
            return [];
        }

        if ($declaration === 'folders') {
            return array_fill_keys($folders, []);
        }

        if (! is_array($declaration)) {
            throw new InvalidArgumentException("The [versions] key in [{$where}] must be null, 'folders', a list of folders or a map of versions to options.");
        }

        $entries = [];
        $list = array_is_list($declaration);

        foreach ($declaration as $key => $value) {
            [$label, $options] = match (true) {
                is_int($key) && is_string($value) => [$value, []],
                // PHP keeps a label such as `2` as an integer key, but in a
                // list an integer key is a position and names no version.
                is_int($key) && $list => throw new InvalidArgumentException("The [versions] key in [{$where}] must be null, 'folders', a list of folders or a map of versions to options."),
                $value === null => [(string) $key, []],
                is_array($value) => [(string) $key, $value],
                default => throw new InvalidArgumentException("The [versions] key in [{$where}] must be null, 'folders', a list of folders or a map of versions to options."),
            };

            $entries[$label] = $options;
        }

        return $entries;
    }
}
