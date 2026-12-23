<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Sources;

use InvalidArgumentException;

/**
 * A bundle larger than `rubric.storage.max_bundle_size`, packed or unpacked.
 */
final class BundleTooLargeException extends InvalidArgumentException
{
    public static function of(int $maxSize): self
    {
        return new self(sprintf(
            'The bundle is larger than %s, the most this docs site takes: raise rubric.storage.max_bundle_size to accept it.',
            self::bytes($maxSize),
        ));
    }

    public static function bytes(int $bytes): string
    {
        return $bytes >= 1024 * 1024 && $bytes % (1024 * 1024) === 0
            ? ($bytes / 1024 / 1024).' MiB'
            : number_format($bytes).' bytes';
    }
}
