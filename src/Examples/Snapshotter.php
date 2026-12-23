<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

use Illuminate\View\Compilers\BladeCompiler;
use Onelegdev\Rubric\Kits\KitResolver;
use Onelegdev\Rubric\Markdown\Renderer;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Versions\Version;

/**
 * Renders every example and `+live` block of a version against the code
 * that is installed, as static previews for readers of a version whose
 * code isn't: `rubric:snapshot` commits them, `rubric:publish` bundles them.
 */
final readonly class Snapshotter
{
    public function __construct(
        private Rubric $rubric,
        private ExampleResolver $examples,
        private Renderer $renderer,
        private KitResolver $kits,
    ) {}

    /**
     * @return array<string, string> Cleaned HTML keyed by snapshot path, such as `.snapshots/counter.html`
     */
    public function capture(Project $project, ?Version $version): array
    {
        $examples = $this->examples->resolve($project, $version, ExampleMode::Live);

        // Examples may use Rubric's components, which render in the project's kit.
        return $this->kits->using($project->kit, function () use ($examples, $project, $version): array {
            $snapshots = [];

            foreach ($examples->all() as $example) {
                $snapshots[ExampleRepository::snapshotPath($example->name)] = ExampleRepository::clean(BladeCompiler::render($examples->fragment($example)));
            }

            foreach ($this->rubric->manifest($project, $version)->pages as $page) {
                foreach ($this->renderer->liveBlocks($page->body()) as $code) {
                    $snapshots[ExampleRepository::snapshotPath(ExampleRepository::liveKey($code))] = ExampleRepository::clean(BladeCompiler::render($code));
                }
            }

            return $snapshots;
        });
    }
}
