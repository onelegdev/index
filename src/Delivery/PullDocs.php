<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Delivery;

use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Date;
use Onelegdev\Rubric\Rubric;

/**
 * Pulls a git project's docs on a queue worker, as the webhook asks when
 * GitHub or a package's CI reports a push.
 *
 * Pushes that arrive while a pull waits in the queue fold into it, but one
 * that arrives once it has started queues another: the running pull may
 * already have read the old commit. Pulls of one project take turns, so an
 * older pull can't finish last and put back the commit a newer one stored.
 */
final class PullDocs implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * Git failures are tried three times; waiting for another pull of the
     * project doesn't count.
     */
    public int $maxExceptions = 3;

    /**
     * Seconds to wait before trying a failed pull again, so a git host
     * that is briefly down doesn't use up every try at once.
     *
     * @var list<int>
     */
    public array $backoff = [30, 120];

    public int $timeout = 600;

    /**
     * How long a queued pull holds its place, so a lost job can't keep
     * later pushes out for good.
     */
    public int $uniqueFor = 3600;

    public function __construct(
        public string $project,
        public ?string $ref = null,
    ) {
        // Left unset, Laravel picks the connection and queue, so on
        // Laravel 13 a route set with Queue::route() still applies.
        $connection = config('rubric.queue.connection');
        $queue = config('rubric.queue.queue');

        if (is_string($connection) && $connection !== '') {
            $this->onConnection($connection);
        }

        if (is_string($queue) && $queue !== '') {
            $this->onQueue($queue);
        }
    }

    public function handle(Rubric $rubric, Puller $puller): void
    {
        $puller->pull($rubric->project($this->project), $this->ref);
    }

    public function uniqueId(): string
    {
        return $this->project.'|'.($this->ref ?? '*');
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->project))->releaseAfter(15)->expireAfter($this->timeout + 60),
        ];
    }

    /**
     * Waiting behind another pull of the project releases the job, which
     * counts as an attempt, so the job is bounded by time instead.
     */
    public function retryUntil(): DateTimeInterface
    {
        return Date::now()->addSeconds($this->uniqueFor);
    }
}
