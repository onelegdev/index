<?php

declare(strict_types=1);

namespace Onelegdev\Index\Delivery;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Onelegdev\Index\Index;

/**
 * Pulls a git project's docs on a queue worker, as the webhook asks when
 * GitHub or a package's CI reports a push.
 */
final class PullDocs implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(
        public string $project,
        public ?string $ref = null,
    ) {}

    public function handle(Index $index, Puller $puller): void
    {
        $puller->pull($index->project($this->project), $this->ref);
    }

    public function uniqueId(): string
    {
        return $this->project.'|'.($this->ref ?? '*');
    }
}
