<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Onelegdev\Rubric\Http\Controllers\LlmsController;
use Onelegdev\Rubric\Http\Controllers\MarkdownController;
use Onelegdev\Rubric\Http\Controllers\PageController;
use Onelegdev\Rubric\Http\Controllers\SitemapController;
use Onelegdev\Rubric\Http\Controllers\StylesheetController;
use Onelegdev\Rubric\Http\Controllers\WebhookController;
use Onelegdev\Rubric\Projects\InvalidProjectException;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;

Route::get('vendor/rubric/rubric.css', StylesheetController::class)->name('rubric.assets.css');

// Signed requests only, so it needs no session or CSRF token. It exists once
// there is a global secret or a delivered project with a secret of its own.
$secret = config('rubric.webhook.secret');

if ((is_string($secret) && $secret !== '') || array_filter(app(Rubric::class)->projects(), fn ($project): bool => $project->secret !== null) !== []) {
    $path = config('rubric.webhook.path');

    Route::post(is_string($path) && $path !== '' ? $path : 'rubric/webhook', WebhookController::class)->name('rubric.webhook');
}

// Laravel takes the first route that matches, and these are registered
// before the app's own routes. A project on a domain answers only there, so
// it goes first. A project without one would otherwise shadow the app with
// its catch-all, so its routes are fallbacks, which Laravel tries after every
// other route, also when routes are cached: the app's own routes win, and
// rubric:check reports a page they hide. Deeper prefixes go first, so docs/a
// keeps its pages when another project sits at docs or at the site root.
$projects = [...app(Rubric::class)->projects(), ...app(Rubric::class)->invalidProjects()];

uasort($projects, fn (Project|InvalidProjectException $a, Project|InvalidProjectException $b): int => [$b->domain !== null, $b->prefix === '' ? 0 : substr_count($b->prefix, '/') + 1]
    <=> [$a->domain !== null, $a->prefix === '' ? 0 : substr_count($a->prefix, '/') + 1]);

foreach ($projects as $project) {
    $group = Route::prefix($project->prefix)->name("rubric.{$project->handle}.");

    if ($project->domain !== null) {
        $group->domain($project->domain);
    }

    $routes = [];

    // A project whose config can't be read still owns its URLs, which answer
    // with its error, so the mistake is reported rather than turned into 404s,
    // and the rest of the app keeps working.
    if ($project instanceof InvalidProjectException) {
        $group->group(function () use ($project, &$routes): void {
            $routes[] = Route::get('{path?}', PageController::class)
                ->where('path', '.*')
                ->defaults('project', $project->handle)
                ->name('page');
        });
    } else {
        $group->middleware($project->middleware)->group(function () use ($project, &$routes): void {
            $routes[] = Route::get('sitemap.xml', SitemapController::class)
                ->defaults('project', $project->handle)
                ->name('sitemap');

            // llms.txt for latest, {version}/llms.txt for any other version.
            foreach (['llms' => 'llms.txt', 'llms-full' => 'llms-full.txt'] as $name => $file) {
                $routes[] = Route::get($file, LlmsController::class)
                    ->defaults('project', $project->handle)
                    ->defaults('full', $name === 'llms-full')
                    ->name($name);

                $routes[] = Route::get('{version}/'.$file, LlmsController::class)
                    ->where('version', '[^/]+')
                    ->defaults('project', $project->handle)
                    ->defaults('full', $name === 'llms-full')
                    ->name($name.'.version');
            }

            $routes[] = Route::get('{path}.md', MarkdownController::class)
                ->where('path', '.+')
                ->defaults('project', $project->handle)
                ->name('markdown');

            $routes[] = Route::get('{path?}', PageController::class)
                ->where('path', '.*')
                ->defaults('project', $project->handle)
                ->name('page');
        });
    }

    if ($project->domain === null) {
        foreach ($routes as $route) {
            $route->fallback();
        }
    }
}
