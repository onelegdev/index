<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use Illuminate\View\ViewException;
use Onelegdev\Rubric\Content\Loader;
use Onelegdev\Rubric\Content\Manifest;
use Onelegdev\Rubric\Content\Page;
use Onelegdev\Rubric\Content\PageRenderer;
use Onelegdev\Rubric\Examples\ExampleMode;
use Onelegdev\Rubric\Examples\ExampleResolver;
use Onelegdev\Rubric\Kits\KitResolver;
use Onelegdev\Rubric\Markdown\Renderer;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Search\SearchDriver;
use Onelegdev\Rubric\Versions\Installed;
use Onelegdev\Rubric\Versions\Version;
use Onelegdev\Rubric\Versions\VersionSet;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

#[AsCommand(name: 'rubric:check')]
final class CheckCommand extends Command
{
    protected $signature = 'rubric:check
        {project? : Check one project instead of all of them}';

    protected $description = 'Render every page and example and follow every internal link, failing on anything broken';

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, Manifest|null> */
    private array $manifests = [];

    public function handle(Rubric $rubric, PageRenderer $pages, ExampleResolver $examples, Renderer $renderer, KitResolver $kits): int
    {
        try {
            $projects = $this->argument('project') !== null
                ? [$rubric->project((string) $this->argument('project'))]
                : array_values($rubric->projects());
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->checkSettings();

        if ($this->argument('project') === null) {
            foreach ($rubric->invalidProjects() as $invalid) {
                $this->errors[] = "[{$invalid->handle}] {$invalid->getMessage()}";
            }
        }

        $checked = 0;

        foreach ($projects as $project) {
            try {
                $kits->ensureExists($project->kit);
                $versions = $rubric->versions($project);
            } catch (Throwable $e) {
                $this->errors[] = "[{$project->handle}] {$e->getMessage()}";

                continue;
            }

            $this->checkProject($examples, $project, $versions);

            foreach ($versions->isVersioned() ? $versions->all() : [null] as $version) {
                $checked += $this->checkVersion($rubric, $pages, $examples, $renderer, $project, $version);
            }
        }

        foreach ($this->warnings as $warning) {
            $this->components->warn($warning);
        }

        foreach ($this->errors as $error) {
            $this->components->error($error);
        }

        $summary = sprintf('Checked %d %s in %d %s.', $checked, Str::plural('page', $checked), count($projects), Str::plural('project', count($projects)));

        if ($this->errors !== []) {
            $this->components->error($summary.' Found '.count($this->errors).' '.Str::plural('problem', count($this->errors)).'.');

            return self::FAILURE;
        }

        $this->components->info($summary);

        return self::SUCCESS;
    }

    /**
     * The settings that apply to every project. Each names something
     * defined elsewhere in the app's config, which a request would only
     * reach later, or reads a value of the wrong type as its default.
     * Only config is read, never the disk, cache store or queue.
     */
    private function checkSettings(): void
    {
        $config = $this->laravel->make('config');
        $settings = $config->get('rubric');
        $known = ['projects' => null, 'storage' => ['disk', 'path', 'max_bundle_size'], 'cache' => ['store'], 'webhook' => ['secret', 'path'], 'queue' => ['connection', 'queue'], 'search' => ['driver']];

        foreach (is_array($settings) ? $settings : [] as $key => $value) {
            if (! array_key_exists($key, $known)) {
                $this->errors[] = "[config] Unknown key [rubric.{$key}]. Known keys: ".implode(', ', array_keys($known)).'.';
            } elseif ($known[$key] !== null) {
                foreach (is_array($value) ? array_keys($value) : [] as $option) {
                    if (! in_array($option, $known[$key], true)) {
                        $this->errors[] = "[config] Unknown key [rubric.{$key}.{$option}]. Known keys: ".implode(', ', $known[$key]).'.';
                    }
                }
            }
        }

        $defined = function (string $key, string $where) use ($config): void {
            $name = $config->get("rubric.{$key}");

            if ($name !== null && $name !== '' && (! is_string($name) || ! is_array($config->get("{$where}.{$name}")))) {
                $this->errors[] = '[config] [rubric.'.$key.'] names ['.(is_scalar($name) ? $name : get_debug_type($name)).'], which is not defined in ['.$where.'].';
            }
        };

        $defined('storage.disk', 'filesystems.disks');
        $defined('cache.store', 'cache.stores');
        $defined('queue.connection', 'queue.connections');

        foreach (['storage.path', 'webhook.secret', 'webhook.path', 'queue.queue'] as $key) {
            if (! in_array(get_debug_type($config->get("rubric.{$key}")), ['null', 'string'], true)) {
                $this->errors[] = "[config] [rubric.{$key}] must be a string.";
            }
        }

        $size = $config->get('rubric.storage.max_bundle_size');

        if ($size !== null && (filter_var($size, FILTER_VALIDATE_INT) === false || (int) $size < 1)) {
            $this->errors[] = '[config] [rubric.storage.max_bundle_size] must be a number of bytes, such as '.(32 * 1024 * 1024).'.';
        }

        $driver = $config->get('rubric.search.driver');

        if ($driver !== null && $driver !== 'local' && (! is_string($driver) || ! is_subclass_of($driver, SearchDriver::class))) {
            $this->errors[] = '[config] [rubric.search.driver] must be [local] or the class of a '.SearchDriver::class.'.';
        }
    }

    /**
     * What a project's config names that its config alone can't tell: a
     * layout that exists, and a package whose installed version runs one
     * of its versions live. Without one, every version silently shows
     * snapshots or source.
     */
    private function checkProject(ExampleResolver $examples, Project $project, VersionSet $versions): void
    {
        if ($project->layout !== null && ! $this->laravel->make('view')->exists($project->layout)) {
            $this->errors[] = "[{$project->handle}] The layout [{$project->layout}] does not exist.";
        }

        // An unversioned project always runs its examples live, and an
        // untrusted one never does.
        if ($project->package === null || ! $project->trusted || ! $versions->isVersioned()) {
            return;
        }

        if ($examples->liveVersion($project) === null) {
            $installed = Installed::versions($project->package);

            $this->warnings[] = $installed === []
                ? "[{$project->handle}] The package [{$project->package}] is not installed, so no version runs its examples live."
                : "[{$project->handle}] No version matches the installed version of [{$project->package}] (".implode(', ', $installed).'), so no version runs its examples live.';
        }
    }

    private function checkVersion(Rubric $rubric, PageRenderer $pages, ExampleResolver $resolver, Renderer $renderer, Project $project, ?Version $version): int
    {
        $where = $project->handle.($version === null ? '' : ' '.$version->label);
        $manifest = $this->manifest($rubric, $project, $version, $where);

        if ($manifest === null) {
            return 0;
        }

        foreach ($manifest->redirects as $from => $to) {
            if (! $project->trusted && Loader::isExternal($to)) {
                $this->errors[] = "[{$where}] The redirect from [{$from}] points at [{$to}], which leaves the site. Only trusted projects may redirect elsewhere.";
            } elseif (! Loader::isUrl($to) && $manifest->page($to) === null) {
                $this->errors[] = "[{$where}] The redirect from [{$from}] points at [{$to}], which is not a page.";
            }
        }

        foreach ($manifest->pages as $page) {
            $hiddenBy = $this->hiddenBy($rubric, $project, $version, $page);

            if ($hiddenBy !== null) {
                $this->errors[] = "[{$where}] [{$page->file}] is hidden by the app's route [{$hiddenBy}], which matches its URL first.";
            }

            try {
                $html = $pages->render($project, $version, $page)->html;
            } catch (Throwable $e) {
                $this->errors[] = "[{$where}] [{$page->file}] ".$this->message($e);

                continue;
            }

            foreach ($this->links($html) as $link) {
                if (! $this->resolves($rubric, $link)) {
                    $this->errors[] = "[{$where}] [{$page->file}] links to [{$link}], which is not a page.";
                }
            }
        }

        if ($version !== null) {
            $examples = $resolver->resolve($project, $version);
            $hasExamples = $examples->all() !== [] || array_filter($manifest->pages, fn (Page $page): bool => $renderer->liveBlocks($page->body()) !== []) !== [];

            if ($examples->mode === ExampleMode::Snapshot && $hasExamples && ! $examples->hasSnapshots()) {
                $this->warnings[] = "[{$where}] is not installed and has no snapshots, so its examples show as source. Run [php artisan rubric:snapshot {$project->handle} {$version->label}] while it is installed.";
            }
        }

        return count($manifest->pages);
    }

    private function manifest(Rubric $rubric, Project $project, ?Version $version, string $where): ?Manifest
    {
        $key = $project->handle.'|'.($version === null ? '' : $version->label);

        if (! array_key_exists($key, $this->manifests)) {
            try {
                $this->manifests[$key] = $rubric->manifest($project, $version);
            } catch (Throwable $e) {
                $this->manifests[$key] = null;
                $this->errors[] = "[{$where}] {$e->getMessage()}";
            }
        }

        return $this->manifests[$key];
    }

    /**
     * Link paths in rendered HTML that point at this site, without their
     * query string or fragment.
     *
     * @return list<string>
     */
    private function links(string $html): array
    {
        preg_match_all('/<a\s[^>]*?href="([^"]*)"/i', $html, $matches);

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $links = [];

        foreach ($matches[1] as $href) {
            $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5);
            $parts = parse_url($href);

            if ($parts === false || ! isset($parts['path']) || (isset($parts['host']) && $parts['host'] !== $host)) {
                continue;
            }

            if (str_starts_with($parts['path'], '/')) {
                $links[] = $parts['path'];
            }
        }

        return array_values(array_unique($links));
    }

