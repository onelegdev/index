<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Http;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

/**
 * Rubric's named rate limiters, for the endpoints an app's own middleware
 * can't reach: search updates go through Livewire's endpoint, and the
 * webhook is Rubric's own route. Pages, Markdown, llms.txt and sitemaps
 * run the project's `middleware`, where an app adds `throttle` itself.
 *
 * An app redefines a limiter with `RateLimiter::for()` under the same name.
 */
final class RateLimits
{
    /** Searches from the ⌘K dialog, per user or, for guests, per IP. */
    public const string SEARCH = 'rubric-search';

    /** Webhook requests refused before their signature was accepted, per IP. */
    public const string WEBHOOK = 'rubric-webhook';

    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * Defines the limiters the app hasn't defined itself.
     */
    public function define(): void
    {
        $defaults = [
            self::SEARCH => fn (Request $request): Limit => Limit::perMinute(120)
                ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())),
            self::WEBHOOK => fn (Request $request): Limit => Limit::perMinute(10)
                ->by((string) $request->ip()),
        ];

        foreach ($defaults as $name => $callback) {
            if ($this->limiter->limiter($name) === null) {
                $this->limiter->for($name, $callback);
            }
        }
    }

    /**
     * The seconds until the request may try again, or null when it may go ahead.
     */
    public function availableIn(string $name, Request $request): ?int
    {
        foreach ($this->limits($name, $request) as $key => $limit) {
            if ($this->limiter->tooManyAttempts($key, $limit->maxAttempts)) {
                return max(1, $this->limiter->availableIn($key));
            }
        }

        return null;
    }

    /**
     * Counts one attempt against every limit of the limiter.
     */
    public function hit(string $name, Request $request): void
    {
        foreach ($this->limits($name, $request) as $key => $limit) {
            $this->limiter->hit($key, $limit->decaySeconds);
        }
    }

    /**
     * @return array<string, Limit>
     */
    private function limits(string $name, Request $request): array
    {
        $callback = $this->limiter->limiter($name);
        $limits = $callback === null ? [] : $callback($request);
        $keyed = [];

        foreach (is_array($limits) ? $limits : [$limits] as $limit) {
            if ($limit instanceof Limit) {
                $keyed['rubric:throttle:'.hash('sha256', $name.'|'.$limit->key)] = $limit;
            }
        }

        return $keyed;
    }
}
