<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \Onelegdev\Rubric\Rubric
 */
class Rubric extends Facade
{
    /**
     * The registry is scoped to a request, so the facade resolves it anew.
     */
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return \Onelegdev\Rubric\Rubric::class;
    }
}
