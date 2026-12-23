<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Versions;

use Composer\InstalledVersions;

/**
 * Which version of a Composer package is installed, as Composer reports it.
 */
final class Installed
{
    /**
     * Every version the installed package answers to: its pretty version and
     * its aliases, such as `1.x-dev` for `dev-main` with a branch alias.
     *
     * For the root package, the branch alias is also read from its
     * composer.json, because a root package checked out on a branch Composer
     * can't name, such as a detached CI checkout, has no alias of its own.
     *
     * @return list<string> Empty when the package isn't installed
     */
    public static function versions(string $package): array
    {
        $versions = [];

        foreach (InstalledVersions::getAllRawData() as $data) {
            $root = $data['root'];

            if ($root['name'] === $package) {
                $versions = [...$versions, $root['pretty_version'], ...$root['aliases'], ...self::branchAliases($root['install_path'], $root['pretty_version'])];

                continue;
            }

            $installed = $data['versions'][$package] ?? null;

            if ($installed !== null && isset($installed['pretty_version'])) {
                $versions = [...$versions, $installed['pretty_version'], ...$installed['aliases'] ?? []];
            }
        }

        return array_values(array_unique($versions));
    }

    /**
     * The branch alias the root package's composer.json declares for its
     * current branch, or its only branch alias when the branch is unknown.
     *
     * @return list<string>
     */
    private static function branchAliases(string $path, string $branch): array
    {
        $file = rtrim($path, '/\\').'/composer.json';
        $composer = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $aliases = is_array($composer) ? ($composer['extra']['branch-alias'] ?? null) : null;

        if (! is_array($aliases)) {
            return [];
        }

        $aliases = array_filter($aliases, is_string(...));

        return match (true) {
            isset($aliases[$branch]) => [$aliases[$branch]],
            count($aliases) === 1 => array_values($aliases),
            default => [],
        };
    }
}
