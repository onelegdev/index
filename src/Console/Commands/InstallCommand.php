<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console\Commands;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Console\Command;
use Illuminate\Contracts\View\Factory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'rubric:install')]
final class InstallCommand extends Command
{
    /**
     * The layouts a project without its own layout renders in, in order.
     *
     * @var list<string>
     */
    private const array APP_LAYOUTS = ['layouts::app', 'components.layouts.app'];

    protected $signature = 'rubric:install
        {--force : Overwrite config/rubric.php if it exists}';

    protected $description = 'Publish the Rubric config, check the app layout and print the Tailwind @source line';

    public function handle(Filesystem $files, Factory $views, Router $router): int
    {
        $this->publishConfig($files);
        $this->checkLayouts($files, $views, $router);
        $this->printTailwindSource($files);

        $this->newLine();
        $this->components->info('Next, add a project to config/rubric.php and point its source at a folder of Markdown files.');

        return self::SUCCESS;
    }

    private function publishConfig(Filesystem $files): void
    {
        // The file the rubric-config publish tag copies.
        $target = config_path('rubric.php');
        $exists = $files->exists($target);

        if ($exists && ! $this->option('force')) {
            $this->components->twoColumnDetail('config/rubric.php', '<fg=yellow>exists</>');

            return;
        }

        $files->ensureDirectoryExists(dirname($target));
        $files->copy(dirname(__DIR__, 3).'/config/rubric.php', $target);
        $this->components->twoColumnDetail('config/rubric.php', $exists ? '<fg=green>overwritten</>' : '<fg=green>published</>');
    }

    /**
     * Finds the layouts pages will render in and explains what each one
     * misses.
     */
    private function checkLayouts(Filesystem $files, Factory $views, Router $router): void
    {
        $this->newLine();
        $this->line('  <options=bold>Layout</>');

        foreach ($this->layouts($views, $router) as $name => $guests) {
            $path = $this->layoutPath($views, $name);

            if ($path === null) {
                $this->components->warn("A project names the layout [{$name}], which doesn't exist.");

                continue;
            }

            $this->components->twoColumnDetail("Pages render in <comment>{$name}</comment>", $this->relative($path));

            $source = $files->get($path);
            $missing = false;

            if (preg_match('/\$slot\b/', $source) !== 1) {
                $missing = true;
                $this->components->warn('It never echoes $slot, so pages render empty. Echo {{ $slot }} where the page belongs.');
            }

            if (preg_match('/\$title\b/', $source) !== 1) {
                $missing = true;
                $this->components->warn('It never echoes $title, so every page keeps the same browser title. In <head>, add:');
                $this->line('    <title>{{ $title ?? config(\'app.name\') }}</title>');
            }

            if (preg_match('/\$(description|canonical|noindex)\b/', $source) !== 1) {
                $missing = true;
                $this->components->warn('It has no description, canonical or noindex tags. Rubric sends canonical and noindex as headers too, but search engines miss the description. In <head>, add:');
                $this->line(implode(PHP_EOL, [
                    '    @isset($description) <meta name="description" content="{{ $description }}"> @endisset',
                    '    @isset($canonical) <link rel="canonical" href="{{ $canonical }}"> @endisset',
                    '    @if ($noindex ?? false) <meta name="robots" content="noindex"> @endif',
                ]));
            }

            if (! $missing) {
                $this->components->twoColumnDetail('Title, description and canonical tags', '<fg=green>found</>');
            }

            $reader = $guests ? $this->readsUser($files, $views, $path) : null;

            if ($reader !== null) {
                $this->components->warn('It needs a signed-in user: '.$this->relative($reader).' reads one without checking that there is one, so guests get a server error. Give the docs a layout of their own, and name it in the project\'s [layout]. If only signed-in users may read them, add auth to the project\'s [middleware] instead.');
            }
        }
    }

    /**
     * The first file, of a layout and the app's views it is built from, that
     * uses a property or method of the signed-in user when there may be none.
     *
     * @param  array<string, true>  $seen
     */
    private function readsUser(Filesystem $files, Factory $views, string $path, array &$seen = []): ?string
    {
        $seen[$path] = true;

        // What stands in an @auth or @guest block has checked for a user.
        $source = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/@(auth|guest)\b.*?@end\1\b/s'], '', $files->get($path));

        // auth()->user()->name, but neither user()?->name nor a value with
        // a ?? fallback, which both survive a guest.
        if (preg_match('/(?:\bauth\([^()]*\)->(?:guard\([^()]*\)->)?|\bAuth::(?:guard\([^()]*\)->)?|\brequest\(\)->)user\(\)\s*->(?!\w+(?:->\w+)*\s*\?\?)/', $source) === 1) {
            return $path;
        }

        preg_match_all('/<x-([\w.:-]+)|@(?:include|extends)\(\s*[\'"]([\w.:-]+)[\'"]/', $source, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $names = isset($match[2]) ? [$match[2]] : self::componentViews($match[1] ?? '');
            $view = Arr::first($names, fn (string $name): bool => $views->exists($name));
            $child = is_string($view) ? $this->layoutPath($views, $view) : null;

            // Packages' components aren't the app's to fix.
            if ($child === null || isset($seen[$child]) || str_starts_with($this->relative($child), 'vendor/')) {
                continue;
            }

            $reader = $this->readsUser($files, $views, $child, $seen);

            if ($reader !== null) {
                return $reader;
            }
        }

        return null;
    }

