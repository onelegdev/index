<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Onelegdev\Index\Http\Controllers\PageController;
use Onelegdev\Index\Http\Controllers\StylesheetController;
use Onelegdev\Index\Index;

Route::get('vendor/index/index.css', StylesheetController::class)->name('index.assets.css');

foreach (app(Index::class)->projects() as $project) {
    $group = Route::middleware($project->middleware)
        ->prefix($project->prefix)
        ->name("index.{$project->handle}.");

    if ($project->domain !== null) {
        $group->domain($project->domain);
    }

    $group->group(function () use ($project): void {
        Route::get('{path?}', PageController::class)
            ->where('path', '.*')
            ->defaults('project', $project->handle)
            ->name('page');
    });
}
