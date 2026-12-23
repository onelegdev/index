<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

/**
 * How a version shows its examples.
 */
enum ExampleMode: string
{
    /** Rendered on this server: the version's code is installed. */
    case Live = 'live';

    /** A snapshot captured where the version was installed, else the source. */
    case Snapshot = 'snapshot';

    /** Source only: the project is untrusted. */
    case Source = 'source';
}
