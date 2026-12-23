<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Projects;

use InvalidArgumentException;

/**
 * A project whose config can't be read. It keeps the prefix and domain its
 * config asks for, so its URLs can still answer with the error while every
 * other project, and the rest of the app, keeps working.
 */
final class InvalidProjectException extends InvalidArgumentException
{
    public function __construct(
        public readonly string $handle,
        public readonly string $prefix,
        public readonly ?string $domain,
        InvalidArgumentException $previous,
    ) {
        parent::__construct($previous->getMessage(), previous: $previous);
    }
}
