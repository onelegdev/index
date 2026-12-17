<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Onelegdev\Index\Http\Controllers\LlmsController;
use Onelegdev\Index\Http\Controllers\MarkdownController;
use Onelegdev\Index\Http\Controllers\PageController;
use Onelegdev\Index\Http\Controllers\SitemapController;
use Onelegdev\Index\Http\Controllers\StylesheetController;
use Onelegdev\Index\Http\Controllers\WebhookController;
use Onelegdev\Index\Index;

Route::get('vendor/index/index.css', StylesheetController::class)->name('index.assets.css');

// Signed requests only, so it needs no session or CSRF token. It exists once
// there is a global secret or a delivered project with a secret of its own.
$secret = config('index.webhook.secret');

if ((is_string($secret) && $secret !== '') || array_filter(app(Index::class)->projects(), fn ($project): bool => $project->secret !== null) !== []) {
    $path = config('index.webhook.path');

    Route::post(is_string($path) && $path !== '' ? $path : 'index/webhook', WebhookController::class)->name('index.webhook');
}

foreach (app(Index::class)->projects() as $project) {
    $group = Route::middleware($project->middleware)
        ->prefix($project->prefix)
        ->name("index.{$project->handle}.");

    if ($project->domain !== null) {
        $group->domain($project->domain);
    }

    $group->group(function () use ($project): void {
        Route::get('sitemap.xml', SitemapController::class)
            ->defaults('project', $project->handle)
            ->name('sitemap');

        // llms.txt for latest, {version}/llms.txt for any other version.
        foreach (['llms' => 'llms.txt', 'llms-full' => 'llms-full.txt'] as $name => $file) {
            Route::get($file, LlmsController::class)
                ->defaults('project', $project->handle)
                ->defaults('full', $name === 'llms-full')
                ->name($name);

            Route::get('{version}/'.$file, LlmsController::class)
                ->where('version', '[^/]+')
                ->defaults('project', $project->handle)
                ->defaults('full', $name === 'llms-full')
                ->name($name.'.version');
        }

        Route::get('{path}.md', MarkdownController::class)
            ->where('path', '.+')
            ->defaults('project', $project->handle)
            ->name('markdown');

        Route::get('{path?}', PageController::class)
            ->where('path', '.*')
            ->defaults('project', $project->handle)
            ->name('page');
    });
}

// A project whose config can't be read still owns its URLs, which answer
// with its error, so the mistake is reported rather than turned into 404s,
// and the rest of the app keeps working.
foreach (app(Index::class)->invalidProjects() as $invalid) {
    $group = Route::prefix($invalid->prefix)->name("index.{$invalid->handle}.");

    if ($invalid->domain !== null) {
        $group->domain($invalid->domain);
    }

    $group->group(function () use ($invalid): void {
        Route::get('{path?}', PageController::class)
            ->where('path', '.*')
            ->defaults('project', $invalid->handle)
            ->name('page');
    });
}
