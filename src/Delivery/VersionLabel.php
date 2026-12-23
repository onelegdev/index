<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Delivery;

use InvalidArgumentException;
use Onelegdev\Rubric\Versions\Version;

/**
 * Works out which version a checkout publishes, the way Composer names it:
 * the branch alias in composer.json for the branch, else a branch named
 * like a version, else a tag.
 */
final class VersionLabel
{
    /**
     * @param  array<array-key, mixed>|null  $composer  The package's composer.json
     *
     * @throws InvalidArgumentException when no label can be found
     */
    public static function resolve(?array $composer, ?string $branch, ?string $tag): string
    {
        $aliases = $composer['extra']['branch-alias'] ?? null;

        if ($branch !== null && $branch !== '') {
            $alias = is_array($aliases) ? ($aliases['dev-'.$branch] ?? $aliases[$branch] ?? null) : null;

            if (is_string($alias) && ($label = self::label((string) preg_replace('/-dev$/', '', $alias))) !== null) {
                return $label;
            }

            if (($label = self::label($branch)) !== null) {
                return $label;
            }
        }

        if ($tag !== null && $tag !== '' && ($label = self::label((string) preg_replace('/^v(?=\d)/i', '', $tag))) !== null) {
            return $label;
        }

        $where = match (true) {
            $branch !== null && $branch !== '' => "branch [{$branch}]",
            $tag !== null && $tag !== '' => "tag [{$tag}]",
            default => 'this checkout',
        };

        throw new InvalidArgumentException(
            "Can't tell which version {$where} publishes. Add a branch alias such as "
            .'"extra": {"branch-alias": {"dev-main": "1.x-dev"}} to composer.json, or pass --label.',
        );
    }

    private static function label(string $candidate): ?string
    {
        try {
            return Version::fromLabel($candidate)->label;
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
