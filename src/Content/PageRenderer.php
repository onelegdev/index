<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

use Illuminate\Contracts\Translation\Translator;
use Onelegdev\Rubric\Cache\Chunked;
use Onelegdev\Rubric\Examples\ExampleMode;
use Onelegdev\Rubric\Examples\ExampleRepository;
use Onelegdev\Rubric\Examples\ExampleResolver;
use Onelegdev\Rubric\Kits\KitResolver;
use Onelegdev\Rubric\Markdown\RenderedMarkdown;
use Onelegdev\Rubric\Markdown\Renderer;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Sources\BundleSource;
use Onelegdev\Rubric\Sources\PathSource;
use Onelegdev\Rubric\Versions\Version;

/**
 * Renders a page of a version as HTML or as Markdown, and caches the result
 * under the version's fingerprint outside local development. It reads
 * projects, versions and fingerprints from the registry and keeps nothing
 * itself, so it is resolved anew wherever it is used.
 */
final readonly class PageRenderer
{
    public function __construct(
        private Rubric $rubric,
        private ExampleResolver $examples,
        private Renderer $renderer,
        private KitResolver $kits,
        private Translator $translator,
    ) {}

    /**
     * Renders one page of a version through the project's kit: Markdown,
     * examples and snippets, with `{{version}}` links kept in that version.
     */
    public function render(Project|string $project, Version|string|null $version, Page $page): RenderedMarkdown
    {
        $project = $this->rubric->project($project);
        $version = $this->rubric->version($project, $version);

        $examples = $this->examples->resolve($project, $version);
        $linkVersion = $this->linkVersion($project, $version);

        $render = fn (): RenderedMarkdown => $this->kits->using($project->kit, fn (): RenderedMarkdown => $this->renderer->render(
            $page->body(),
            $project->trusted,
            $linkVersion,
            $examples,
        ));

        // Pages where Blade ran are rendered on every request.
        $key = $this->key('page', $project, $version, $examples, $linkVersion, $page);

        if ($key === null) {
            return $render();
        }

        $cached = Chunked::get($this->rubric->store(), $key);

        if (is_array($cached) && ($rendered = RenderedMarkdown::fromArray($cached)) !== null) {
            return $rendered;
        }

        $rendered = $render();

        if (! $rendered->live) {
            Chunked::put($this->rubric->store(), $key, $rendered->toArray(), now()->addWeek());
        }

        return $rendered;
    }

    /**
     * One page of a version as Markdown, for `.md` URLs and `llms.txt`:
     * examples, snippets and playgrounds become their source, so nothing
     * runs, and `{{version}}` links stay in the version.
     */
    public function markdown(Project|string $project, Version|string|null $version, Page $page): string
    {
        $project = $this->rubric->project($project);
        $version = $this->rubric->version($project, $version);
        $examples = $this->examples->resolve($project, $version, ExampleMode::Source);
        $linkVersion = $this->linkVersion($project, $version);

        $export = fn (): string => $this->renderer->export($page->body(), $linkVersion, $examples, $page->title);

        // Cached as rendered pages are, so `llms-full.txt` doesn't parse every page on every request.
        $key = $this->key('markdown', $project, $version, $examples, $linkVersion, $page);

        if ($key === null) {
            return $export();
        }

        $cached = Chunked::get($this->rubric->store(), $key);

        if (is_string($cached)) {
            return $cached;
        }

        $markdown = $export();
        Chunked::put($this->rubric->store(), $key, $markdown, now()->addWeek());

        return $markdown;
    }

    private function linkVersion(Project $project, ?Version $version): ?string
    {
        return $version !== null && ! $this->rubric->versions($project)->isLatest($version) ? $version->label : null;
    }

    /**
     * Where one page's HTML or Markdown is cached: under the fingerprint of
     * its version's docs, as manifests are (a delivered revision, or a
     * folder's files), and under the generation `rubric:cache` and
     * `rubric:clear` replace. A page's HTML also under the reader's locale,
     * since kit views translate callout titles, props tables and the static
     * preview label while it renders; Markdown translates nothing. Null in
     * local development, which renders every request.
     */
    private function key(string $kind, Project $project, ?Version $version, ExampleRepository $examples, ?string $linkVersion, Page $page): ?string
    {
        $source = $examples->source;

        if (! $source instanceof BundleSource && ! ($source instanceof PathSource && ! $this->rubric->isLocal())) {
            return null;
        }

        $generation = $this->rubric->store()->get(Rubric::PAGE_GENERATION_KEY);

        return 'rubric:'.$kind.':'.hash('xxh128', implode('|', [
            is_string($generation) ? $generation : '',
            $project->handle,
            // A folder's root too, so a release deployed to its own folder renders afresh.
            $source instanceof PathSource ? $source->root : '',
            $this->rubric->fingerprint($project, $version),
            $project->kit,
            $project->trusted ? 'trusted' : 'untrusted',
            $examples->mode->name,
            $linkVersion ?? '',
            $page->slug,
            // The translator's, which the views use, even when an app sets it on its own.
            $kind === 'page' ? $this->translator->getLocale() : '',
        ]));
    }
}
