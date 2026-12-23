<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Versions;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * One version of a project, labelled as its author wrote it: a branch line
 * such as `2.x` or `1.3.x`, or a tag such as `3.0.0-beta.2`.
 */
final readonly class Version
{
    public const array OPTIONS = ['path', 'ref', 'status', 'security_until', 'aliases'];

    /**
     * @param  string  $sortKey  The label normalized by composer/semver
     * @param  string  $stability  stable, RC, beta, alpha or dev; branch lines are stable
     * @param  string  $path  The version's folder, relative to the project's docs root
     * @param  list<string>  $aliases  Extra URL segments that redirect to this version
     */
    public function __construct(
        public string $label,
        public string $sortKey,
        public string $stability,
        public string $path,
        public ?VersionStatus $declaredStatus = null,
        public ?DateTimeImmutable $securityUntil = null,
        public array $aliases = [],
        public ?string $ref = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $options  path, ref, status, security_until and aliases
     *
     * @throws InvalidArgumentException
     */
    public static function fromLabel(string $label, array $options = [], string $where = 'config'): self
    {
        foreach (array_keys($options) as $key) {
            if (! in_array($key, self::OPTIONS, true)) {
                throw new InvalidArgumentException("Unknown option [{$key}] for version [{$label}] in [{$where}]. Known options: ".implode(', ', self::OPTIONS).'.');
            }
        }

        $path = $options['path'] ?? $label;
        $ref = $options['ref'] ?? null;

        if (! is_string($path) || trim($path, '/') === '') {
            throw new InvalidArgumentException("The [path] of version [{$label}] in [{$where}] must be a folder name.");
        }

        if ($ref !== null && ! is_string($ref)) {
            throw new InvalidArgumentException("The [ref] of version [{$label}] in [{$where}] must be a string.");
        }

        return new self(
            label: $label,
            sortKey: self::sortKey($label, $where),
            stability: VersionParser::parseStability($label),
            path: trim($path, '/'),
            declaredStatus: self::status($label, $options['status'] ?? null, $where),
            securityUntil: self::date($label, $options['security_until'] ?? null, $where),
            aliases: self::aliases($label, $options['aliases'] ?? [], $where),
            ref: $ref,
        );
    }

    public function isPreRelease(): bool
    {
        return $this->stability !== 'stable';
    }

    /**
     * Whether an installed version belongs to this one: `2.4.1` and the
     * branch alias `2.x-dev` belong to `2.x`; a tag only matches itself.
     */
    public function covers(string $installed): bool
    {
        $constraint = $this->isBranch()
            ? (string) preg_replace('/\.[x*]$/i', '.*', $this->label)
            : $this->label;

        try {
            return Semver::satisfies($installed, $constraint);
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * A branch line such as `2.x`, as opposed to a tag.
     */
    public function isBranch(): bool
    {
        return preg_match('/\.[x*]$/i', $this->label) === 1;
    }

    /**
     * Branch lines go through normalizeBranch() and tags through normalize(),
     * because normalize() rejects `2.x`.
     */
    private static function sortKey(string $label, string $where): string
    {
        $parser = new VersionParser;

        try {
            $key = preg_match('/\.[x*]$/i', $label) === 1
                ? $parser->normalizeBranch($label)
                : $parser->normalize($label);
        } catch (UnexpectedValueException) {
            $key = null;
        }

        if ($key === null || str_starts_with($key, 'dev-')) {
            throw new InvalidArgumentException(
                "Version [{$label}] in [{$where}] is not a version number such as 2.x, 1.3.x or 3.0.0-beta.2. "
                .'Label the version with its number and point it at the branch with [ref] or [path].',
            );
        }

        return $key;
    }

    private static function status(string $label, mixed $status, string $where): ?VersionStatus
    {
        if ($status === null) {
            return null;
        }

        if (! is_string($status) || ! in_array($status, VersionStatus::declarable(), true)) {
            throw new InvalidArgumentException("The [status] of version [{$label}] in [{$where}] must be one of: ".implode(', ', VersionStatus::declarable()).'.');
        }

        return VersionStatus::from($status);
    }

    private static function date(string $label, mixed $date, string $where): ?DateTimeImmutable
    {
        try {
            return match (true) {
                $date === null => null,
                $date instanceof DateTimeInterface => DateTimeImmutable::createFromInterface($date),
                // YAML reads an unquoted date as a timestamp.
                is_int($date) => (new DateTimeImmutable)->setTimestamp($date),
                is_string($date) => new DateTimeImmutable($date),
                default => throw new InvalidArgumentException,
            };
        } catch (Exception) {
            throw new InvalidArgumentException("The [security_until] of version [{$label}] in [{$where}] must be a date such as 2027-06-30.");
        }
    }

    /**
     * @return list<string>
     */
    private static function aliases(string $label, mixed $aliases, string $where): array
    {
        if (is_string($aliases)) {
            $aliases = [$aliases];
        }

        if (! is_array($aliases) || ! array_is_list($aliases) || array_filter($aliases, fn (mixed $alias): bool => is_string($alias) && $alias !== '' && ! str_contains($alias, '/')) !== $aliases) {
            throw new InvalidArgumentException("The [aliases] of version [{$label}] in [{$where}] must be a list of URL segments.");
        }

        return $aliases;
    }
}