    /**
     * Whether a site path reaches a page: links outside every project are
     * not Rubric's to check.
     */
    private function resolves(Rubric $rubric, string $path): bool
    {
        $path = trim(rawurldecode($path), '/');
        $owner = null;

        foreach ($rubric->projects() as $project) {
            if (($path === $project->prefix || str_starts_with($path, $project->prefix.'/'))
                && ($owner === null || strlen($project->prefix) > strlen($owner->prefix))) {
                $owner = $project;
            }
        }

        if ($owner === null) {
            return true;
        }

        $slug = trim(substr($path, strlen($owner->prefix)), '/');
        $versions = $rubric->versions($owner);
        $version = null;

        if ($versions->isVersioned()) {
            $segment = Str::before($slug, '/');
            $found = $versions->find($segment) ?? $versions->alias($segment);

            [$version, $slug] = $found !== null
                ? [$found, str_contains($slug, '/') ? Str::after($slug, '/') : '']
                : [$versions->latest(), $slug];
        }

        $manifest = $this->manifest($rubric, $owner, $version, $owner->handle);

        if ($manifest === null) {
            return true;
        }

        $target = $manifest->page($slug) !== null ? $slug : $manifest->redirect($slug);

        return $target !== null && (Loader::isUrl($target) || $manifest->page($target) !== null);
    }

    /**
     * The URI of a route outside the project that answers the page's URL
     * first. The app's own routes come before a project without a domain
     * (see routes/rubric.php), so a page can be out of reach.
     */
    private function hiddenBy(Rubric $rubric, Project $project, ?Version $version, Page $page): ?string
    {
        try {
            $route = $this->laravel->make(Router::class)->getRoutes()
                ->match(Request::create($rubric->url($project->handle, $page->slug, $version)));
        } catch (HttpException) {
            return null;
        }

        return str_starts_with((string) $route->getName(), "rubric.{$project->handle}.") ? null : $route->uri();
    }

    private function message(Throwable $e): string
    {
        // Blade wraps what an example throws; its own message says more.
        while ($e instanceof ViewException && $e->getPrevious() !== null) {
            $e = $e->getPrevious();
        }

        return $e->getMessage();
    }
}
