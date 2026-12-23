<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

use Onelegdev\Rubric\Content\InvalidContent;

/**
 * Cuts a region out of a file, between a `#region name` line and the next
 * `#endregion` line, in whatever comment syntax the file uses:
 * `{{-- #region usage --}}`, `// #region usage` or `<!-- #region usage -->`.
 */
final class Region
{
    /**
     * The region's lines, dedented, or the whole file when no region is
     * named. Region marker lines never appear in the result.
     *
     * @throws InvalidContent when the file has no such region
     */
    public static function extract(string $contents, ?string $region, string $file): string
    {
        // Not \R, which outside UTF-8 mode also matches the byte 0x85 inside Å.
        $lines = preg_split('/\r\n|\n|\r/', $contents) ?: [];
        $kept = [];
        $inside = $region === null;
        $found = false;
        $depth = 0;

        foreach ($lines as $line) {
            if (preg_match('/#region\s+([\w-]+)/', $line, $match) === 1) {
                if ($inside && $region !== null) {
                    $depth++;
                } elseif ($match[1] === $region) {
                    [$inside, $found] = [true, true];
                }

                continue;
            }

            if (preg_match('/#endregion\b/', $line) === 1) {
                if ($region !== null && $inside) {
                    $depth > 0 ? $depth-- : $inside = false;
                }

                continue;
            }

            if ($inside) {
                $kept[] = $line;
            }
        }

        if ($region !== null && ! $found) {
            throw new InvalidContent("[{$file}] has no region [{$region}].");
        }

        return self::dedent(trim(implode("\n", $kept), "\n"));
    }

    private static function dedent(string $code): string
    {
        $lines = explode("\n", $code);
        $indent = null;

        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $indent = min($indent ?? PHP_INT_MAX, strlen($line) - strlen(ltrim($line, " \t")));
            }
        }

        return $indent ? implode("\n", array_map(fn (string $line): string => substr($line, $indent), $lines)) : $code;
    }
}
