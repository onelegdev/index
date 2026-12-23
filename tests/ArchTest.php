<?php

declare(strict_types=1);

arch()->preset()->php();

arch()->preset()->security();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('Onelegdev\Rubric')
    ->toUseStrictTypes();

arch('Rubric stores nothing in a database')
    ->expect('Onelegdev\Rubric')
    ->not->toUse([
        'Illuminate\Database\Eloquent',
        'Illuminate\Database\Schema',
        'Illuminate\Support\Facades\DB',
        'Illuminate\Support\Facades\Schema',
    ]);

arch('content and rendering do not depend on the HTTP or Livewire layers')
    ->expect([
        'Onelegdev\Rubric\Content',
        'Onelegdev\Rubric\Markdown',
        'Onelegdev\Rubric\Versions',
        'Onelegdev\Rubric\Sources',
    ])
    ->not->toUse([
        'Onelegdev\Rubric\Http',
        'Onelegdev\Rubric\Livewire',
        'Livewire',
    ]);

arch('version handling is pure')
    ->expect('Onelegdev\Rubric\Versions')
    ->not->toUse([
        'Illuminate\Support\Facades',
        'Illuminate\Http',
    ]);

arch('commands are Artisan commands')
    ->expect('Onelegdev\Rubric\Console\Commands')
    ->toExtend('Illuminate\Console\Command')
    ->toHaveSuffix('Command');

arch('controllers are named as controllers')
    ->expect('Onelegdev\Rubric\Http\Controllers')
    ->toHaveSuffix('Controller');

arch('Livewire classes are Livewire components')
    ->expect('Onelegdev\Rubric\Livewire')
    ->toExtend('Livewire\Component');

arch('the registry does not depend on what reads from it')
    ->expect('Onelegdev\Rubric\Rubric')
    ->not->toUse([
        'Onelegdev\Rubric\Content\PageRenderer',
        'Onelegdev\Rubric\Examples\ExampleResolver',
        'Onelegdev\Rubric\Markdown',
        'Onelegdev\Rubric\Kits',
        'Onelegdev\Rubric\Search',
        'Livewire',
    ]);
