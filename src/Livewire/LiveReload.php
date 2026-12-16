<?php

declare(strict_types=1);

namespace Onelegdev\Index\Livewire;

use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Onelegdev\Index\Index;

/**
 * Polls a fingerprint of the docs folder in local development and reloads
 * the page when a file changes: softly through wire:navigate when only
 * content changed, fully when the sidebar changed too.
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

    public function mount(Index $index, string $project, string $url, ?string $version = null): void
    {
        $this->project = $project;
        $this->version = $version;
        $this->url = $url;
        $this->fingerprint = $index->project($project)->source->fingerprint();
        $this->navigation = $this->navigationHash($index);
    }

    public function check(Index $index): void
    {
        if ($index->project($this->project)->source->fingerprint() === $this->fingerprint) {
            $this->skipRender();

            return;
        }

        $this->redirect($this->url, navigate: $this->navigationHash($index) === $this->navigation);
    }

    public function render(): View
    {
        return view('index::livewire.live-reload');
    }

    private function navigationHash(Index $index): string
    {
        try {
            $manifest = $index->manifest($this->project, $this->version);
        } catch (InvalidArgumentException) {
            // The version is gone or the docs no longer parse: reload fully.
            return '';
        }

        return hash('xxh128', serialize([$index->versions($this->project)->all(), $manifest->navigation]));
    }
}