    /**
     * The views an anonymous component's tag may stand for, in Blade's order.
     *
     * @return list<string>
     */
    private static function componentViews(string $tag): array
    {
        $view = str_contains($tag, '::') ? $tag : 'components.'.$tag;

        return [$view, $view.'.index', $view.'.'.Arr::last(explode('.', $tag))];
    }

    /**
     * The layouts configured projects render in, and whether guests can see
     * each: every one they name, and the app's layout or the standalone one
     * for those that name none.
     *
     * @return array<string, bool>
     */
    private function layouts(Factory $views, Router $router): array
    {
        $projects = config('rubric.projects');
        $projects = is_array($projects) ? $projects : [];
        $layouts = [];
        $default = $projects === [] ? true : null;

        foreach ($projects as $project) {
            $project = is_array($project) ? $project : [];
            $layout = $project['layout'] ?? null;
            $guests = ! self::requiresUser($router, $project['middleware'] ?? null);

            if (is_string($layout) && $layout !== '') {
                $layouts[$layout] = $guests || ($layouts[$layout] ?? false);
            } else {
                $default = $guests || $default === true;
            }
        }

        if ($default !== null) {
            $app = Arr::first(self::APP_LAYOUTS, fn (string $name): bool => $views->exists($name));

            if ($app === null) {
                $this->components->twoColumnDetail('No <comment>layouts::app</comment> or <comment>components.layouts.app</comment>', 'standalone layout');
                $this->line('  Pages render in Rubric\'s standalone layout, with its own stylesheet. Create resources/views/layouts/app.blade.php to use your own.');
            } else {
                $layouts[$app] = $default || ($layouts[$app] ?? false);
            }
        }

        return Arr::except($layouts, ['rubric::layouts.standalone']);
    }

    /**
     * Whether a project's middleware turns guests away before a page renders.
     */
    private static function requiresUser(Router $router, mixed $middleware): bool
    {
        $names = array_filter(is_array($middleware) ? $middleware : [], is_string(...));

        foreach ($router->resolveMiddleware($names) as $name) {
            $name = is_string($name) ? explode(':', $name)[0] : '';

            // The names stay unresolved when the app has no such alias.
            if (in_array($name, ['auth', 'auth.basic'], true)
                || is_a($name, Authenticate::class, true)
                || is_a($name, AuthenticateWithBasicAuth::class, true)) {
                return true;
            }
        }

        return false;
    }

    private function layoutPath(Factory $views, string $name): ?string
    {
        if (! $views->exists($name)) {
            return null;
        }

        try {
            return $views->getFinder()->find($name);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Prints the line that lets the app's Tailwind build scan Rubric's views,
     * relative to the app's stylesheet.
     */
    private function printTailwindSource(Filesystem $files): void
    {
        $this->newLine();
        $this->line('  <options=bold>Tailwind</>');

        $css = resource_path('css/app.css');
        $views = base_path('vendor/onelegdev/rubric/resources/views');
        $hasCss = $files->exists($css);
        $line = '@source "'.self::relativePath($hasCss ? dirname($css) : resource_path('css'), $views).'";';

        $stylesheet = $hasCss ? $files->get($css) : '';

        if (str_contains($stylesheet, 'onelegdev/rubric/resources/views')) {
            $this->components->twoColumnDetail($this->relative($css).' scans Rubric\'s views', '<fg=green>found</>');
        } else {
            $this->line('  Inside your layout, Rubric\'s views are styled by your Tailwind build. Add this line to '.($hasCss ? $this->relative($css) : 'your main stylesheet').':');
            $this->newLine();
            $this->line('    <comment>'.$line.'</comment>');
        }

        $this->warnAboutPrefix($css, $stylesheet);
    }

    /**
     * Rubric's views use unprefixed classes, which Tailwind doesn't generate
     * once the app's stylesheet sets a prefix.
     */
    private function warnAboutPrefix(string $css, string $stylesheet): void
    {
        if (preg_match('/@import\s+["\']tailwindcss[^"\']*["\'][^;]*\bprefix\(\s*([\w-]+)\s*\)/', $stylesheet, $match) !== 1) {
            return;
        }

        $this->newLine();
        $this->components->warn($this->relative($css)." prefixes Tailwind's classes with [{$match[1]}:], so your build won't style Rubric's views, which use unprefixed classes. Use the standalone layout, which ships its own stylesheet, or a kit written with your prefix.");
    }

    private function relative(string $path): string
    {
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    /**
     * The path to $to from the directory $from, with forward slashes.
     */
    public static function relativePath(string $from, string $to): string
    {
        $split = fn (string $path): array => array_values(array_filter(explode('/', str_replace('\\', '/', $path)), fn (string $part): bool => $part !== ''));

        $from = $split($from);
        $to = $split($to);

        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return implode('/', [...array_fill(0, count($from), '..'), ...$to]) ?: '.';
    }
}
