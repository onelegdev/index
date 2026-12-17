<?php

declare(strict_types=1);

arch()->preset()->php();

arch()->preset()->security();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('Onelegdev\Index')
    ->toUseStrictTypes();

arch('Index stores nothing in a database')
    ->expect('Onelegdev\Index')
    ->not->toUse([
        'Illuminate\Database\Eloquent',
        'Illuminate\Database\Schema',
        'Illuminate\Support\Facades\DB',
        'Illuminate\Support\Facades\Schema',
    ]);

arch('content and rendering do not depend on the HTTP or Livewire layers')
    ->expect([
        'Onelegdev\Index\Content',
        'Onelegdev\Index\Markdown',
        'Onelegdev\Index\Versions',
        'Onelegdev\Index\Sources',
    ])
    ->not->toUse([
        'Onelegdev\Index\Http',
        'Onelegdev\Index\Livewire',
        'Livewire',
    ]);

arch('version handling is pure')
    ->expect('Onelegdev\Index\Versions')
    ->not->toUse([
        'Illuminate\Support\Facades',
        'Illuminate\Http',
    ]);

arch('commands are Artisan commands')
    ->expect('Onelegdev\Index\Console\Commands')
    ->toExtend('Illuminate\Console\Command')
    ->toHaveSuffix('Command');

arch('controllers are named as controllers')
    ->expect('Onelegdev\Index\Http\Controllers')
    ->toHaveSuffix('Controller');

arch('Livewire classes are Livewire components')
    ->expect('Onelegdev\Index\Livewire')
    ->toExtend('Livewire\Component');

arch('the registry does not depend on what reads from it')
    ->expect('Onelegdev\Index\Index')
    ->not->toUse([
        'Onelegdev\Index\Content\PageRenderer',
        'Onelegdev\Index\Examples\ExampleResolver',
        'Onelegdev\Index\Markdown',
        'Onelegdev\Index\Kits',
        'Onelegdev\Index\Search',
        'Livewire',
    ]);
