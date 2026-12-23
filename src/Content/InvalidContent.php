<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

use InvalidArgumentException;

/**
 * Thrown when frontmatter or docs.yaml contains a key or value Rubric does
 * not understand, so a typo fails loudly instead of doing nothing.
 */
final class InvalidContent extends InvalidArgumentException
{
    /**
     * @param  list<string>  $known
     */
    public static function unknownKey(string $file, string $key, array $known): self
    {
        $message = "Unknown key [{$key}] in [{$file}].";

        $closest = null;
        $distance = PHP_INT_MAX;

        foreach ($known as $candidate) {
            $candidateDistance = levenshtein($key, $candidate);

            if ($candidateDistance < $distance) {
                [$closest, $distance] = [$candidate, $candidateDistance];
            }
        }

        if ($closest !== null && $distance <= 3) {
            $message .= " Did you mean [{$closest}]?";
        }

        return new self($message.' Known keys: '.implode(', ', $known).'.');
    }

    public static function invalidValue(string $file, string $key, string $expected): self
    {
        return new self("The [{$key}] key in [{$file}] must be {$expected}.");
    }

    public static function unreadable(string $file, string $reason): self
    {
        return new self("[{$file}] could not be parsed: {$reason}");
    }
}
