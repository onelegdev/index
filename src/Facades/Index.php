<?php

declare(strict_types=1);

namespace Onelegdev\Index\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \Onelegdev\Index\Index
 */
class Index extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Onelegdev\Index\Index::class;
    }
}
