<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Livewire;

use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Onelegdev\Rubric\Rubric;

/**
 * Polls a fingerprint of the docs folder in local development and reloads
 * the page when a file changes: softly through wire:navigate when only
 * content changed, fully when the sidebar changed too. Pages place it only
 * for path projects in the local environment, and the component refuses to
 * run anywhere else, so an update request can't walk the docs elsewhere.
 */
final class LiveReload extends Component
{
    #[Locked]
    public string $project = '';

    #[Locked]
    public ?string $version = null;

    #[Locked]
    public string $url = '';

    #[Locked]
    public string $fingerprint = '';

    #[Locked]
    public string $navigation = '';

    public function mount(Rubric $rubric, string $project, string $url, ?string $version = null): void
    {
        self::ensureLocal($rubric, $project);

        $this->project = $project;
        $this->version = $version;
        $this->url = $url;
        $this->fingerprint = $rubric->project($project)->source->fingerprint();
        $this->navigation = $this->navigationHash($rubric);
    }

    public function check(Rubric $rubric): void
    {
        self::ensureLocal($rubric, $this->project);

        if ($rubric->project($this->project)->source->fingerprint() === $this->fingerprint) {
            $this->skipRender();

            return;
        }

        $this->redirect($this->url, navigate: $this->navigationHash($rubric) === $this->navigation);
    }

    public function render(): View
    {
        return view('rubric::livewire.live-reload');
    }

    private static function ensureLocal(Rubric $rubric, string $project): void
    {
        abort_unless($rubric->liveReloads($project), 404);
    }

    private function navigationHash(Rubric $rubric): string
    {
        try {
            $manifest = $rubric->manifest($this->project, $this->version);
        } catch (InvalidArgumentException) {
            // The version is gone or the docs no longer parse: reload fully.
            return '';
        }

        return hash('xxh128', serialize([$rubric->versions($this->project)->all(), $manifest->navigation]));
    }
}
