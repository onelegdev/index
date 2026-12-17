<?php

declare(strict_types=1);

namespace Onelegdev\Index\Examples;

use Illuminate\View\Compilers\BladeCompiler;
use Onelegdev\Index\Index;
use Onelegdev\Index\Kits\KitResolver;
use Onelegdev\Index\Markdown\Renderer;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Versions\Version;

/**
 * Renders every example and `+live` block of a version against the code
 * that is installed, as static previews for readers of a version whose
 * code isn't: `index:snapshot` commits them, `index:publish` bundles them.
 */
final readonly class Snapshotter
{
    public function __construct(
        private Index $index,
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

        // Examples may use Index's components, which render in the project's kit.
        return $this->kits->using($project->kit, function () use ($examples, $project, $version): array {
            $snapshots = [];

            foreach ($examples->all() as $example) {
                $snapshots[ExampleRepository::snapshotPath($example->name)] = ExampleRepository::clean(BladeCompiler::render($examples->fragment($example)));
            }

            foreach ($this->index->manifest($project, $version)->pages as $page) {
                foreach ($this->renderer->liveBlocks($page->body()) as $code) {
                    $snapshots[ExampleRepository::snapshotPath(ExampleRepository::liveKey($code))] = ExampleRepository::clean(BladeCompiler::render($code));
                }
            }

            return $snapshots;
        });
    }
}
